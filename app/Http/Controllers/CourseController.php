<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LiveClass;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public course pages (owner 2026-12-19): a course's class list, where the first `free_lessons` classes
 * open for anyone and the rest ask the visitor to register. `Course::freeLessonIds()` is the one rule.
 * A student who may already take the course is sent to the full student lesson page instead.
 */
class CourseController extends Controller
{
    public function show(Request $request, Course $course): View
    {
        abort_unless($course->is_published, 404);

        app(\App\Services\Tracking\Tracking::class)->now('view_item', \App\Services\Tracking\Tracking::course($course));

        $access = $this->access($request, $course);

        return view('public.courses.show', [
            'course' => $course,
            'lessons' => $course->publishedLessons()->load('liveClass'),
            'liveClasses' => LiveClass::comingFor([$course->getKey()], $access === 'student' ? $request->user() : null),
            'freeIds' => $course->freeLessonIds()->flip(),
            'access' => $access,
            'joined' => (bool) $request->user()?->enrolledCourses()->whereKey($course->getKey())->exists(),
        ]);
    }

    /** A guest who wants a free course: sign up (or in) first, then back to the course page to join with one click. */
    public function join(Request $request, Course $course): RedirectResponse
    {
        abort_unless($course->is_published && $course->is_free, 404);

        $back = route('courses.show', $course).'#join';
        if ($request->user() !== null) {
            return redirect()->to($back);
        }
        $request->session()->put('url.intended', $back);

        return redirect()->route($request->query('to') === 'login' ? 'login' : 'register');
    }

    public function lesson(Request $request, Course $course, Lesson $lesson): View|RedirectResponse
    {
        abort_unless($course->is_published && $lesson->is_published && $lesson->course_id === $course->getKey(), 404);

        $access = $this->access($request, $course);

        if ($access === 'student') {
            return redirect()->route('student.courses.show', $lesson->slug);
        }

        $freeIds = $course->freeLessonIds();

        if (! $freeIds->contains($lesson->getKey())) {
            return redirect()->to(route('courses.show', $course).'#join')
                ->with('error', __('public.course_lesson_locked'));
        }

        $lesson->setRelation('course', $course)->load('resources', 'audioFile', 'liveClass');
        $lessons = $course->publishedLessons();
        $position = $lessons->search(fn (Lesson $l) => $l->getKey() === $lesson->getKey());
        $next = $lessons->get($position + 1);

        return view('public.courses.lesson', [
            'course' => $course,
            'lesson' => $lesson,
            'audioUrl' => $lesson->playableAudioUrl(),
            'position' => $position + 1,
            'total' => $lessons->count(),
            'previousLesson' => $position > 0 ? $lessons->get($position - 1) : null,
            'nextLesson' => $next,
            'nextIsFree' => $next !== null && $freeIds->contains($next->getKey()),
            'access' => $access,
        ]);
    }

    /**
     * Who is looking: 'guest', 'student' (may take every class), 'apply' (a student who must
     * join or apply to this course first) or 'staff' (sees the public view, no sign-up call).
     */
    private function access(Request $request, Course $course): string
    {
        $user = $request->user();

        return match (true) {
            $user === null => 'guest',
            ! $user->isStudent() => 'staff',
            $user->canAccessCourse($course->getKey()) => 'student',
            default => 'apply',
        };
    }
}
