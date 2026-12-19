<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\Games\GameRegistry;
use App\Services\Games\GameService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Admin → খেলাঘর: today's puzzles (with their keys — staff only) and who played over the last 14 days. Read-only. */
class GameStatsController extends Controller
{
    public const DAYS = 14;

    public function index(GameService $service, GameRegistry $games): View
    {
        $today = CarbonImmutable::now()->startOfDay();
        $from = $today->subDays(self::DAYS - 1);
        $studentIds = DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->where('roles.name', Role::STUDENT)->select('role_user.user_id');

        $rows = DB::table('game_plays as gp')->join('game_puzzles as p', 'p.id', '=', 'gp.puzzle_id')
            ->where('p.puzzle_date', '>=', $from->toDateString())
            ->where(fn ($q) => $q->whereNull('gp.user_id')->orWhereIn('gp.user_id', $studentIds))
            ->groupBy('p.game', 'p.puzzle_date')
            ->selectRaw('p.game, p.puzzle_date,
                SUM(gp.user_id IS NOT NULL) as students, SUM(gp.user_id IS NULL) as guests,
                SUM(gp.finished_at IS NOT NULL) as finished,
                AVG(CASE WHEN gp.finished_at IS NOT NULL THEN gp.score * 100.0 / NULLIF(gp.max_score, 0) END) as avg_pct')
            ->get()->groupBy('game');

        $days = collect(range(0, self::DAYS - 1))->map(fn ($i) => $today->subDays($i));
        $sections = collect($games->keys())->map(function ($key) use ($rows, $days, $service, $games) {
            $puzzle = $service->puzzle($key);
            $byDate = ($rows->get($key) ?? collect())->keyBy(fn ($r) => CarbonImmutable::parse($r->puzzle_date)->toDateString());

            return [
                'key' => $key,
                'number' => $puzzle ? $service->number($puzzle) : null,
                'today' => $puzzle ? $games->get($key)->present($puzzle) : [],
                'answer' => $puzzle?->answer,
                'days' => $days->map(fn ($d) => ['date' => $d, 'row' => $byDate->get($d->toDateString())]),
            ];
        });

        return view('admin.games.index', ['sections' => $sections, 'studentsTotal' => DB::table('users')->whereIn('id', $studentIds)->where('status', 'active')->count()]);
    }
}
