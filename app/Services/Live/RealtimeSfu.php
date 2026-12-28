<?php

namespace App\Services\Live;

use App\Services\Settings\SettingService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Cloudflare Realtime SFU (owner 2026-12-24): one browser sends its microphone, every listener's browser receives it.
 * The sound goes browser ↔ Cloudflare; this class only passes the set-up texts (SDP), because the app secret must never
 * reach a browser. Cloudflare forwards and does not record. Free: 1,000 GB sent out a month, then $0.05 / GB.
 */
class RealtimeSfu
{
    public const TRACK = 'class-audio';

    public function __construct(private readonly SettingService $settings) {}

    public function configured(): bool
    {
        return filled($this->settings->get('rtc_app_id')) && filled($this->settings->get('rtc_app_secret'));
    }

    /** Throws unless the stored keys work. An unused session costs nothing and expires by itself. */
    public function test(): void
    {
        $this->newSession();
    }

    /** @return array{session: string, sdp: string} the new session and Cloudflare's answer */
    public function publish(string $offer, string $mid): array
    {
        $session = $this->newSession();
        $reply = $this->call('POST', "/sessions/{$session}/tracks/new", [
            'sessionDescription' => ['type' => 'offer', 'sdp' => $this->whole($offer)],
            'tracks' => [['location' => 'local', 'mid' => $mid, 'trackName' => self::TRACK]],
        ]);

        return ['session' => $session, 'sdp' => $this->sdp($reply)];
    }

    /** @return array{session: string, sdp: string, mid: ?string} the listener's new session and Cloudflare's offer */
    public function subscribe(string $publisher): array
    {
        $session = $this->newSession();
        $reply = $this->call('POST', "/sessions/{$session}/tracks/new", [
            'tracks' => [['location' => 'remote', 'sessionId' => $publisher, 'trackName' => self::TRACK]],
        ]);
        $mid = $reply['tracks'][0]['mid'] ?? null;

        return ['session' => $session, 'sdp' => $this->sdp($reply), 'mid' => is_scalar($mid) ? mb_substr((string) $mid, 0, 20) : null];
    }

    /** Stop sending the class to one listener, without their browser's help. */
    public function cut(string $session, string $mid): void
    {
        $this->call('PUT', "/sessions/{$session}/tracks/close", ['tracks' => [['mid' => $mid]], 'force' => true]);
    }

    public function answer(string $session, string $sdp): void
    {
        $this->call('PUT', "/sessions/{$session}/renegotiate", ['sessionDescription' => ['type' => 'answer', 'sdp' => $this->whole($sdp)]]);
    }

    /** Laravel trims every input, but an SDP whose last line has no line end is refused. */
    private function whole(string $sdp): string
    {
        return rtrim($sdp)."\r\n";
    }

    private function newSession(): string
    {
        $id = $this->call('POST', '/sessions/new')['sessionId'] ?? null;
        // It becomes part of the next address, so nothing unexpected may be in it.
        if (! is_string($id) || ! preg_match('/^[A-Za-z0-9_-]{8,100}$/', $id)) {
            throw new RealtimeException('no_session');
        }

        return $id;
    }

    private function sdp(array $reply): string
    {
        $sdp = $reply['sessionDescription']['sdp'] ?? null;

        return is_string($sdp) && $sdp !== '' ? $sdp : throw new RealtimeException('no_sdp');
    }

    private function call(string $method, string $path, ?array $body = null): array
    {
        if (! $this->configured()) {
            throw new RealtimeException('not_configured');
        }
        $url = rtrim((string) config('services.realtime.url'), '/').'/apps/'.rawurlencode((string) $this->settings->get('rtc_app_id')).$path;
        try {
            $response = Http::withToken((string) $this->settings->get('rtc_app_secret'))->acceptJson()
                ->connectTimeout(5)->timeout(12)->send($method, $url, $body === null ? [] : ['json' => $body]);
        } catch (ConnectionException) {
            throw new RealtimeException('unreachable');
        }
        $json = $response->json();
        $json = is_array($json) ? $json : [];
        // A 200 can still carry an error for the track itself.
        $error = $json['errorCode'] ?? $json['tracks'][0]['errorCode'] ?? null;
        if (! $response->successful() || $error) {
            throw new RealtimeException(mb_substr(is_string($error) ? $error : 'http_'.$response->status(), 0, 80));
        }

        return $json;
    }
}
