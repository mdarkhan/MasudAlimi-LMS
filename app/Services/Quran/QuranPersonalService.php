<?php

namespace App\Services\Quran;

use App\Models\User;
use App\Support\QuranMeta;
use Illuminate\Support\Facades\DB;

/**
 * Bookmarks and hifz progress for signed-in readers (owner 2026-12-08) — the only writer of quran_bookmarks /
 * quran_hifz_ayahs. Surah/verse numbers are checked against QuranMeta::AYAHS.
 */
class QuranPersonalService
{
    public function valid(int $surah, int $ayah = 1): bool
    {
        return isset(QuranMeta::AYAHS[$surah]) && $ayah >= 1 && $ayah <= QuranMeta::AYAHS[$surah];
    }

    /** @return bool bookmarked after the toggle */
    public function toggleBookmark(User $user, int $surah, int $ayah): bool
    {
        $q = DB::table('quran_bookmarks')->where('user_id', $user->id)->where('surah', $surah)->where('ayah', $ayah);
        if ($q->exists()) {
            $q->delete();

            return false;
        }
        DB::table('quran_bookmarks')->insertOrIgnore(['user_id' => $user->id, 'surah' => $surah, 'ayah' => $ayah, 'created_at' => now()]);

        return true;
    }

    /** @return list<int> bookmarked verses of one surah */
    public function bookmarkedAyahs(User $user, int $surah): array
    {
        return DB::table('quran_bookmarks')->where('user_id', $user->id)->where('surah', $surah)->orderBy('ayah')->pluck('ayah')->map(fn ($a) => (int) $a)->all();
    }

    public function bookmarks(User $user)
    {
        return DB::table('quran_bookmarks')->where('user_id', $user->id)->orderByDesc('created_at')->orderByDesc('id')->get(['surah', 'ayah', 'created_at']);
    }

    /** @return bool memorised after the toggle (owner 2026-12-11: each verse on its own) */
    public function toggleMemorized(User $user, int $surah, int $ayah): bool
    {
        $q = DB::table('quran_hifz_ayahs')->where('user_id', $user->id)->where('surah', $surah)->where('ayah', $ayah);
        if ($q->exists()) {
            $q->delete();

            return false;
        }
        DB::table('quran_hifz_ayahs')->insertOrIgnore(['user_id' => $user->id, 'surah' => $surah, 'ayah' => $ayah, 'created_at' => now()]);

        return true;
    }

    /** Mark every verse of a surah memorised, or clear them all. @return list<int> memorised verses afterwards */
    public function setWholeSurah(User $user, int $surah, bool $memorized): array
    {
        DB::transaction(function () use ($user, $surah, $memorized) {
            if (! $memorized) {
                DB::table('quran_hifz_ayahs')->where('user_id', $user->id)->where('surah', $surah)->delete();

                return;
            }
            $now = now();
            $rows = array_map(fn ($a) => ['user_id' => $user->id, 'surah' => $surah, 'ayah' => $a, 'created_at' => $now], range(1, QuranMeta::AYAHS[$surah]));
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('quran_hifz_ayahs')->insertOrIgnore($chunk);
            }
        });

        return $this->memorizedAyahs($user, $surah);
    }

    /** @return list<int> memorised verses of one surah */
    public function memorizedAyahs(User $user, int $surah): array
    {
        return DB::table('quran_hifz_ayahs')->where('user_id', $user->id)->where('surah', $surah)->orderBy('ayah')->pluck('ayah')->map(fn ($a) => (int) $a)->all();
    }

    /** @return array<int, int> surah => verses memorised */
    public function hifz(User $user): array
    {
        return DB::table('quran_hifz_ayahs')->where('user_id', $user->id)->groupBy('surah')->selectRaw('surah, COUNT(*) AS n')
            ->pluck('n', 'surah')->map(fn ($n) => (int) $n)->all();
    }
}
