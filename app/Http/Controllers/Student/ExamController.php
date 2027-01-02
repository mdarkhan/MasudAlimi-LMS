<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Services\Import\BengaliText;
use App\Support\CourseFolds;
use App\Support\TableSort;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Student Exams listing (Phase 6 foundation). Informational only — it never starts,
 * debits or creates an attempt; QuizAttemptService remains authoritative for that
 * (the live Start/Resume flow is Phase 7). Correct answers are never loaded or shown.
 */
class ExamController extends Controller
{
    public function index(Request $request): View
    {
        $user = auth()->user();
        $now = CarbonImmutable::now();
        $search = trim((string) $request->query('q', ''));
        $courseId = $request->query('course');

        // Draft quizzes are never visible. Options (and their answer key) are never loaded.
        $quizzes = Quiz::query()
            ->where('status', '!=', Quiz::STATUS_DRAFT)
            ->with('course')
            ->withCount(['questions as active_questions_count' => fn ($q) => $q->where('is_active', true)])
            ->get()
            // by start time; exams imported without a date come first (they are the oldest), in exam-number order
            ->sort(fn (Quiz $a, Quiz $b) => match (true) {
                $a->starts_at === null && $b->starts_at === null => TableSort::compare($a->title, $b->title),
                $a->starts_at === null => -1,
                $b->starts_at === null => 1,
                default => ($a->starts_at->getTimestamp() <=> $b->starts_at->getTimestamp()) ?: TableSort::compare($a->title, $b->title),
            })
            ->values();

        // Courses that actually have exams, for the course picker (before narrowing by it).
        $courses = $quizzes->pluck('course')->filter()->unique('id')->sortBy(fn ($c) => $c->place())->values();

        if (filled($courseId)) {
            $quizzes = $quizzes->filter(fn (Quiz $quiz) => (string) $quiz->course_id === (string) $courseId);
        }
        if ($search !== '') {
            // Bengali or Latin digits, either spelling of য়/ড়/ঢ়, any case: "সীরাত ২৮" finds "সীরাত-২৮", so does "28".
            $key = fn (string $text) => mb_strtolower(BengaliText::toLatinDigits(strtr($text, [
                "\u{09DF}" => "\u{09AF}\u{09BC}", "\u{09DC}" => "\u{09A1}\u{09BC}", "\u{09DD}" => "\u{09A2}\u{09BC}",
            ])));
            $needle = preg_replace('/[\s\-–—_]+/u', '', $key($search));
            $quizzes = $quizzes->filter(fn (Quiz $quiz) => str_contains(
                preg_replace('/[\s\-–—_]+/u', '', $key($quiz->title.' '.($quiz->course?->title ?? ''))), $needle));
        }

        $attempts = QuizAttempt::query()
            ->where('user_id', $user->getKey())
            ->where('kind', QuizAttempt::KIND_OFFICIAL)
            ->get()
            ->groupBy('quiz_id')
            ->map(fn ($group) => $group->sortByDesc('attempt_no')->first());

        // Practices left half-way, so the card continues them instead of starting over.
        $practising = QuizAttempt::query()
            ->where('user_id', $user->getKey())
            ->where('kind', QuizAttempt::KIND_PRACTICE)
            ->where('status', QuizAttempt::STATUS_IN_PROGRESS)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->pluck('id', 'quiz_id');

        // What is on now, coming or waiting for its result stays in sight; everything else lies in its course's folder (owner 2027-01-02).
        $groups = ['open' => [], 'upcoming' => [], 'completed' => []];
        $past = [];

        foreach ($quizzes as $quiz) {
            $card = $this->card($quiz, $attempts->get($quiz->id), $practising->get($quiz->id), $user, $now);
            if (isset($groups[$card['group']]) && ($card['group'] !== 'completed' || $card['results_pending'])) {
                $groups[$card['group']][] = $card;
            } else {
                $past[] = $card;
            }
        }

        return view('student.exams.index', [
            'user' => $user,
            'groups' => $groups,
            'folds' => CourseFolds::of(TableSort::natural(collect($past), fn (array $card) => $card['quiz']->title), fn (array $card) => $card['quiz']->course),
            'cards' => collect($groups)->flatten(1)->concat($past),
            'courses' => $courses,
            'search' => $search,
            'courseId' => $courseId,
            'filtered' => $search !== '' || filled($courseId),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function card(Quiz $quiz, ?QuizAttempt $attempt, ?int $practiceAttemptId, $user, CarbonImmutable $now): array
    {
        $state = $quiz->officialState($now);
        $cost = $quiz->pointCostFor($user);
        $locked = ! $user->canAccessCourse($quiz->course_id);
        $completed = $attempt !== null && $attempt->isSubmitted();
        $inProgress = $attempt !== null && $attempt->isInProgress();
        $resultsReleased = $quiz->resultsReleasedAt($now);

        $practice = $quiz->practiceAvailableAt($now) && $quiz->active_questions_count > 0;

        // Bucketing: completed exams first, then live/resume, then upcoming, else past.
        $group = match (true) {
            $completed => 'completed',
            $inProgress && $quiz->isOpenAt($now) => 'open',
            $state === Quiz::STATE_OPEN => 'open',
            $state === Quiz::STATE_UPCOMING => 'upcoming',
            default => 'previous',   // closed or archived
        };

        // The quiz can actually be started now (open window, questions authored) —
        // presentation only; QuizAttemptService re-checks everything authoritatively.
        $startable = $state === Quiz::STATE_OPEN
            && $quiz->isOpenAt($now)
            && $quiz->active_questions_count > 0;

        return [
            'group' => $group,
            'quiz' => $quiz,
            'state' => $state,
            'completed' => $completed,
            'resume' => $inProgress && $quiz->isOpenAt($now),
            'startable' => $startable && ! $inProgress && ! $locked,
            // Self sign-up not yet enrolled in this exam's course: show "apply" instead of "start".
            'locked' => $locked && ! $completed,
            'has_questions' => $quiz->active_questions_count > 0,
            'attempt_id' => $attempt?->id,
            'cost' => $cost,
            'enough_points' => $user->points_balance >= $cost,
            'practice_available' => $practice,
            'practice_attempt_id' => $practice ? $practiceAttemptId : null,
            // A student sees their own score only once results are released.
            'score' => ($completed && $resultsReleased) ? $attempt->final_score : null,
            'results_pending' => $completed && ! $resultsReleased,
        ];
    }
}
