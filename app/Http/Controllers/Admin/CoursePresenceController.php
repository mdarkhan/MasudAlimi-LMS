<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CoursePresenceRequest;
use App\Http\Requests\Admin\PresenceMarkRequest;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonPresence;
use App\Models\MediaProgress;
use App\Models\User;
use App\Services\Attendance\PresenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * হাজিরা for staff (owner 2027-01-01): a course's rules and the whole sheet, the roll call for one class, and one student's
 * record with how much of each class they played.
 */
class CoursePresenceController extends Controller
{
    public function __construct(private readonly PresenceService $presence) {}

    public function index(Request $request, Course $course): View
    {
        $mode = in_array($request->query('attendance'), ['offline', 'online', 'unset'], true) ? $request->query('attendance') : null;
        $all = $this->students($course);
        $students = $all->filter(fn (User $s) => match ($mode) {
            null => true,
            'unset' => $s->pivot->attendance === null,
            default => $s->pivot->attendance === $mode,
        })->values();
        $sheet = $this->presence->sheet($course, $students);
        $sort = $request->query('sort') === 'low' ? 'low' : 'roll';
        if ($sort === 'low') {
            $students = $students->sortBy(fn (User $s) => $sheet['rows'][$s->id]['percent'] ?? 101)->values();
        }
        $lessons = $sheet['lessons'];
        $today = $lessons->filter(fn (Lesson $l) => $l->presenceDate()->isToday())->last() ?? $lessons->last();

        return view('admin.courses.presence.index', [
            'course' => $course,
            'students' => $students,
            'sheet' => $sheet,
            'lessons' => $lessons,
            'latest' => $today,
            'mode' => $mode,
            'sort' => $sort,
            'counts' => ['all' => $all->count()] + $all->countBy(fn (User $s) => $s->pivot->attendance ?? 'unset')->all(),
            'canSettings' => $request->user()->hasPermission('courses.manage'),
            'totals' => $this->totals($sheet),
            'completion' => $this->completion($course, $students),
        ]);
    }

    public function settings(CoursePresenceRequest $request, Course $course): RedirectResponse
    {
        $this->presence->saveSettings($course, $request->validated(), $request->user());

        return back()->with('success', __('presence.settings_saved'));
    }

    /** Roll call for one class. */
    public function lesson(Request $request, Course $course, Lesson $lesson): View
    {
        abort_unless($lesson->course_id === $course->id, 404);
        $lesson->loadMissing(['audioFile', 'liveClass']);
        $students = $this->students($course);
        $sheet = $this->presence->sheet($course, $students, collect([$lesson]));
        $lessons = $this->presence->countedLessons($course);
        $at = $lessons->search(fn (Lesson $l) => $l->id === $lesson->id);

        return view('admin.courses.presence.lesson', [
            'course' => $course,
            'lesson' => $lesson,
            'students' => $students,
            'cells' => collect($sheet['rows'])->map(fn ($r) => $r['cells'][$lesson->id] ?? null),
            'deadline' => $this->presence->deadline($course, $lesson),
            'counted' => $at !== false,
            'previous' => $at !== false && $at > 0 ? $lessons[$at - 1] : null,
            'next' => $at !== false ? $lessons->get($at + 1) : null,
        ]);
    }

    public function mark(PresenceMarkRequest $request, Course $course, Lesson $lesson, User $student): JsonResponse|RedirectResponse
    {
        abort_unless($lesson->course_id === $course->id && $course->students()->whereKey($student->getKey())->exists(), 404);
        $this->presence->mark($lesson, $student, $request->validated('status'), $request->validated('mode'), $request->user(), $request->validated('note'));
        if (! $request->wantsJson()) {
            return back()->with('success', __('presence.saved'));
        }
        $student = $course->students()->whereKey($student->getKey())->first();
        $cell = $this->presence->sheet($course, collect([$student]), collect([$lesson]))['rows'][$student->id]['cells'][$lesson->id];

        return response()->json(['cell' => $cell]);
    }

    /** The ustaz's হাজিরা ডাক from the live studio. */
    public function liveCall(Request $request, \App\Models\LiveClass $liveClass): JsonResponse
    {
        abort_unless($this->presence->openLiveCall($liveClass, $request->user()), 409);

        return response()->json(['until' => $liveClass->presence_call_until->getTimestampMs()]);
    }

    /** Everyone not marked yet, at once. */
    public function rest(Request $request, Course $course, Lesson $lesson): RedirectResponse
    {
        abort_unless($lesson->course_id === $course->id, 404);
        $data = $request->validate([
            'status' => ['required', Rule::in(LessonPresence::STATUSES)],
            'attendance' => ['nullable', Rule::in(Course::ATTENDANCES)],
        ]);
        $n = $this->presence->markRest($lesson, $data['status'], $data['attendance'] ?? null, $request->user());

        return back()->with('success', __('presence.rest_done', ['n' => bn($n)]));
    }

    /** One student's record: every class, and how much of it they played. */
    public function student(Course $course, User $student): View
    {
        $student = $course->students()->whereKey($student->getKey())->firstOrFail();
        $sheet = $this->presence->sheet($course, collect([$student]));
        $media = MediaProgress::query()->where('user_id', $student->id)->whereIn('lesson_id', $course->lessons()->pluck('id'))->get()->groupBy('lesson_id');
        $marks = LessonPresence::query()->where('user_id', $student->id)->whereIn('lesson_id', $sheet['lessons']->pluck('id')->all())->with('marker:id,name')->get()->keyBy('lesson_id');
        // Classes the student played that do not count (older than the rules, or before they joined) are still shown.
        $others = $course->lessons()->where('is_published', true)->whereIn('id', $media->keys())->whereNotIn('id', $sheet['lessons']->pluck('id')->all())->get();

        return view('admin.courses.presence.student', [
            'course' => $course,
            'student' => $student,
            'row' => $sheet['rows'][$student->id],
            'completion' => $this->completion($course, collect([$student]))[$student->id] ?? null,
            'lessons' => $sheet['lessons']->reverse()->values(),
            'media' => $media,
            'marks' => $marks,
            'others' => $others,
        ]);
    }

    public function export(Course $course): StreamedResponse
    {
        $students = $this->students($course);
        $sheet = $this->presence->sheet($course, $students);
        $lessons = $sheet['lessons'];

        $completion = $this->completion($course, $students);

        return response()->streamDownload(function () use ($students, $sheet, $lessons, $completion) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['roll', 'name', 'attendance', 'present', 'present_offline', 'present_online', 'absent', 'excused', 'pending', 'percent', 'completion',
                ...$lessons->map(fn (Lesson $l) => $l->presenceDate()->format('Y-m-d').' '.$l->title)->all()]);
            foreach ($students as $s) {
                $r = $sheet['rows'][$s->id];
                fputcsv($out, array_map('csv_safe', [$s->roll, $s->display_name, $s->pivot->attendance, $r['present'], $r['offline'], $r['online'],
                    $r['absent'], $r['excused'], $r['pending'], $r['percent'], $completion[$s->id] ?? 0,
                    ...$lessons->map(fn (Lesson $l) => ($c = $r['cells'][$l->id]) === null ? '' : $c['status'].($c['mode'] ? ' ('.$c['mode'].')' : '').($c['heard'] !== null ? ' '.$c['heard'].'%' : ''))->all()]));
            }
            fclose($out);
        }, 'attendance-'.$course->getKey().'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Course completion per student: the share of the course's published classes they finished (played 90 %, were
     * present, or ticked done), whenever that was. Kept apart from হাজিরা, which is about being there in time.
     *
     * @param  Collection<int, User>  $students
     * @return array<int, int> percent by student id
     */
    private function completion(Course $course, Collection $students): array
    {
        $lessonIds = $course->lessons()->where('is_published', true)->pluck('id');
        if ($lessonIds->isEmpty() || $students->isEmpty()) {
            return [];
        }
        $done = \App\Models\LessonView::query()->whereIn('lesson_id', $lessonIds)->whereIn('user_id', $students->pluck('id')->all())
            ->whereNotNull('completed_at')->selectRaw('user_id, count(*) as n')->groupBy('user_id')->pluck('n', 'user_id');

        return $students->mapWithKeys(fn (User $s) => [$s->id => (int) round(((int) ($done[$s->id] ?? 0)) * 100 / $lessonIds->count())])->all();
    }

    /** @return Collection<int, User> */
    private function students(Course $course): Collection
    {
        return $course->students()->orderByRoll()->get(['users.id', 'name', 'name_en', 'roll', 'gender', 'status']);
    }

    /** @param  array{rows: array<int, array<string, mixed>>}  $sheet @return array<string, int|null> */
    private function totals(array $sheet): array
    {
        $rows = collect($sheet['rows']);
        $present = $rows->sum('present');
        $decided = $present + $rows->sum('absent');

        return [
            'present' => $present,
            'offline' => $rows->sum('offline'),
            'online' => $rows->sum('online'),
            'absent' => $rows->sum('absent'),
            'pending' => $rows->sum('pending'),
            'percent' => $decided > 0 ? (int) round($present * 100 / $decided) : null,
        ];
    }
}
