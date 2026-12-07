<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Quran\QuranUsageService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin → Al-Quran statistics: how many people came and how long they read and listened, for a chosen period. */
class QuranStatsController extends Controller
{
    public const PRESETS = ['7', '30', '90', 'month', 'all'];

    public function index(Request $request, QuranUsageService $usage): View
    {
        $today = CarbonImmutable::now()->startOfDay();
        $allTime = $usage->allTime();
        $preset = in_array($request->query('range'), self::PRESETS, true) ? $request->query('range') : null;

        $parse = function ($v) {
            try {
                return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? CarbonImmutable::createFromFormat('Y-m-d', $v)->startOfDay() : null;
            } catch (\Throwable) {
                return null;
            }
        };
        $from = $parse($request->query('from'));
        $to = $parse($request->query('to'));

        if ($from === null && $to === null) {
            $preset ??= '30';
            [$from, $to] = match ($preset) {
                '7' => [$today->subDays(6), $today],
                '90' => [$today->subDays(89), $today],
                'month' => [$today->startOfMonth(), $today],
                'all' => [$allTime->since ? CarbonImmutable::parse($allTime->since)->startOfDay() : $today, $today],
                default => [$today->subDays(29), $today],
            };
        } else {
            $preset = null;
            $from ??= $today->subDays(29);
            $to ??= $today;
        }
        if ($to->gt($today)) {
            $to = $today;
        }
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) > 730) {   // a chart of more than two years of days is unreadable
            $from = $to->subDays(730);
        }

        return view('admin.quran-stats', [
            'report' => $usage->report($from, $to),
            'allTime' => $allTime,
            'from' => $from,
            'to' => $to,
            'today' => $today,
            'preset' => $preset,
        ]);
    }
}
