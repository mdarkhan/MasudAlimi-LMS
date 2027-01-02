<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Quiz;
use App\Services\Quiz\LeaderboardService;
use App\Support\PerPage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Student-facing leaderboards. Per-quiz visibility is enforced server-side by
 * Quiz::leaderboardVisibleAt() (results released AND admin left it visible), so a direct
 * URL cannot reveal a board early (brief §19, §54). The overall board only aggregates
 * released quizzes, so it is inherently safe to show. Only roll, name and score-derived
 * figures are exposed — never guardian, contact or points (brief §49).
 */
class LeaderboardController extends Controller
{
    public function __construct(private readonly LeaderboardService $leaderboards) {}

    public function overall(Request $request): View
    {
        $now = CarbonImmutable::now();
        $rows = $this->leaderboards->overallLeaderboard($now);

        return view('student.leaderboards.overall', [
            'rows' => $this->paginate($rows, $request),
            'me' => $rows->firstWhere('user_id', $request->user()->getKey()),
            'myPage' => $this->pageOf($rows, $request),
            'quizzes' => $this->visibleQuizzes($now),
        ]);
    }

    public function quiz(Request $request, Quiz $quiz): View
    {
        $now = CarbonImmutable::now();

        // The gate: a per-quiz board is unavailable until results are released and the
        // admin has left it visible. abort(404) so an early URL leaks nothing.
        abort_unless($quiz->leaderboardVisibleAt($now), 404);

        $rows = $this->leaderboards->quizLeaderboard($quiz);

        return view('student.leaderboards.quiz', [
            'quiz' => $quiz,
            'rows' => $this->paginate($rows, $request),
            'me' => $rows->firstWhere('user_id', $request->user()->getKey()),
            'myPage' => $this->pageOf($rows, $request),
            'quizzes' => $this->visibleQuizzes($now),
        ]);
    }

    /** The page of the paginated board that holds the signed-in student's row (1 when they are not on it). */
    private function pageOf(Collection $rows, Request $request): int
    {
        $index = $rows->search(fn (array $row) => $row['user_id'] === $request->user()->getKey());

        return $index === false ? 1 : intdiv($index, PerPage::resolve($request)) + 1;
    }

    /** Quizzes whose leaderboard a student may currently open — for the picker. */
    private function visibleQuizzes(CarbonImmutable $now): Collection
    {
        return Quiz::query()
            ->with('course:id,title,is_free,sort_order')
            ->where('status', '!=', Quiz::STATUS_DRAFT)
            ->where('leaderboard_visible', true)
            ->get()
            ->filter(fn (Quiz $quiz) => $quiz->leaderboardVisibleAt($now))
            ->sort(fn (Quiz $a, Quiz $b) => match (true) {
                $a->ends_at === null && $b->ends_at === null => \App\Support\TableSort::compare($b->title, $a->title),
                $a->ends_at === null => 1,
                $b->ends_at === null => -1,
                default => ($b->ends_at->getTimestamp() <=> $a->ends_at->getTimestamp()) ?: \App\Support\TableSort::compare($b->title, $a->title),
            })
            ->values();
    }

    /**
     * Paginate an already-ranked collection for display. Ranking must run over the full
     * set first (it is global), so this slices the computed rows rather than the query.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return LengthAwarePaginator<array<string, mixed>>
     */
    private function paginate(Collection $rows, Request $request): LengthAwarePaginator
    {
        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = PerPage::resolve($request);

        return new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );
    }
}
