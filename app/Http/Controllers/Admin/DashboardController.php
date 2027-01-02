<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\FeedbackForm;
use App\Models\Lesson;
use App\Models\PointTransaction;
use App\Models\Quiz;
use App\Models\User;
use App\Services\Attendance\PresenceOverview;
use App\Services\Messaging\MessageService;
use App\Services\Profile\ProfileChangeService;
use App\Support\Features;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly MessageService $messages) {}

    public function index(): View
    {
        $user = auth()->user();
        $now = CarbonImmutable::now();

        $live = Quiz::query()->where('status', '!=', Quiz::STATUS_DRAFT)->get();
        $pendingReleaseCount = $user->hasPermission('results.release')
            ? $live->filter(fn (Quiz $quiz) => $quiz->isPendingRelease($now))->count()
            : 0;
        $unreadMessages = $user->hasPermission('messages.view') ? $this->messages->unreadCountFor($user) : 0;

        $activeStudents = User::query()->students()->where('status', User::STATUS_ACTIVE)->count();

        $quranWeek = app(\App\Services\Quran\QuranUsageService::class)->report($now->startOfDay()->subDays(6), $now->startOfDay());

        // হাজিরা (owner 2027-01-02): only courses that already have a class to count.
        $presence = null;
        if (Features::on('presence') && $user->hasPermission('presence.manage')) {
            $overview = app(PresenceOverview::class);
            $courses = $overview->courses()->filter(fn ($c) => $c['latest'] !== null)->values();
            $presence = ['courses' => $courses, 'behind' => $overview->behind($courses)];
        }

        return view('admin.dashboard', [
            'presence' => $presence,
            'quranWeek' => $quranWeek,
            'activeStudents' => $activeStudents,
            // Feedback forms taking answers right now, closing soonest first, with their response counts.
            'openFeedback' => $user->hasPermission('feedback.manage')
                ? FeedbackForm::query()->openAt($now)
                    ->orderByRaw('closes_at IS NULL')->orderBy('closes_at')->latest('published_at')->limit(4)->get()
                    ->each(function (FeedbackForm $f) {
                        // Rate against the students the form is addressed to (public-link answers aside).
                        $f->setAttribute('eligible_count', $f->audienceQuery()->count());
                        $f->setAttribute('answered_count', $f->audienceQuery()
                            ->whereIn('id', $f->responses()->whereNotNull('user_id')->select('user_id'))->count());
                    })
                : collect(),
            'suspendedStudents' => User::query()->students()->where('status', User::STATUS_SUSPENDED)->count(),
            'courseCount' => Course::query()->count(),
            'lessonCount' => Lesson::query()->count(),
            // Points currently held by students — a real figure straight from the cache.
            'pointsHeld' => (int) User::query()->students()->sum('points_balance'),
            'recentPoints' => PointTransaction::query()
                ->with(['user', 'performedBy'])
                ->latest('id')
                ->limit(8)
                ->get(),
            'unreadMessages' => $unreadMessages,
            'pendingReleaseCount' => $pendingReleaseCount,
            'tasks' => $this->tasks($user, $now, $live, $pendingReleaseCount, $unreadMessages, $presence['courses'] ?? collect()),
        ]);
    }

    /**
     * What needs the ustaz's attention right now, most urgent first — each only for staff allowed to act
     * on it. The first becomes the dashboard's focus card, the rest small tiles. Titles/schedules only.
     *
     * @return list<array{icon: string, title: string, body: string, href: string, cta: string}>
     */
    private function tasks($user, CarbonImmutable $now, $live, int $pendingRelease, int $unread, \Illuminate\Support\Collection $presence): array
    {
        $tasks = [];
        foreach ($presence->where('needs_roll', true) as $c) {
            $tasks[] = [
                'icon' => 'checklist', 'title' => __('presence.task_title'), 'body' => $c['latest']->title.' · '.$c['course']->title,
                'href' => route('admin.courses.presence.lesson', [$c['course'], $c['latest']]), 'cta' => __('presence.take_roll'),
            ];
        }
        $canQuizzes = $user->hasPermission('quizzes.view');

        if ($canQuizzes) {
            foreach ($live->filter(fn (Quiz $q) => $q->officialState($now) === Quiz::STATE_OPEN)->sortBy('ends_at')->take(2) as $quiz) {
                $tasks[] = [
                    'icon' => 'exam', 'title' => __('dashboard.task_exam_open_title'),
                    'body' => $quiz->ends_at ? __('dashboard.task_exam_open_body', ['title' => $quiz->title, 'when' => dt_label($quiz->ends_at)]) : $quiz->title,
                    'href' => route('admin.quizzes.edit', $quiz), 'cta' => __('dashboard.task_view'),
                ];
            }
        }
        if ($pendingRelease > 0) {
            $tasks[] = [
                'icon' => 'results', 'title' => __('dashboard.attention_release_heading'),
                'body' => __('dashboard.attention_release_body', ['count' => bn($pendingRelease)]),
                'href' => route('admin.results.index'), 'cta' => __('dashboard.task_view'),
            ];
        }
        if ($unread > 0) {
            $tasks[] = [
                'icon' => 'message', 'title' => __('dashboard.attention_messages_heading'),
                'body' => __('dashboard.attention_messages_body', ['count' => bn($unread)]),
                'href' => route('admin.messages.index'), 'cta' => __('dashboard.task_reply'),
            ];
        }
        if ($user->hasPermission('courses.manage')) {
            $enrollments = CourseEnrollmentRequest::query()->pending()->count();
            if ($enrollments > 0) {
                $tasks[] = [
                    'icon' => 'user-plus', 'title' => __('nav.enrollment_requests'),
                    'body' => __('dashboard.task_enrollments_body', ['count' => bn($enrollments)]),
                    'href' => route('admin.enrollment-requests.index'), 'cta' => __('dashboard.task_view'),
                ];
            }
        }
        if ($user->hasPermission('students.update')) {
            $requests = app(ProfileChangeService::class)->pendingCount();
            if ($requests > 0) {
                $tasks[] = [
                    'icon' => 'edit', 'title' => __('nav.profile_requests'),
                    'body' => __('dashboard.task_requests_body', ['count' => bn($requests)]),
                    'href' => route('admin.profile-requests.index'), 'cta' => __('dashboard.task_view'),
                ];
            }
        }
        if ($canQuizzes) {
            $soon = $live->filter(fn (Quiz $q) => $q->officialState($now) === Quiz::STATE_UPCOMING
                    && $q->starts_at && $q->starts_at->lte($now->addDays(7)))
                ->sortBy('starts_at')->first();
            if ($soon) {
                $tasks[] = [
                    'icon' => 'calendar', 'title' => __('dashboard.task_exam_soon_title'),
                    'body' => __('dashboard.task_exam_soon_body', ['title' => $soon->title, 'when' => dt_label($soon->starts_at)]),
                    'href' => route('admin.quizzes.edit', $soon), 'cta' => __('dashboard.task_view'),
                ];
            }
            $drafts = Quiz::query()->where('status', Quiz::STATUS_DRAFT)->count();
            if ($drafts > 0) {
                $tasks[] = [
                    'icon' => 'document', 'title' => __('dashboard.task_drafts_title'),
                    'body' => __('dashboard.task_drafts_body', ['count' => bn($drafts)]),
                    'href' => route('admin.quizzes.index', ['status' => Quiz::STATUS_DRAFT]), 'cta' => __('dashboard.task_view'),
                ];
            }
        }

        return $tasks;
    }
}
