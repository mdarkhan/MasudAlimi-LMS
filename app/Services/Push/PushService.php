<?php

namespace App\Services\Push;

use App\Models\User;
use App\Services\Auth\NewDeviceAlertService;
use App\Services\Settings\SettingService;
use App\Support\Features;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

/**
 * Push notifications to phones and computers (owner 2026-12-08) — standard Web Push, no third-party service.
 *
 * - Every bell notification (NotificationService::notify) is also QUEUED here for the recipient's browsers that
 *   allowed notifications; `push:send` (every minute, existing scheduler) delivers them in batches. A browser that
 *   says the subscription is gone (404/410) is forgotten.
 * - The VAPID key pair (this site's push identity) is made on first use and kept in settings — the private key
 *   encrypted like the other secrets. Changing it would silently break every existing subscription, so it is never
 *   regenerated while one exists.
 * - Pushes carry the same plain title/body/link as the bell — never a score, password or answer.
 * The only writer of push_subscriptions / push_outbox.
 */
class PushService
{
    public const BATCH = 200;

    public function __construct(private readonly SettingService $settings) {}

    public function enabled(): bool
    {
        return Features::on('push');
    }

    public function publicKey(): string
    {
        $this->ensureKeys();

        return (string) $this->settings->get('push_vapid_public');
    }

    /** @param  array{endpoint: string, keys: array{p256dh: string, auth: string}}  $sub */
    public function subscribe(User $user, array $sub, ?string $userAgent): void
    {
        DB::table('push_subscriptions')->upsert([[
            'user_id' => $user->getKey(),
            'endpoint_hash' => hash('sha256', $sub['endpoint']),
            'endpoint' => $sub['endpoint'],
            'public_key' => $sub['keys']['p256dh'],
            'auth_token' => $sub['keys']['auth'],
            'label' => NewDeviceAlertService::label((string) $userAgent),
            'created_at' => now(),
            'last_used_at' => now(),
        ]], ['endpoint_hash'], ['user_id', 'public_key', 'auth_token', 'label', 'last_used_at']);
    }

    public function unsubscribe(User $user, string $endpoint): void
    {
        DB::table('push_subscriptions')->where('user_id', $user->getKey())->where('endpoint_hash', hash('sha256', $endpoint))->delete();
    }

    public function hasSubscription(User $user): bool
    {
        return DB::table('push_subscriptions')->where('user_id', $user->getKey())->exists();
    }

    /** Queue one push for a user (no-op if they have no subscribed browser or push is off). */
    public function queue(int $userId, string $title, ?string $body, string $url, ?string $tag = null): void
    {
        if (! $this->enabled() || ! DB::table('push_subscriptions')->where('user_id', $userId)->exists()) {
            return;
        }
        DB::table('push_outbox')->insert([
            'user_id' => $userId,
            'title' => mb_substr($title, 0, 200),
            'body' => $body === null ? null : mb_substr($body, 0, 300),
            'url' => mb_substr($url, 0, 500),
            'tag' => $tag === null ? null : mb_substr($tag, 0, 100),
            'created_at' => now(),
        ]);
    }

    /** Deliver waiting pushes. @return int pushes attempted */
    public function sendPending(int $limit = self::BATCH): int
    {
        if (! $this->enabled()) {
            return 0;
        }
        // Anything older than a day is no longer worth a buzz.
        DB::table('push_outbox')->whereNull('sent_at')->where('created_at', '<', now()->subDay())->update(['sent_at' => now()]);

        $rows = DB::table('push_outbox')->whereNull('sent_at')->orderBy('id')->limit($limit)->get();
        if ($rows->isEmpty()) {
            return 0;
        }
        // Claim first, so an overlapping run never sends the same push twice.
        DB::table('push_outbox')->whereIn('id', $rows->pluck('id'))->whereNull('sent_at')->update(['sent_at' => now()]);

        $subs = DB::table('push_subscriptions')->whereIn('user_id', $rows->pluck('user_id')->unique())->get()->groupBy('user_id');
        $push = $this->client();
        $count = 0;
        foreach ($rows as $row) {
            $payload = (string) json_encode([
                'title' => $row->title, 'body' => $row->body, 'url' => $row->url, 'tag' => $row->tag,
                'icon' => asset('icons/icon-192.png'), 'badge' => asset('icons/badge-96.png'),
            ], JSON_UNESCAPED_UNICODE);
            foreach ($subs->get($row->user_id, collect()) as $s) {
                $push->queueNotification(Subscription::create([
                    'endpoint' => $s->endpoint, 'publicKey' => $s->public_key, 'authToken' => $s->auth_token, 'contentEncoding' => 'aes128gcm',
                ]), $payload);
                $count++;
            }
        }

        try {
            foreach ($push->flush() as $report) {
                $hash = hash('sha256', $report->getEndpoint());
                if ($report->isSuccess()) {
                    DB::table('push_subscriptions')->where('endpoint_hash', $hash)->update(['last_used_at' => now()]);
                } elseif ($report->isSubscriptionExpired()) {
                    DB::table('push_subscriptions')->where('endpoint_hash', $hash)->delete();
                } else {
                    Log::info('Push not delivered', ['reason' => mb_substr((string) $report->getReason(), 0, 120)]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Push sending failed', ['error' => $e::class]);
        }
        DB::table('push_outbox')->where('sent_at', '<', now()->subDays(7))->delete();

        return $count;
    }

    private function client(): WebPush
    {
        $this->ensureKeys();

        // The library raises an E_USER_NOTICE when neither bcmath nor gmp is loaded ("highly recommended … to speed up
        // calculations"). It works without them, but Laravel turns every notice into an exception, so on a host
        // missing both extensions push:send failed on every run (error mail 2026-12-15). Only that one advisory
        // notice is swallowed; any other notice or warning still reaches Laravel's handler.
        set_error_handler(
            fn (int $no, string $message): bool => $no === E_USER_NOTICE && str_contains($message, 'install the GMP or BCMath extension'),
        );
        try {
            return new WebPush(['VAPID' => [
                'subject' => rtrim((string) config('app.url'), '/') ?: 'https://masudalimi.com',
                'publicKey' => (string) $this->settings->get('push_vapid_public'),
                'privateKey' => (string) $this->settings->get('push_vapid_private'),
            ]], ['TTL' => 86400, 'urgency' => 'normal'], 20);
        } finally {
            restore_error_handler();
        }
    }

    private function ensureKeys(): void
    {
        if (filled($this->settings->get('push_vapid_public')) && filled($this->settings->get('push_vapid_private'))) {
            return;
        }
        if (DB::table('push_subscriptions')->exists()) {
            Log::error('Push keys missing while subscriptions exist — not regenerating');

            return;
        }
        $keys = VAPID::createVapidKeys();
        $this->settings->set(['push_vapid_public' => $keys['publicKey'], 'push_vapid_private' => $keys['privateKey']]);
    }
}
