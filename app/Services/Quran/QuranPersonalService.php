<?php

namespace App\Services\Quran;

use App\Models\User;
use App\Support\QuranMeta;
use Illuminate\Support\Facades\DB;

/**
 * Bookmarks and hifz progress for signed-in readers (owner 2026-12-08) — the only writer of quran_bookmarks /
 * quran_hifz. Surah/verse numbers are checked against QuranMeta::AYAHS; memorised counts are clamped to the surah.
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

    public function setMemorized(User $user, int $surah, int $count): int
    {
        $count = max(0, min($count, QuranMeta::AYAHS[$surah]));
        if ($count === 0) {
            DB::table('quran_hifz')->where('user_id', $user->id)->where('surah', $surah)->delete();
        } else {
            DB::table('quran_hifz')->upsert([['user_id' => $user->id, 'surah' => $surah, 'memorized' => $count, 'updated_at' => now()]], ['user_id', 'surah'], ['memorized', 'updated_at']);
        }

        return $count;
    }

    public function memorized(User $user, int $surah): int
    {
        return (int) DB::table('quran_hifz')->where('user_id', $user->id)->where('surah', $surah)->value('memorized');
    }

    /** @return array<int, int> surah => verses memorised */
    public function hifz(User $user): array
    {
        return DB::table('quran_hifz')->where('user_id', $user->id)->pluck('memorized', 'surah')->map(fn ($n) => (int) $n)->all();
    }
}
