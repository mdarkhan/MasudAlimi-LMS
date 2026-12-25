<?php

namespace App\Services\Quran;

use App\Services\Settings\SettingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Word by word for the Quran reader (owner 2026-12-25), from the Quran Foundation (Quran.com) Content API.
 *
 * Their API needs an OAuth2 client-credentials token, and the secret may never reach a browser, so this server asks for
 * the words and hands them straight to the reader's page. Nothing of the Quran is stored here — only the access token is
 * cached until it runs out. Their terms: content may not be kept longer than a week and may not be offered to others as
 * data, so the route answers the reader page only (throttled) and the browser keeps it at most a day.
 *
 * Without keys (or while they fail) the reader falls back to the old open api.quran.com, which Quran Foundation marked
 * deprecated on 2026-12-01. Owner: when they switch it off, remove that fallback and keep only this path.
 */
class QuranWordsService
{
    public const AUTH_URL = 'https://oauth2.quran.foundation/oauth2/token';
    public const API_URL = 'https://apis.quran.foundation/content/api/v4';
    public const LANGS = ['bn', 'en'];

    /** Word fields the reader shows: Uthmani, IndoPak and the tajweed-coloured Uthmani. */
    private const WORD_FIELDS = 'text_uthmani,text_indopak,text_uthmani_tajweed';

    public function __construct(private readonly SettingService $settings) {}

    public function configured(): bool
    {
        return $this->clientId() !== '' && (string) $this->settings->get('quran_api_client_secret') !== '';
    }

    /**
     * One surah's verses with their words, cut down to what the reader uses.
     *
     * @return list<array{k: string, w: list<array{u: string, i: string, j: string, m: string, t: string}>}>
     */
    public function surah(int $surah, string $lang): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('Quran.com API keys are not set.');
        }
        $query = [
            'words' => 'true',
            'language' => in_array($lang, self::LANGS, true) ? $lang : 'bn',
            'word_fields' => self::WORD_FIELDS,
            'fields' => 'verse_key',
            'per_page' => 300,
        ];
        $url = self::API_URL.'/verses/by_chapter/'.$surah;

        $res = $this->get($url, $query, $this->token());
        if ($res->status() === 401) {   // the token was withdrawn early: ask once more
            Cache::forget($this->tokenKey());
            $res = $this->get($url, $query, $this->token());
        }
        if (! $res->successful()) {
            throw new RuntimeException('Quran.com API answered '.$res->status());
        }

        return self::compact($res->json('verses') ?? []);
    }

    /** Checks the keys by asking for a token; returns null when they work, else a short reason. */
    public function test(string $clientId, string $secret): ?string
    {
        try {
            $this->requestToken($clientId, $secret);

            return null;
        } catch (\Throwable $e) {
            return mb_substr($e->getMessage(), 0, 200);
        }
    }

    public function forgetToken(): void
    {
        Cache::forget($this->tokenKey());
    }

    /**
     * The API's verses → [{k: "2:255", w: [{u, i, j, m, t}]}] — Uthmani, IndoPak, tajweed markup, meaning and
     * transliteration of each WORD (the verse-end sign is left out; the reader draws its own). The same shape the
     * browser builds from the old api.quran.com (compactWords in quran.js) — change both together.
     */
    public static function compact(array $verses): array
    {
        $out = [];
        foreach ($verses as $verse) {
            $words = [];
            foreach ($verse['words'] ?? [] as $word) {
                if (($word['char_type_name'] ?? '') !== 'word') {
                    continue;
                }
                $words[] = [
                    'u' => (string) ($word['text_uthmani'] ?? ''),
                    'i' => (string) ($word['text_indopak'] ?? ''),
                    'j' => (string) ($word['text_uthmani_tajweed'] ?? ''),
                    'm' => (string) ($word['translation']['text'] ?? ''),
                    't' => (string) ($word['transliteration']['text'] ?? ''),
                ];
            }
            $out[] = ['k' => (string) ($verse['verse_key'] ?? ''), 'w' => $words];
        }

        return $out;
    }

    private function get(string $url, array $query, string $token): \Illuminate\Http\Client\Response
    {
        return Http::timeout(15)
            ->withUserAgent('masudalimi.com Quran reader')
            ->withHeaders(['x-auth-token' => $token, 'x-client-id' => $this->clientId(), 'Accept' => 'application/json'])
            ->get($url, $query);
    }

    private function token(): string
    {
        $cached = Cache::get($this->tokenKey());
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        [$token, $ttl] = $this->requestToken($this->clientId(), (string) $this->settings->get('quran_api_client_secret'));
        Cache::put($this->tokenKey(), $token, max(60, $ttl - 120));

        return $token;
    }

    /**
     * New apps get granular scopes; keys made before them hold the single "content" scope, so that is tried second.
     *
     * @return array{0: string, 1: int}
     */
    private function requestToken(string $clientId, string $secret): array
    {
        $last = '';
        foreach (['content.quran.read content.translations.read', 'content'] as $scope) {
            $res = Http::timeout(15)->asForm()
                ->withUserAgent('masudalimi.com Quran reader')
                ->withBasicAuth($clientId, $secret)
                ->post(self::AUTH_URL, ['grant_type' => 'client_credentials', 'scope' => $scope]);
            $token = (string) $res->json('access_token', '');
            if ($res->successful() && $token !== '') {
                return [$token, (int) $res->json('expires_in', 3600)];
            }
            $last = 'HTTP '.$res->status().' '.(string) ($res->json('error') ?? '');
            if ($res->json('error') !== 'invalid_scope') {
                break;
            }
        }
        throw new RuntimeException(trim($last));
    }

    private function clientId(): string
    {
        return trim((string) $this->settings->get('quran_api_client_id'));
    }

    private function tokenKey(): string
    {
        return 'quran_api_token:'.sha1($this->clientId());
    }
}
