<?php

namespace App\Services\Quran;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Al-Quran page usage: the only writer of quran_visitor_days / quran_surah_days, and the reports read from them.
 * The browser sends small time deltas (≤ MAX_DELTA seconds each) while someone reads or listens; each one is added
 * to today's rows with a single upsert, so the cost per visitor is one tiny write every half minute.
 */
class QuranUsageService
{
    /** No single heartbeat may add more than this (the page sends every 30 s; anything bigger is not believed). */
    public const MAX_DELTA = 90;

    public function record(string $visitor, ?int $userId, int $surah, int $readSeconds, int $listenSeconds): void
    {
        $read = max(0, min(self::MAX_DELTA, $readSeconds));
        $listen = max(0, min(self::MAX_DELTA, $listenSeconds));
        if ($read === 0 && $listen === 0) {
            return;
        }

        $date = CarbonImmutable::now()->toDateString();   // Dhaka (APP_TIMEZONE)
        $now = now();

        DB::statement(
            'INSERT INTO quran_visitor_days (date, visitor, user_id, read_seconds, listen_seconds, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE read_seconds = read_seconds + VALUES(read_seconds),
                 listen_seconds = listen_seconds + VALUES(listen_seconds),
                 user_id = COALESCE(VALUES(user_id), user_id), updated_at = VALUES(updated_at)',
            [$date, $visitor, $userId, $read, $listen, $now, $now],
        );

        if ($surah >= 1 && $surah <= 114) {
            DB::statement(
                'INSERT INTO quran_surah_days (date, surah, read_seconds, listen_seconds) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE read_seconds = read_seconds + VALUES(read_seconds),
                     listen_seconds = listen_seconds + VALUES(listen_seconds)',
                [$date, $surah, $read, $listen],
            );
        }
    }

    /**
     * Everything the statistics page shows for one date range (inclusive).
     *
     * @return array{visitors:int, signed_in:int, read_seconds:int, listen_seconds:int, listeners:int,
     *               days: Collection<int, object>, surahs: Collection<int, object>, people: Collection<int, object>}
     */
    public function report(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $range = [$from->toDateString(), $to->toDateString()];
        $base = fn () => DB::table('quran_visitor_days')->whereBetween('date', $range);

        $totals = $base()->selectRaw('COUNT(DISTINCT visitor) visitors, COUNT(DISTINCT user_id) signed_in,
                COALESCE(SUM(read_seconds), 0) read_s, COALESCE(SUM(listen_seconds), 0) listen_s,
                COUNT(DISTINCT CASE WHEN listen_seconds > 0 THEN visitor END) listeners')->first();

        // One row per calendar day in the range, zero-filled, so the chart has no gaps.
        $byDay = $base()->groupBy('date')
            ->selectRaw('date, COUNT(*) visitors, SUM(read_seconds) read_s, SUM(listen_seconds) listen_s')
            ->get()->keyBy(fn ($r) => (string) $r->date);
        $days = collect();
        for ($d = $from; $d->lte($to); $d = $d->addDay()) {
            $row = $byDay->get($d->toDateString());
            $days->push((object) [
                'date' => $d,
                'visitors' => (int) ($row->visitors ?? 0),
                'read_s' => (int) ($row->read_s ?? 0),
                'listen_s' => (int) ($row->listen_s ?? 0),
            ]);
        }

        $surahs = DB::table('quran_surah_days')->whereBetween('date', $range)->groupBy('surah')
            ->selectRaw('surah, SUM(read_seconds) read_s, SUM(listen_seconds) listen_s')
            ->orderByRaw('SUM(read_seconds) + SUM(listen_seconds) DESC')->limit(10)->get();

        // Signed-in people who spent the most time (guests are counted above, never named).
        $people = DB::table('quran_visitor_days')->whereBetween('quran_visitor_days.date', $range)
            ->whereNotNull('quran_visitor_days.user_id')
            ->join('users', 'users.id', '=', 'quran_visitor_days.user_id')
            ->groupBy('users.id', 'users.name', 'users.name_en', 'users.roll')
            ->selectRaw('users.id, users.name, users.name_en, users.roll, SUM(read_seconds) read_s, SUM(listen_seconds) listen_s, COUNT(DISTINCT date) days')
            ->orderByRaw('SUM(listen_seconds) + SUM(read_seconds) DESC')->limit(15)->get();

        return [
            'visitors' => (int) $totals->visitors,
            'signed_in' => (int) $totals->signed_in,
            'read_seconds' => (int) $totals->read_s,
            'listen_seconds' => (int) $totals->listen_s,
            'listeners' => (int) $totals->listeners,
            'days' => $days,
            'surahs' => $surahs,
            'people' => $people,
        ];
    }

    /** All-time totals (the dashboard card and the page header). */
    public function allTime(): object
    {
        return DB::table('quran_visitor_days')->selectRaw('COUNT(DISTINCT visitor) visitors,
            COALESCE(SUM(read_seconds), 0) read_s, COALESCE(SUM(listen_seconds), 0) listen_s, MIN(date) since')->first();
    }
}
