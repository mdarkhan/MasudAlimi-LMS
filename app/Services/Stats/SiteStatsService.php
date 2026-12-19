<?php

namespace App\Services\Stats;

use App\Models\Course;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Admin → পরিসংখ্যান (owner 2026-12-08). Read-only, computed on demand from what the site already records —
 * nothing new is stored or cached.
 *
 * A student counts as ACTIVE on a day when they did something on the site that day: started/submitted an exam
 * or practice, opened a lesson, ticked an amol, or read/listened to the Quran while signed in. Only student
 * accounts count; staff are left out everywhere.
 */
class SiteStatsService
{
    /** @return array<string, mixed> */
    public function report(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $start = $from->startOfDay();
        $end = $to->endOfDay();

        $activeStudents = User::query()->students()->where('status', User::STATUS_ACTIVE)->count();
        $activeInPeriod = (int) DB::query()->fromSub($this->activity($start, $end), 'a')->distinct()->count('a.user_id');
        $newInPeriod = User::query()->students()->whereBetween('users.created_at', [$start, $end])->count();
        $attemptsInPeriod = QuizAttempt::query()->where('kind', QuizAttempt::KIND_OFFICIAL)
            ->whereIn('status', QuizAttempt::RANKABLE_STATUSES)
            ->whereIn('user_id', $this->studentIds())
            ->whereBetween('submitted_at', [$start, $end])->count();

        $exams = $this->exams($start, $end);

        return [
            'active_students' => $activeStudents,
            'active_in_period' => $activeInPeriod,
            'new_in_period' => $newInPeriod,
            'attempts_in_period' => $attemptsInPeriod,
            'avg_participation' => $exams->isEmpty() ? null : (int) round($exams->avg('rate')),
            'logged_in_30' => User::query()->students()->where('last_login_at', '>=', CarbonImmutable::now()->subDays(30))->count(),
            'months' => $this->months(),
            'courses' => $this->courses($start, $end),
            'exams' => $exams,
        ];
    }

    /** Student ids (staff excluded) — a subquery. */
    private function studentIds(): QueryBuilder
    {
        return User::query()->students()->select('users.id')->toBase();
    }

    /**
     * (user_id, day) rows of student activity in a window, from every source.
     */
    private function activity(CarbonImmutable $start, CarbonImmutable $end, ?int $courseId = null): QueryBuilder
    {
        $attempts = DB::table('quiz_attempts as qa')
            ->selectRaw('qa.user_id, DATE(COALESCE(qa.submitted_at, qa.started_at, qa.created_at)) as d')
            ->whereRaw('COALESCE(qa.submitted_at, qa.started_at, qa.created_at) BETWEEN ? AND ?', [$start, $end])
            ->when($courseId, fn ($q) => $q->join('quizzes as qz', 'qz.id', '=', 'qa.quiz_id')->where('qz.course_id', $courseId));

        $views = DB::table('lesson_views as lv')
            ->selectRaw('lv.user_id, DATE(lv.viewed_at) as d')
            ->whereBetween('lv.viewed_at', [$start, $end])
            ->when($courseId, fn ($q) => $q->join('lessons as l', 'l.id', '=', 'lv.lesson_id')->where('l.course_id', $courseId));

        $union = $attempts->unionAll($views);

        if ($courseId === null) {
            $union->unionAll(DB::table('amol_entries')->selectRaw('user_id, date as d')
                ->where('is_done', true)->whereBetween('date', [$start->toDateString(), $end->toDateString()]));
            $union->unionAll(DB::table('quran_visitor_days')->selectRaw('user_id, date as d')
                ->whereNotNull('user_id')->whereBetween('date', [$start->toDateString(), $end->toDateString()]));
        }

        return DB::query()->fromSub($union, 'u')->select('u.user_id', 'u.d')->whereIn('u.user_id', $this->studentIds());
    }

    /** The last 12 calendar months: new students, active students, exam takers. */
    private function months(): Collection
    {
        $first = CarbonImmutable::now()->startOfMonth()->subMonths(11);
        $end = CarbonImmutable::now()->endOfDay();

        $active = DB::query()->fromSub($this->activity($first, $end), 'a')
            ->selectRaw("DATE_FORMAT(a.d, '%Y-%m') ym, COUNT(DISTINCT a.user_id) n")->groupBy('ym')->pluck('n', 'ym');
        $new = User::query()->students()->where('users.created_at', '>=', $first)
            ->selectRaw("DATE_FORMAT(users.created_at, '%Y-%m') ym, COUNT(*) n")->groupBy('ym')->toBase()->pluck('n', 'ym');
        $takers = DB::table('quiz_attempts')->where('kind', QuizAttempt::KIND_OFFICIAL)
            ->whereIn('status', QuizAttempt::RANKABLE_STATUSES)->whereIn('user_id', $this->studentIds())
            ->where('submitted_at', '>=', $first)
            ->selectRaw("DATE_FORMAT(submitted_at, '%Y-%m') ym, COUNT(DISTINCT user_id) n")->groupBy('ym')->pluck('n', 'ym');

        return collect(range(0, 11))->map(function ($i) use ($first, $active, $new, $takers) {
            $m = $first->addMonths($i);
            $key = $m->format('Y-m');

            return (object) ['month' => $m, 'active' => (int) ($active[$key] ?? 0), 'new' => (int) ($new[$key] ?? 0), 'takers' => (int) ($takers[$key] ?? 0)];
        });
    }

    /** Per course: who is enrolled, who was active in it in the window, how many of its exams ran. */
    private function courses(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        $enrolled = DB::table('course_user')->whereIn('user_id', $this->studentIds())
            ->selectRaw('course_id, COUNT(*) n')->groupBy('course_id')->pluck('n', 'course_id');

        return Course::query()->orderBy('sort_order')->orderBy('id')->get(['id', 'title'])->map(function (Course $c) use ($start, $end, $enrolled) {
            $active = (int) DB::query()->fromSub($this->activity($start, $end, $c->id), 'a')->distinct()->count('a.user_id');
            $exams = Quiz::query()->where('course_id', $c->id)->where('status', '!=', Quiz::STATUS_DRAFT)
                ->whereHas('attempts', fn ($q) => $q->where('kind', QuizAttempt::KIND_OFFICIAL)->whereBetween('submitted_at', [$start, $end]))
                ->count();

            return (object) ['id' => $c->id, 'title' => $c->title, 'enrolled' => (int) ($enrolled[$c->id] ?? 0), 'active' => $active, 'exams' => $exams];
        })->sortByDesc('active')->values();
    }

    /**
     * Exams that ran in the window (an official result submitted in it), newest first: participants against the
     * students who could take it today (active, with access to the course). The base is today's roster, so for
     * an old exam the rate is approximate.
     */
    private function exams(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        $quizzes = Quiz::query()->where('status', '!=', Quiz::STATUS_DRAFT)
            ->whereHas('attempts', fn ($q) => $q->where('kind', QuizAttempt::KIND_OFFICIAL)->whereBetween('submitted_at', [$start, $end]))
            ->select(['id', 'title', 'course_id', 'starts_at', 'created_at'])
            ->addSelect(['participants' => QuizAttempt::query()->selectRaw('COUNT(DISTINCT user_id)')
                ->whereColumn('quiz_id', 'quizzes.id')->where('kind', QuizAttempt::KIND_OFFICIAL)
                ->whereIn('status', QuizAttempt::RANKABLE_STATUSES)->whereIn('user_id', $this->studentIds())])
            ->orderByDesc(DB::raw('COALESCE(starts_at, created_at)'))
            ->limit(30)
            ->get();

        $eligible = [];

        return $quizzes->map(function (Quiz $q) use (&$eligible) {
            $key = $q->course_id ?? 0;
            $eligible[$key] ??= User::query()->students()->where('status', User::STATUS_ACTIVE)
                ->when($q->course_id, fn ($u) => $u->where(fn ($w) => $w
                    ->when(! in_array((int) $q->course_id, \App\Models\Course::gatedIds(), true),
                        fn ($open) => $open->where('course_access', '!=', User::ACCESS_ENROLLMENT),
                        fn ($none) => $none->whereRaw('0 = 1'))
                    ->orWhereHas('enrolledCourses', fn ($c) => $c->whereKey($q->course_id))))
                ->count();
            $base = max($eligible[$key], (int) $q->participants);

            return (object) [
                'id' => $q->id, 'title' => $q->title, 'date' => $q->starts_at ?? $q->created_at,
                'participants' => (int) $q->participants, 'eligible' => $base,
                'rate' => $base > 0 ? round($q->participants / $base * 100) : 0,
            ];
        });
    }
}
