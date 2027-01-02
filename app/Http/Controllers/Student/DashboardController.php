<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Notice;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Amol\AmolService;
use App\Services\Amol\AmolStatsService;
use App\Services\Calendar\PrayerTimeService;
use App\Services\Feedback\FeedbackResponseService;
use App\Services\Progress\LessonProgressService;
use App\Services\Quiz\LeaderboardService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly LeaderboardService $leaderboards,
        private readonly LessonProgressService $progress,
        private readonly AmolService $amol,
        private readonly AmolStatsService $amolStats,
        private readonly PrayerTimeService $prayers,
        private readonly FeedbackResponseService $feedback,
    ) {}

    public function index(): View
    {
        $user = auth()->user();
        $now = CarbonImmutable::now();

        // Overall figures come from the SAME service that powers the leaderboard, so the
        // dashboard can never disagree with it (brief §24). null until a released,
        // counted attempt exists — never fabricated.
        $overall = $this->leaderboards->studentOverall($user, $now);
        $rankMovement = $this->rankMovement($user, $overall);

        // Exams completed = distinct official exams the student has a terminal attempt in.
        $completed = QuizAttempt::query()
            ->where('user_id', $user->getKey())
            ->where('kind', QuizAttempt::KIND_OFFICIAL)
            ->whereIn('status', QuizAttempt::RANKABLE_STATUSES)
            ->distinct()
            ->count('quiz_id');

        $courses = Course::query()
            ->where('is_published', true)
            ->withCount(['lessons' => fn ($q) => $q->where('is_published', true)])
            ->orderBy('sort_order')
            ->get();

        $continueLesson = $this->progress->recentlyViewedLesson($user);
        $nextLesson = $this->progress->nextUnviewedLesson($user, $continueLesson?->course)
            ?? $this->progress->nextUnviewedLesson($user);

        $upcomingExam = $this->upcomingOfficialExam($user, $now);
        $resumableAttempts = $this->resumableAttempts($user, $now);
        $recent = QuizAttempt::query()
            ->where('user_id', $user->getKey())
            ->where('kind', QuizAttempt::KIND_OFFICIAL)
            ->whereIn('status', QuizAttempt::RANKABLE_STATUSES)
            ->with('quiz')
            ->orderByDesc('submitted_at')
            ->limit(5)
            ->get();

        // "Today": ONE focus card — the single most useful next step — and three small facts.
        $live = \App\Support\Features::on('live_classes') ? app(\App\Services\Live\LiveClassService::class)->nextFor($user) : null;
        $focus = $this->focus($resumableAttempts->first(), $live, $upcomingExam, $continueLesson, $nextLesson);

        return view('student.dashboard', [
            'user' => $user,
            'completed' => $completed,
            'overall' => $overall,
            'rankMovement' => $rankMovement,
            'notices' => Notice::query()
                ->activeAt()
                ->forAudience(Notice::AUDIENCE_STUDENTS)
                ->where('show_card', true)
                ->orderByDesc('priority')
                ->limit(3)
                ->get(),
            // Open feedback forms not yet answered — shown until submitted or closed.
            'pendingFeedback' => $this->feedback->pendingFormsFor($user),
            // Classes still waiting for the student's online হাজিরা, nearest deadline first.
            'presencePending' => app(\App\Services\Attendance\PresenceService::class)->pendingFor($user),
            'recent' => $recent,
            'recentPoints' => $user->pointTransactions()->latest('id')->limit(5)->get(),
            'courses' => $courses,
            'courseProgress' => $courses->mapWithKeys(fn (Course $course) => [
                $course->id => [
                    ...$this->progress->courseProgress($user, $course),
                    'completed' => $this->progress->hasCompletedCourse($user, $course),
                ],
            ]),
            // whatever the focus card shows is not repeated further down
            'continueLesson' => ($focus['kind'] ?? null) === 'lesson' ? null : $continueLesson,
            'nextLesson' => ($focus['kind'] ?? null) === 'lesson' ? null : $nextLesson,
            'upcomingExam' => in_array($focus['kind'] ?? null, ['exam_open', 'exam_upcoming'], true) ? null : $upcomingExam,
            'resumableAttempts' => ($focus['kind'] ?? null) === 'resume' ? $resumableAttempts->slice(1)->values() : $resumableAttempts,
            'focus' => $focus,
            // what may change by itself while the page is open (x-ui.on-time)
            'watch' => collect([$live, $upcomingExam['quiz'] ?? null, ...$recent->pluck('quiz')])->filter(),
            'watchEvery' => $live?->isAwaited() ? 60 : null,
            'today' => [
                'date' => $now,
                'amol' => $this->amol->todayProgress($user),
                'streak' => $this->amolStats->forStudent($user, null, $now->startOfDay())['current_active'],
                'prayer' => $this->prayers->status($now),
                // the newest result the student may already see (release-gated, like everywhere else)
                'result' => $recent->first(fn (QuizAttempt $a) => $a->quiz->resultsReleasedAt($now)),
            ],
            'unseenResults' => $this->unseenResults($user, $now),
            'practiceSuggestions' => $this->practiceSuggestions($user, $now),
        ]);
    }

    /**
     * The one thing to do next, in priority order: finish an attempt already running (a practice waits
     * for a live class) → join a live class that is open → sit an exam that is open now → a live class within the
     * day → the next scheduled exam → carry on with lessons. Title/schedule only — never marks, questions or the answer key.
     *
     * @return array{kind: string, title: string, href: string, cta: string, meta: ?string, label?: string, icon?: string, clock?: ?array}|null
     */
    private function focus(?QuizAttempt $resume, ?\App\Models\LiveClass $live, ?array $exam, $continueLesson, $nextLesson): ?array
    {
        $joinable = $live && $live->isOpen() && $live->canJoin();
        // A half-done practice can wait; a class that is on now cannot.
        if ($resume && ($resume->isOfficial() || ! $joinable)) {
            return [
                'kind' => 'resume',
                'title' => $resume->quiz->title,
                'href' => $resume->isOfficial() ? route('student.attempts.show', $resume) : route('student.practice.show', $resume),
                'cta' => __('dashboard.resume_button'),
                'meta' => $resume->isOfficial() ? __('dashboard.resume_official') : __('dashboard.resume_practice'),
            ];
        }
        if ($live && ($joinable || ($exam['state'] ?? null) !== Quiz::STATE_OPEN)) {
            return [
                'kind' => $joinable ? 'live_open' : 'live_upcoming',
                'title' => $live->title,
                'href' => route('student.live.show', $live),
                'cta' => $live->actionLabel(),
                'label' => __('nav.live_classes').' — '.__('live.state_'.$live->phase()),
                'icon' => $live->isAudio() ? 'microphone' : 'video',
                'clock' => now()->lt($live->starts_at) && $live->phase() !== 'live' ? $live->clock() : null,
                'meta' => dt_label($live->starts_at),
            ];
        }
        if ($exam) {
            $open = $exam['state'] === Quiz::STATE_OPEN;

            return [
                'kind' => $open ? 'exam_open' : 'exam_upcoming',
                'title' => $exam['quiz']->title,
                'href' => route('student.exams.index'),
                'cta' => $open ? __('dashboard.focus_exam_go') : __('dashboard.exam_view'),
                'clock' => $open ? null : $exam['quiz']->clock(),
                'meta' => $open
                    ? ($exam['quiz']->ends_at ? __('dashboard.focus_closes', ['when' => dt_label($exam['quiz']->ends_at)]) : null)
                    : __('dashboard.focus_starts', ['when' => dt_label($exam['quiz']->starts_at)]),
            ];
        }
        $lesson = $continueLesson ?? $nextLesson;
        if ($lesson) {
            return [
                'kind' => 'lesson',
                'title' => $lesson->title,
                'href' => route('student.courses.show', $lesson->slug),
                'cta' => $continueLesson ? __('dashboard.continue_button') : __('dashboard.next_lesson_button'),
                'meta' => $continueLesson ? __('dashboard.continue_heading') : __('dashboard.next_lesson_heading'),
            ];
        }

        return null;
    }

    /**
     * Compares the overall rank the student last saw on this dashboard against today's,
     * then updates the stored value — purely a display concern (brief: ranking itself
     * lives only in LeaderboardService, never re-derived here).
     *
     * @return 'up'|'down'|'same'|null
     */
    private function rankMovement(User $user, ?array $overall): ?string
    {
        $previous = $user->last_seen_overall_rank;
        $current = $overall['rank'] ?? null;

        $movement = match (true) {
            $current === null || $previous === null => null,
            $current < $previous => 'up',     // a lower rank number is better
            $current > $previous => 'down',
            default => 'same',
        };

        if ($current !== null && $current !== $previous) {
            $user->forceFill(['last_seen_overall_rank' => $current])->save();
        }

        return $movement;
    }

    /**
     * The single most relevant official exam to highlight: an already-open one the
     * student hasn't touched yet, else the soonest upcoming one. Excludes any quiz the
     * student already has an attempt for (in progress is covered by the resume card;
     * completed by results) — the same simplification ExamController's own listing uses.
     * Only title/course/schedule are ever touched — never marks, questions or the answer key.
     */
    private function upcomingOfficialExam(User $user, CarbonImmutable $now): ?array
    {
        $attemptedQuizIds = QuizAttempt::query()
            ->where('user_id', $user->getKey())
            ->where('kind', QuizAttempt::KIND_OFFICIAL)
            ->pluck('quiz_id');

        $quiz = Quiz::query()
            ->where('status', '!=', Quiz::STATUS_DRAFT)
            ->whereNotIn('id', $attemptedQuizIds)
            ->with('course:id,title')
            ->withCount(['questions as active_questions_count' => fn ($q) => $q->where('is_active', true)])
            ->get()
            ->filter(fn (Quiz $quiz) => in_array($quiz->officialState($now), [Quiz::STATE_OPEN, Quiz::STATE_UPCOMING], true))
            // A self sign-up only sees exams of courses they are enrolled in here.
            ->filter(fn (Quiz $quiz) => $user->canAccessCourse($quiz->course_id))
            ->sort(function (Quiz $a, Quiz $b) use ($now) {
                $aOpen = $a->officialState($now) === Quiz::STATE_OPEN;
                $bOpen = $b->officialState($now) === Quiz::STATE_OPEN;

                return ($bOpen <=> $aOpen) ?: ($a->starts_at?->getTimestamp() ?? 0) <=> ($b->starts_at?->getTimestamp() ?? 0);
            })
            ->first();

        if (! $quiz) {
            return null;
        }

        $state = $quiz->officialState($now);

        return [
            'quiz' => $quiz,
            'state' => $state,
            'startable' => $state === Quiz::STATE_OPEN && $quiz->isOpenAt($now) && $quiz->active_questions_count > 0,
        ];
    }

    /**
     * Official and practice attempts the student left mid-way — a still-valid resume
     * target, never one already past its deadline (that would 409 and finalise as expired).
     *
     * @return Collection<int, QuizAttempt>
     */
    private function resumableAttempts(User $user, CarbonImmutable $now): Collection
    {
        return QuizAttempt::query()
            ->where('user_id', $user->getKey())
            ->where('status', QuizAttempt::STATUS_IN_PROGRESS)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->with('quiz')
            ->orderByDesc('started_at')
            ->limit(3)
            ->get();
    }

    /**
     * Released official results the student has not yet looked at (results_seen_at is
     * set the moment they open /results, so this naturally clears itself).
     *
     * @return Collection<int, QuizAttempt>
     */
    private function unseenResults(User $user, CarbonImmutable $now): Collection
    {
        return QuizAttempt::query()
            ->where('user_id', $user->getKey())
            ->where('kind', QuizAttempt::KIND_OFFICIAL)
            ->whereIn('status', QuizAttempt::RANKABLE_STATUSES)
            ->whereNull('results_seen_at')
            ->with('quiz')
            ->orderByDesc('submitted_at')
            ->get()
            ->filter(fn (QuizAttempt $attempt) => $attempt->quiz->resultsReleasedAt($now))
            ->take(3)
            ->values();
    }

    /**
     * Quizzes the student has already sat officially, where Practice Mode has since
     * opened (brief §10 — never before results are released) and they haven't tried yet.
     *
     * @return Collection<int, Quiz>
     */
    private function practiceSuggestions(User $user, CarbonImmutable $now): Collection
    {
        $attemptedQuizIds = QuizAttempt::query()
            ->where('user_id', $user->getKey())
            ->where('kind', QuizAttempt::KIND_OFFICIAL)
            ->whereIn('status', QuizAttempt::RANKABLE_STATUSES)
            ->pluck('quiz_id')
            ->unique();

        if ($attemptedQuizIds->isEmpty()) {
            return collect();
        }

        $practicedQuizIds = QuizAttempt::query()
            ->where('user_id', $user->getKey())
            ->where('kind', QuizAttempt::KIND_PRACTICE)
            ->pluck('quiz_id')
            ->unique();

        return Quiz::query()
            ->whereIn('id', $attemptedQuizIds)
            ->whereNotIn('id', $practicedQuizIds)
            ->with('course:id,title')
            ->get()
            ->filter(fn (Quiz $quiz) => $quiz->practiceAvailableAt($now))
            ->take(3)
            ->values();
    }
}
