<?php

namespace App\Services\Progress;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseCompletion;
use App\Models\Lesson;
use App\Models\LessonView;
use App\Models\User;
use App\Services\Certificates\CertificateService;
use Illuminate\Support\Collection;

/**
 * The single place that tracks which lessons a student has opened — the basis for
 * "continue watching", per-course progress bars, the "what to study next" suggestion and
 * course-completion badges. A pure display/engagement concern: it never touches points,
 * scoring or the reward ledger.
 */
class LessonProgressService
{
    public function __construct(private readonly CertificateService $certificates) {}

    /** Record (or refresh) that $user opened $lesson ("continue" / "what next" — not progress by itself). */
    public function recordView(User $user, Lesson $lesson): void
    {
        LessonView::query()->updateOrCreate(
            ['user_id' => $user->getKey(), 'lesson_id' => $lesson->getKey()],
            ['viewed_at' => now()],
        );
    }

    /**
     * Mark a lesson done listening (or undo it). Progress and course completion count only done lessons
     * (owner 2026-12-08). Idempotent. Finishing the last class of a free course also issues its certificate, which is
     * returned (null otherwise).
     */
    public function setCompleted(User $user, Lesson $lesson, bool $done): ?Certificate
    {
        $view = LessonView::query()->firstOrNew(['user_id' => $user->getKey(), 'lesson_id' => $lesson->getKey()]);
        $view->viewed_at ??= now();
        $view->completed_at = $done ? ($view->completed_at ?? now()) : null;
        $view->save();

        if (! $done) {
            return null;
        }
        $this->maybeMarkCourseComplete($user, $lesson->course);

        return $this->certificates->issueForCompletion($user, $lesson->course);   // the service checks the class count
    }

    public function isCompleted(User $user, Lesson $lesson): bool
    {
        return LessonView::query()->where('user_id', $user->getKey())->where('lesson_id', $lesson->getKey())->whereNotNull('completed_at')->exists();
    }

    /** @return Collection<int, int> ids of $user's done lessons among $lessonIds (all when null) */
    public function completedLessonIds(User $user, ?iterable $lessonIds = null): Collection
    {
        return LessonView::query()->where('user_id', $user->getKey())->whereNotNull('completed_at')
            ->when($lessonIds !== null, fn ($q) => $q->whereIn('lesson_id', collect($lessonIds)))
            ->pluck('lesson_id');
    }

    /** @return array{viewed: int, completed: int, total: int, percent: int} viewed = done (kept for older views) */
    public function courseProgress(User $user, Course $course): array
    {
        $lessonIds = $this->publishedLessonIds($course);
        $total = $lessonIds->count();
        $done = $total === 0 ? 0 : $this->completedLessonIds($user, $lessonIds)->count();

        return ['viewed' => $done, 'completed' => $done, 'total' => $total, 'percent' => $total ? (int) round($done / $total * 100) : 0];
    }

    public function hasCompletedCourse(User $user, Course $course): bool
    {
        return CourseCompletion::query()
            ->where('user_id', $user->getKey())
            ->where('course_id', $course->getKey())
            ->exists();
    }

    /** The lesson $user most recently opened (published lesson, published course), if any. */
    public function recentlyViewedLesson(User $user): ?Lesson
    {
        $view = LessonView::query()
            ->where('user_id', $user->getKey())
            ->whereHas('lesson', fn ($q) => $q->where('is_published', true)
                ->whereHas('course', fn ($c) => $c->where('is_published', true)))
            ->with('lesson')
            ->orderByDesc('viewed_at')
            ->first();

        return $view?->lesson;
    }

    /**
     * The next lesson $user has not yet opened, in course/sort order. Scoped to $course
     * when given, else the first unviewed lesson across every published course.
     */
    public function nextUnviewedLesson(User $user, ?Course $course = null): ?Lesson
    {
        return Lesson::query()
            ->where('is_published', true)
            ->whereHas('course', fn ($q) => $q->where('is_published', true))
            ->whereDoesntHave('views', fn ($q) => $q->where('user_id', $user->getKey()))
            ->when($course, fn ($q) => $q->where('course_id', $course->getKey()))
            // never suggest a lesson of a course a self sign-up is not enrolled in
            ->when($user->accessibleCourseIds() !== null, fn ($q) => $q->whereIn('course_id', $user->accessibleCourseIds()))
            ->orderBy(Course::query()->select('is_free')->whereColumn('courses.id', 'lessons.course_id'))
            ->orderBy(Course::query()->select('sort_order')->whereColumn('courses.id', 'lessons.course_id'))
            ->orderBy('course_id')
            ->orderBy('sort_order')
            ->first();
    }

    private function maybeMarkCourseComplete(User $user, Course $course): bool
    {
        $lessonIds = $this->publishedLessonIds($course);
        if ($lessonIds->isEmpty()) {
            return false;
        }

        $done = $this->completedLessonIds($user, $lessonIds)->count();

        if ($done < $lessonIds->count()) {
            return false;
        }
        CourseCompletion::query()->firstOrCreate(
            ['user_id' => $user->getKey(), 'course_id' => $course->getKey()],
            ['completed_at' => now()],
        );

        return true;
    }

    /** @return Collection<int, int> */
    private function publishedLessonIds(Course $course): Collection
    {
        return Lesson::query()->where('course_id', $course->getKey())->where('is_published', true)->pluck('id');
    }
}
