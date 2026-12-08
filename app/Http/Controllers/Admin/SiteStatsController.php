<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Stats\SiteStatsService;
use App\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin → পরিসংখ্যান: active students, monthly growth, per-course activity and exam participation. */
class SiteStatsController extends Controller
{
    public function index(Request $request, SiteStatsService $stats): View
    {
        // "All time" starts at the earliest thing on record — imported accounts carry the import date, but their
        // historical exam results go back further.
        $first = collect([
            User::query()->students()->min('users.created_at'),
            \App\Models\QuizAttempt::query()->min('submitted_at'),
        ])->filter()->map(fn ($d) => CarbonImmutable::parse($d))->min();
        [$from, $to, $preset] = DateRange::fromRequest($request, $first);

        return view('admin.site-stats', [
            'report' => $stats->report($from, $to),
            'from' => $from,
            'to' => $to,
            'preset' => $preset,
            'today' => CarbonImmutable::now()->startOfDay(),
        ]);
    }
}
