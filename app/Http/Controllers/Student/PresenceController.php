<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\User;
use App\Services\Attendance\MediaProgressService;
use App\Services\Attendance\PresenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * হাজিরা for students (owner 2027-01-01): the players' reports of what was played, "হাজিরা দিন" for a class with nothing
 * to measure, and each course's record (theirs, and everyone's when the course shows it).
 */
class PresenceController extends Controller
{
    public function __construct(
        private readonly PresenceService $presence,
        private readonly MediaProgressService $media,
        private readonly \App\Services\Progress\LessonProgressService $progress,
    ) {}

    /** The player's report every few seconds (a JSON body, or a form body when the page is closing). */
    public function listen(Request $request, Lesson $lesson): JsonResponse
    {
        $this->authorizeLesson($request, $lesson);
        if (is_string($request->input('segments'))) {
            $request->merge(['segments' => json_decode($request->input('segments'), true) ?: []]);
        }
        $data = $request->validate([
            'kind' => ['required', Rule::in(['audio', 'video'])],
            'segments' => ['present', 'array', 'max:200'],
            'duration' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);
        abort_unless($lesson->measurableKind() === $data['kind'], 422);

        $row = $this->media->record($request->user(), $lesson, $data['kind'], $data['segments'], isset($data['duration']) ? (float) $data['duration'] : null);
        $state = $this->presence->forLesson($lesson, $request->user());

        return response()->json([
            'heard' => $row?->percent() ?? 0,
            'status' => $state['status'] ?? null,
            'percent' => $state['percent'] ?? null,
            // The server ticked the class done (90 % played): the page's progress box follows.
            'done' => \App\Support\Features::on('lesson_progress') && $this->progress->isCompleted($request->user(), $lesson),
        ])->header('Cache-Control', 'no-store');
    }

    /** "হাজিরা দিন" while the ustaz's call is open in a live class. */
    public function liveAnswer(Request $request, \App\Models\LiveClass $liveClass): JsonResponse
    {
        abort_unless($this->presence->answerLiveCall($liveClass, $request->user()), 409);

        return response()->json(['answered' => true]);
    }

    /** "হাজিরা দিন" on a class the site cannot measure (Drive, Meet, a link). */
    public function selfMark(Request $request, Lesson $lesson): RedirectResponse
    {
        $this->authorizeLesson($request, $lesson);
        $ok = $this->presence->selfMark($lesson, $request->user());

        return back()->with($ok ? 'success' : 'error', __($ok ? 'presence.self_done' : 'presence.self_closed'));
    }

    /** The courses where হাজিরা is on, with their own count. */
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $courses = $user->enrolledCourses()->withPivot('attendance')->where('presence_on', true)->where('is_published', true)->orderBy('sort_order')->get();
        if ($courses->count() === 1) {
            return redirect()->route('student.presence.show', $courses->first()->slug);
        }

        return view('student.presence.index', [
            'courses' => $courses->map(fn (Course $c) => ['course' => $c, 'row' => $this->rowFor($c, $user)]),
        ]);
    }

    public function show(Request $request, Course $course): View
    {
        $user = $request->user();
        abort_unless($course->presence_on && $course->is_published, 404);
        $me = $course->students()->whereKey($user->getKey())->first();
        abort_if($me === null, 404);
        $sheet = $this->presence->sheet($course, collect([$me]));
        $board = null;
        if ($course->presence_public) {
            $students = $course->students()->orderByRoll()->get(['users.id', 'name', 'name_en', 'roll', 'gender', 'status'])
                ->where('status', 'active')->values();
            $all = $this->presence->sheet($course, $students, $sheet['lessons']);
            $board = $students->map(fn (User $s) => [
                'id' => $s->id, 'name' => $s->display_name, 'roll' => $s->roll,
                'present' => $all['rows'][$s->id]['present'], 'counted' => $all['rows'][$s->id]['present'] + $all['rows'][$s->id]['absent'],
                'percent' => $all['rows'][$s->id]['percent'],
            ])->sort(fn ($a, $b) => [$b['present'], (int) $a['roll']] <=> [$a['present'], (int) $b['roll']])->values();
        }

        return view('student.presence.show', [
            'course' => $course,
            'row' => $sheet['rows'][$user->id],
            'lessons' => $sheet['lessons']->reverse()->values(),
            'need' => (int) $course->presence_percent,
            'deadlines' => $sheet['lessons']->mapWithKeys(fn (Lesson $l) => [$l->id => $this->presence->deadline($course, $l)]),
            'board' => $board,
            'meId' => $user->id,
            'notes' => \App\Models\LessonPresence::query()->where('user_id', $user->id)->whereIn('lesson_id', $sheet['lessons']->pluck('id')->all())
                ->whereNotNull('note')->pluck('note', 'lesson_id'),
            'completion' => \App\Support\Features::on('lesson_progress') ? $this->progress->courseProgress($user, $course) : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function rowFor(Course $course, User $user): array
    {
        $me = $course->students()->whereKey($user->getKey())->first();

        return $this->presence->sheet($course, collect([$me]))['rows'][$user->id];
    }

    private function authorizeLesson(Request $request, Lesson $lesson): void
    {
        abort_unless($lesson->is_published && $lesson->course->is_published && $request->user()->canAccessCourse($lesson->course_id), 404);
    }
}
