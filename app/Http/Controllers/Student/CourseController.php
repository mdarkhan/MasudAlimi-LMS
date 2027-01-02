<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Support\CourseFolds;
use App\Support\PerPage;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\LiveClass;
use App\Services\Courses\CourseEnrollmentService;
use App\Services\Progress\LessonProgressService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CourseController extends Controller
{
    public function __construct(
        private readonly LessonProgressService $progress,
        private readonly CourseEnrollmentService $enrollment,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $allCourses = Course::query()->where('is_published', true)->inOrder()->get();

        // Self sign-ups see lessons of the courses they are enrolled in; every other course
        // appears in the enrolment panel with an "apply" button. Everyone else: all courses.
        $allowed = $user->accessibleCourseIds();
        $courses = $allowed === null ? $allCourses : $allCourses->whereIn('id', $allowed)->values();

        $search = trim((string) $request->query('q', ''));
        $courseFilter = $request->query('course');

        $lessons = Lesson::query()
            ->where('is_published', true)
            ->whereHas('course', fn ($q) => $q->where('is_published', true))
            ->when($allowed !== null, fn ($q) => $q->whereIn('course_id', $allowed))
            ->when($courseFilter, fn ($q) => $q->whereHas('course', fn ($c) => $c->where('slug', $courseFilter)))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('title', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")))
            ->with(['course', 'liveClass'])
            ->orderBy('course_id')
            ->orderBy('sort_order')
            ->orderBy('id');

        // Every course at once = one folder per course; a chosen course, a search or a single course = its classes, in pages.
        $perPage = PerPage::resolve($request);
        $folds = collect();
        if (! $courseFilter && $search === '') {
            $folds = CourseFolds::of($lessons->get(), fn (Lesson $l) => $l->course);
        }
        $lessons = $folds->count() > 1
            ? $folds->flatMap(fn (array $fold) => $fold['items']->take($perPage))
            : $lessons->paginate($perPage)->withQueryString();

        $progressOn = \App\Support\Features::on('lesson_progress');
        $doneIds = $progressOn ? $this->progress->completedLessonIds($user, $folds->count() > 1 ? $folds->flatMap(fn (array $fold) => $fold['items']->pluck('id')) : $lessons->pluck('id'))->flip() : collect();
        $focus = $courseFilter ? $courses->firstWhere('slug', $courseFilter) : null;

        return view('student.courses.index', [
            'liveClasses' => $search === '' ? LiveClass::comingFor(($focus ? $courses->where('id', $focus->id) : $courses)->modelKeys(), $user) : collect(),
            'progressOn' => $progressOn,
            'doneIds' => $doneIds,
            'focusProgress' => $progressOn && $focus ? $this->progress->courseProgress($user, $focus) : null,
            'courses' => $courses,
            'lessons' => $lessons,
            'folds' => $folds->count() > 1 ? $folds : collect(),
            'perPage' => $perPage,
            'search' => $search,
            'courseFilter' => $courseFilter,
            'enrollmentMode' => $allowed !== null,
            'allCourses' => $allCourses,
            // Self sign-ups see every course here; others the free ones (join / leave) and those that use registration.
            'panelCourses' => $panelCourses = $user->course_access === \App\Models\User::ACCESS_ENROLLMENT
                ? $allCourses : $allCourses->filter(fn (Course $c) => $c->is_free || $c->requiresEnrollment())->values(),
            'openIds' => $courses->modelKeys(),
            'enrolled' => $user->enrolledCourses()->get(['courses.id'])->mapWithKeys(fn (Course $c) => [$c->id => $c->pivot->attendance])->all(),
            'panelProgress' => $progressOn
                ? $panelCourses->where('is_free', true)->mapWithKeys(fn (Course $c) => [$c->id => $this->progress->courseProgress($user, $c)]) : collect(),
            'requests' => $allowed !== null ? $this->enrollment->requestsFor($user) : collect(),
            'focusCourse' => (int) $request->query('enroll'),
        ]);
    }

    /** Mark a lesson done listening (or undo). JSON for the page's button / the player's 90 % mark. */
    public function done(Request $request, Lesson $lesson): \Illuminate\Http\JsonResponse|RedirectResponse
    {
        abort_unless($lesson->is_published && $lesson->course->is_published && $request->user()->canAccessCourse($lesson->course_id), 404);
        $done = $request->boolean('done', true);
        $certificate = $this->progress->setCompleted($request->user(), $lesson, $done);
        $progress = $this->progress->courseProgress($request->user(), $lesson->course);

        return $request->wantsJson()
            ? response()->json(['done' => $done, 'completed' => $progress['completed'], 'total' => $progress['total'], 'percent' => $progress['percent'],
                'certificate' => $certificate ? route('student.certificates.show', $certificate->code) : null])
            : back();
    }

    /** Free course: join at once, no approval. */
    public function join(Request $request, Course $course): RedirectResponse
    {
        if ($this->enrollment->join($request->user(), $course)) {
            app(\App\Services\Tracking\Tracking::class)->later('join_group', ['group_id' => $course->slug, 'group_name' => $course->title]);
        }

        return redirect()->route('student.courses.index', ['course' => $course->slug])->with('joined_course', $course->title);
    }

    /** Free course: leave it. Progress, results and certificates stay. */
    public function leave(Request $request, Course $course): RedirectResponse
    {
        $this->enrollment->leave($request->user(), $course);

        return redirect()->route('student.courses.index')->with('success', __('enrollment.left', ['course' => $course->title]));
    }

    /** A self-signed-up student applies to join a course. */
    public function apply(Request $request, Course $course): RedirectResponse
    {
        $data = $request->validate(['message' => ['nullable', 'string', 'max:500']]);
        $this->enrollment->apply($request->user(), $course, $data['message'] ?? null);
        app(\App\Services\Tracking\Tracking::class)->later('generate_lead', ['lead_source' => 'course_application', 'course' => $course->title]);

        return redirect()->route('student.courses.index')->with('success', __('enrollment.applied', ['course' => $course->title]));
    }

    public function show(Request $request, Lesson $lesson): View|RedirectResponse
    {
        abort_unless($lesson->is_published && $lesson->course->is_published, 404);

        if (! $request->user()->canAccessCourse($lesson->course_id)) {
            return redirect()->route('student.courses.index', ['enroll' => $lesson->course_id])
                ->with('error', __('enrollment.lesson_locked'));
        }

        $lesson->load('resources', 'course', 'audioFile', 'liveClass');

        $this->progress->recordView($request->user(), $lesson);

        $audioUrl = $lesson->playableAudioUrl();

        $progressOn = \App\Support\Features::on('lesson_progress');
        $presenceOn = \App\Support\Features::on('presence');

        return view('student.courses.show', [
            'progressOn' => $progressOn,
            'isDone' => $progressOn && $this->progress->isCompleted($request->user(), $lesson),
            'courseProgress' => $progressOn ? $this->progress->courseProgress($request->user(), $lesson->course) : null,
            'lesson' => $lesson,
            'audioUrl' => $audioUrl,
            'presence' => $presenceOn ? app(\App\Services\Attendance\PresenceService::class)->forLesson($lesson, $request->user()) : null,
            'listenUrl' => $presenceOn && $lesson->measurableKind() !== null ? route('student.lessons.listen', $lesson) : null,
            'previousLesson' => $this->adjacentLesson($lesson, 'previous'),
            'nextLesson' => $this->adjacentLesson($lesson, 'next'),
        ]);
    }

    /**
     * The published lesson immediately before/after $lesson within the same course, by
     * (sort_order, id) — the same ordering the course listing and admin builder use, with
     * id as a deterministic tiebreak for lessons sharing a sort_order.
     */
    private function adjacentLesson(Lesson $lesson, string $direction): ?Lesson
    {
        $forward = $direction === 'next';

        return Lesson::query()
            ->where('course_id', $lesson->course_id)
            ->where('is_published', true)
            ->where(function ($q) use ($lesson, $forward) {
                $q->where('sort_order', $forward ? '>' : '<', $lesson->sort_order)
                    ->orWhere(function ($q2) use ($lesson, $forward) {
                        $q2->where('sort_order', $lesson->sort_order)
                            ->where('id', $forward ? '>' : '<', $lesson->id);
                    });
            })
            ->orderBy('sort_order', $forward ? 'asc' : 'desc')
            ->orderBy('id', $forward ? 'asc' : 'desc')
            ->first();
    }
}
