<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\QuizRequest;
use App\Models\Course;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Services\Audit\AuditLogger;
use App\Services\Quiz\QuizDuplicator;
use App\Services\Quiz\QuizPurgeService;
use App\Support\CourseFolds;
use App\Support\PerPage;
use App\Support\Slug;
use App\Support\TableSort;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QuizController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = $request->query('status');
        $courseFilter = $request->query('course');

        $sort = TableSort::from($request, ['default', 'title', 'course', 'status', 'questions', 'marks', 'attempts'], 'default');
        $quizzes = Quiz::query()
            ->with('course', 'lesson')
            ->withCount([
                'questions',
                'attempts as official_attempts_count' => fn ($q) => $q->where('kind', QuizAttempt::KIND_OFFICIAL),
            ])
            ->when($search !== '', fn ($q) => $q->where('title', 'like', "%{$search}%"))
            ->when(in_array($status, [Quiz::STATUS_DRAFT, Quiz::STATUS_SCHEDULED, Quiz::STATUS_PUBLISHED, Quiz::STATUS_ARCHIVED], true),
                fn ($q) => $q->where('status', $status))
            ->when($courseFilter, fn ($q) => $q->whereHas('course', fn ($c) => $c->where('slug', $courseFilter)))
            ->get();
        // Default order is the exam's number, in natural order (সীরাত-০১, ০২ … ১০, ১১), not creation order —
        // exams imported later (০১/০২/০৩) would otherwise sit on top in reverse. A clicked column sorts on top
        // of this stably, so equal values keep exam order too.
        // Courses come in their one order, paid first (the sort is stable).
        $quizzes = TableSort::natural($quizzes, fn (Quiz $q) => $q->title)->sortBy(fn (Quiz $q) => $q->course?->place() ?? '9')->values();
        // Nothing searched, filtered or sorted: what is on, coming or being written on top, the rest in one folder per course
        // (owner 2027-01-02), so a course with many exams does not bury the others.
        $current = $folds = collect();
        if ($search === '' && ! $status && ! $courseFilter && $sort->key === 'default') {
            $now = CarbonImmutable::now();
            [$current, $past] = $quizzes->partition(fn (Quiz $q) => $q->status === Quiz::STATUS_DRAFT
                || in_array($q->officialState($now), [Quiz::STATE_OPEN, Quiz::STATE_UPCOMING], true));
            $folds = CourseFolds::of($past, fn (Quiz $q) => $q->course);
        }
        $quizzes = $sort->paginate($quizzes, [
            'title' => fn ($q) => $q->title,
            'course' => fn ($q) => $q->course?->title,
            'status' => fn ($q) => $q->status,
            'questions' => fn ($q) => $q->questions_count,
            'marks' => fn ($q) => $q->total_marks,
            'attempts' => fn ($q) => $q->official_attempts_count,
        ], $request, PerPage::resolve($request));

        return view('admin.quizzes.index', [
            'quizzes' => $quizzes,
            'current' => $current,
            'folds' => $folds,
            'perPage' => PerPage::resolve($request),
            'sort' => $sort,
            'courses' => Course::query()->inOrder()->get(),
            'search' => $search,
            'status' => $status,
            'courseFilter' => $courseFilter,
        ]);
    }

    public function create(): View
    {
        return view('admin.quizzes.create', ['courses' => $this->coursesWithLessons()]);
    }

    private function coursesWithLessons()
    {
        return Course::query()
            ->with(['lessons' => fn ($q) => $q->orderBy('sort_order')->select('id', 'course_id', 'title')])
            ->inOrder()
            ->get();
    }

    public function store(QuizRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $quiz = Quiz::query()->create([
            'course_id' => $data['course_id'] ?? null,
            'lesson_id' => $data['lesson_id'] ?? null,
            'slug' => $this->slug($data['slug'] ?? null, $data['title']),
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'status' => $data['status'],
            'point_cost' => $data['point_cost'],
            'duration_seconds' => $request->durationSeconds(),
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'result_release_at' => $data['result_release_at'] ?? null,
            'practice_enabled' => $request->boolean('practice_enabled'),
            'practice_timer_enabled' => $request->boolean('practice_timer_enabled'),
            'leaderboard_visible' => $request->boolean('leaderboard_visible'),
            'counts_toward_overall' => $request->boolean('counts_toward_overall'),
            'shuffle_per_student' => $request->boolean('shuffle_per_student'),
            'bonus_enabled' => $request->boolean('bonus_enabled'),
            'bonus_threshold_type' => $data['bonus_threshold_type'] ?? Quiz::BONUS_THRESHOLD_FULL,
            'bonus_threshold_marks' => $data['bonus_threshold_marks'] ?? null,
            'bonus_points' => $data['bonus_points'] ?? 0,
            'max_official_attempts' => $data['max_official_attempts'],
            'created_by' => $request->user()->id,
            'published_at' => $data['status'] === Quiz::STATUS_PUBLISHED ? now() : null,
        ]);

        $this->audit->log('quiz.created', $quiz, after: $quiz->only(['slug', 'title', 'status']));

        return redirect()->route('admin.quizzes.edit', $quiz)
            ->with('success', 'পরীক্ষা তৈরি হয়েছে। এবার প্রশ্ন যোগ করুন।');
    }

    public function edit(Quiz $quiz): View
    {
        $quiz->load(['questions.options', 'course', 'lesson']);

        return view('admin.quizzes.edit', [
            'quiz' => $quiz,
            'courses' => $this->coursesWithLessons(),
            'scoringLocked' => $quiz->scoringLocked(),
        ]);
    }

    public function update(QuizRequest $request, Quiz $quiz): RedirectResponse
    {
        $data = $request->validated();
        $before = $quiz->only(['title', 'status', 'point_cost']);

        $quiz->fill([
            'course_id' => $data['course_id'] ?? null,
            'lesson_id' => $data['lesson_id'] ?? null,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'status' => $data['status'],
            'point_cost' => $data['point_cost'],
            'duration_seconds' => $request->durationSeconds(),
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'result_release_at' => $data['result_release_at'] ?? null,
            'practice_enabled' => $request->boolean('practice_enabled'),
            'practice_timer_enabled' => $request->boolean('practice_timer_enabled'),
            'leaderboard_visible' => $request->boolean('leaderboard_visible'),
            'counts_toward_overall' => $request->boolean('counts_toward_overall'),
            'bonus_enabled' => $request->boolean('bonus_enabled'),
            'bonus_threshold_type' => $data['bonus_threshold_type'] ?? Quiz::BONUS_THRESHOLD_FULL,
            'bonus_threshold_marks' => $data['bonus_threshold_marks'] ?? null,
            'bonus_points' => $data['bonus_points'] ?? 0,
            'max_official_attempts' => $data['max_official_attempts'],
        ]);

        // Frozen once official attempts exist: flipping it would reorder an exam a student
        // is in the middle of. Everything else about the quiz stays editable.
        if (! $quiz->scoringLocked()) {
            $quiz->shuffle_per_student = $request->boolean('shuffle_per_student');
        }

        if (! empty($data['slug'])) {
            $quiz->slug = $data['slug'];
        }
        if ($quiz->status === Quiz::STATUS_PUBLISHED && $quiz->published_at === null) {
            $quiz->published_at = now();
        }

        $moved = $quiz->isDirty('starts_at') || $quiz->isDirty('ends_at');
        $quiz->save();
        if ($moved) {
            app(\App\Services\Notifications\ExamNotificationService::class)->forgetReminders($quiz);
        }

        $this->audit->log('quiz.updated', $quiz, before: $before, after: $quiz->only(['title', 'status', 'point_cost']));

        return back()->with('success', 'পরীক্ষা আপডেট করা হয়েছে।');
    }

    /**
     * Quick status transition from the index (publish / schedule / archive).
     */
    public function updateStatus(Request $request, Quiz $quiz): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([Quiz::STATUS_DRAFT, Quiz::STATUS_SCHEDULED, Quiz::STATUS_PUBLISHED, Quiz::STATUS_ARCHIVED])],
        ]);

        $quiz->status = $data['status'];
        if ($data['status'] === Quiz::STATUS_PUBLISHED && $quiz->published_at === null) {
            $quiz->published_at = now();
        }
        $quiz->save();

        $action = match ($data['status']) {
            Quiz::STATUS_PUBLISHED => 'quiz.published',
            Quiz::STATUS_SCHEDULED => 'quiz.scheduled',
            Quiz::STATUS_ARCHIVED => 'quiz.archived',
            default => 'quiz.updated',
        };
        $this->audit->log($action, $quiz, after: ['status' => $quiz->status]);

        return back()->with('success', 'পরীক্ষার অবস্থা পরিবর্তন করা হয়েছে।');
    }

    /**
     * Release results immediately, overriding a still-pending `result_release_at`.
     * The admin can already achieve this by editing that field to a past time — this
     * is the one-click shortcut, and it's audited the same as any other release.
     */
    public function releaseNow(Quiz $quiz): RedirectResponse
    {
        $quiz->forceFill(['results_released_at' => now()])->save();

        $this->audit->log('quiz.results_released', $quiz, after: ['results_released_at' => $quiz->results_released_at]);

        return back()->with('success', 'ফলাফল প্রকাশ করা হয়েছে।');
    }

    public function duplicate(Quiz $quiz, QuizDuplicator $duplicator): RedirectResponse
    {
        $copy = $duplicator->duplicate($quiz);

        $this->audit->log('quiz.duplicated', $copy, after: ['source_id' => $quiz->id, 'title' => $copy->title]);

        return redirect()->route('admin.quizzes.edit', $copy)->with('success', 'পরীক্ষার একটি কপি তৈরি করা হয়েছে।');
    }

    public function preview(Quiz $quiz): View
    {
        $quiz->load(['questions' => fn ($q) => $q->orderBy('sort_order'), 'questions.options', 'course', 'lesson']);

        return view('admin.quizzes.preview', ['quiz' => $quiz]);
    }

    public function destroy(Quiz $quiz): RedirectResponse
    {
        // A quiz with official attempts is exam history and is never casually deleted.
        if ($quiz->hasOfficialAttempts()) {
            return back()->with('error', 'এই পরীক্ষায় শিক্ষার্থীরা অংশ নিয়েছে, তাই এটি মুছে ফেলা যাবে না।');
        }

        $this->audit->log('quiz.deleted', $quiz, before: $quiz->only(['slug', 'title']));
        $quiz->delete();   // questions/options cascade

        return redirect()->route('admin.quizzes.index')->with('success', 'পরীক্ষা মুছে ফেলা হয়েছে।');
    }

    /**
     * Super admin only (route-gated): remove a quiz together with all its attempts and results — see QuizPurgeService.
     * The exact title must be typed back, so a real exam cannot be wiped by a stray click.
     */
    public function purge(Request $request, Quiz $quiz, QuizPurgeService $purger): RedirectResponse
    {
        $request->validate(['confirm_title' => ['required', 'string']]);
        if (trim((string) $request->input('confirm_title')) !== trim($quiz->title)) {
            return back()->withErrors(['confirm_title' => __('quizzes.purge_mismatch')]);
        }

        $stats = $purger->purge($quiz, $request->user());

        return redirect()->route('admin.quizzes.index')->with('success', __('quizzes.purge_done', [
            'title' => $quiz->title,
            'attempts' => bn($stats['attempts']),
            'points' => bn($stats['refunded']),
        ]));
    }

    private function slug(?string $provided, string $title): string
    {
        if ($provided !== null && trim($provided) !== '') {
            return $provided;
        }

        return Slug::unique($title, fn (string $slug) => Quiz::query()->where('slug', $slug)->exists(), 'quiz');
    }
}
