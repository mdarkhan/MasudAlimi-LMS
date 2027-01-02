<?php

namespace App\Services\Live;

use App\Models\LiveClass;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * The site's own live audio (owner 2026-12-24) — the only writer of live_classes.broadcast_*. One browser tab holds the
 * broadcast key; a second one has to take over on purpose. Who is listening is LiveListenerService's.
 */
class LiveBroadcastService
{
    /** A forgotten open tab stops being a class this long after the start. */
    public const MAX_HOURS = 5;

    public function __construct(private readonly RealtimeSfu $sfu) {}

    /**
     * Connect the ustaz's microphone. Listeners can come in only after the first beat(), when sound really flows.
     *
     * @return array{key: string, sdp: string}|null null = another tab or device is on air
     */
    public function start(LiveClass $class, string $offer, string $mid, ?string $key, bool $takeOver): ?array
    {
        if ($class->onAir() && ! $takeOver && ! $this->holds($class, $key)) {
            return null;
        }
        $made = $this->sfu->publish($offer, $mid);
        $class->forceFill(['broadcast_key' => $new = Str::random(40), 'broadcast_session' => $made['session'], 'broadcast_seen_at' => null])->save();

        return ['key' => $new, 'sdp' => $made['sdp']];
    }

    /** "Still talking", every few seconds. False = this tab must stop: the class is over or another device took over. */
    public function beat(LiveClass $class, string $key): bool
    {
        if (! $this->holds($class, $key) || ! $class->isAudio() || ! $class->isOpen()) {
            return false;
        }
        if (now()->gt($class->starts_at->copy()->addHours(self::MAX_HOURS))) {
            $class->forceFill(['closes_at' => now()->subSecond(), 'broadcast_seen_at' => null])->save();

            return false;
        }
        // হাজিরা: how long the ustaz has been on air, the measure for a live listener's share.
        $class->aired_seconds = (int) $class->aired_seconds + \App\Services\Attendance\MediaProgressService::airedStep($class->broadcast_seen_at);
        $class->broadcast_seen_at = now();
        $class->keepOpen();
        $class->save();

        return true;
    }

    /** The tab was closed or the microphone switched off; the class itself stays open. */
    public function stop(LiveClass $class, string $key): void
    {
        if ($this->holds($class, $key)) {
            $class->forceFill(['broadcast_seen_at' => null])->save();
        }
    }

    /** @return array{sdp: string, ticket: string, rev: string, session: string, mid: ?string} session and mid never leave the server */
    public function listen(LiveClass $class): array
    {
        $made = $this->sfu->subscribe((string) $class->broadcast_session);

        return ['sdp' => $made['sdp'], 'ticket' => Crypt::encryptString($class->getKey().'|'.$made['session']), 'rev' => $this->rev($class),
            'session' => $made['session'], 'mid' => $made['mid']];
    }

    /** The ticket is sealed, so a listener can finish only the connection this site opened for them. */
    public function finishListening(LiveClass $class, string $ticket, string $answer): bool
    {
        try {
            [$id, $session] = explode('|', Crypt::decryptString($ticket), 2) + [1 => ''];
        } catch (DecryptException) {
            return false;
        }
        if ((int) $id !== (int) $class->getKey() || $session === '') {
            return false;
        }
        $this->sfu->answer($session, $answer);

        return true;
    }

    /** Changes when the ustaz reconnects, so listeners know to connect again. Says nothing about the session itself. */
    public function rev(LiveClass $class): string
    {
        return substr(hash_hmac('sha256', (string) $class->broadcast_session, (string) config('app.key')), 0, 12);
    }

    private function holds(LiveClass $class, ?string $key): bool
    {
        return filled($key) && filled($class->broadcast_key) && hash_equals($class->broadcast_key, $key);
    }
}
