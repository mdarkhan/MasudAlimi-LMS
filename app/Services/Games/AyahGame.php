<?php

namespace App\Services\Games;

use App\Models\GamePuzzle;
use App\Support\QuranMeta;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * আয়াত চেনো — hear/read a verse, pick its surah out of four. Five rounds: two from Juz Amma, two from well-known
 * surahs, one from anywhere. Open to guests.
 *
 * Only verse NUMBERS are stored; the browser fetches text, translation and recitation straight from Al Quran Cloud,
 * like the reader (nothing copied, nothing proxied). Because of that the browser must be told which verse to fetch, so
 * a player who opens the developer tools can work the answer out — accepted: this game gives no points, rank or prize.
 *
 * Never picked: verse 1 of any surah (muqatta'at and openings shared between surahs), 42:2 (عسق) and 83:10 (also
 * repeated in al-Mursalat) — verses that could honestly belong to more than one surah.
 */
class AyahGame implements GameType
{
    public const KEY = 'ayah';
    public const JUZ_AMMA = [78, 114];
    public const FAMILIAR = [1, 2, 3, 12, 18, 19, 24, 31, 36, 55, 56, 59, 67, 71, 73];
    private const EXCLUDED = ['42:2', '83:10'];

    public function key(): string
    {
        return self::KEY;
    }

    public function guestsMayPlay(): bool
    {
        return true;
    }

    public function generate(CarbonImmutable $date): ?array
    {
        $rng = new Randomizer(new Mt19937(crc32(self::KEY.'|'.$date->toDateString())));
        $juzAmma = range(self::JUZ_AMMA[0], self::JUZ_AMMA[1]);
        $pools = [$juzAmma, $juzAmma, self::FAMILIAR, self::FAMILIAR, range(1, QuranMeta::SURAHS)];

        $rounds = [];
        $answers = [];
        $used = [];
        foreach ($pools as $pool) {
            $left = array_values(array_diff($pool, $used));
            $surah = $left[$rng->getInt(0, count($left) - 1)];
            $used[] = $surah;
            do {
                $ayah = $rng->getInt(2, QuranMeta::AYAHS[$surah]);
            } while (in_array($surah.':'.$ayah, self::EXCLUDED, true));

            $others = $rng->shuffleArray(array_values(array_diff($pool, [$surah])));
            $choices = $rng->shuffleArray([$surah, ...array_slice($others, 0, 3)]);
            $rounds[] = ['verse' => self::globalNumber($surah, $ayah), 'choices' => $choices];
            $answers[] = ['surah' => $surah, 'ayah' => $ayah];
        }

        return ['payload' => ['rounds' => $rounds], 'answer' => ['rounds' => $answers]];
    }

    public function rounds(GamePuzzle $puzzle): int
    {
        return count($puzzle->payload['rounds'] ?? []);
    }

    public function present(GamePuzzle $puzzle): array
    {
        return array_map(fn (array $r) => [
            'verse' => (int) $r['verse'],
            'choices' => array_map(fn ($s) => ['id' => (int) $s, 'name' => QuranMeta::BN_NAMES[(int) $s]], $r['choices']),
        ], $puzzle->payload['rounds'] ?? []);
    }

    public function check(GamePuzzle $puzzle, int $round, mixed $given): array
    {
        $r = $puzzle->payload['rounds'][$round] ?? null;
        $key = $puzzle->answer['rounds'][$round] ?? null;
        abort_if($r === null || $key === null, 404);
        $choices = array_map('intval', $r['choices']);
        if (! (is_int($given) || (is_string($given) && ctype_digit($given))) || ! in_array((int) $given, $choices, true)) {
            throw ValidationException::withMessages(['given' => __('games.bad_answer')]);
        }

        return [
            'correct' => (int) $given === (int) $key['surah'],
            'reveal' => [
                'surah' => (int) $key['surah'],
                'ayah' => (int) $key['ayah'],
                'name' => QuranMeta::BN_NAMES[(int) $key['surah']],
                'url' => route('quran.verse', [$key['surah'], $key['ayah']]),
            ],
        ];
    }

    /** Verse number counted through the whole Quran (1–6236) — what Al Quran Cloud's /ayah/{n} takes. */
    public static function globalNumber(int $surah, int $ayah): int
    {
        $n = 0;
        for ($s = 1; $s < $surah; $s++) {
            $n += QuranMeta::AYAHS[$s];
        }

        return $n + $ayah;
    }
}
