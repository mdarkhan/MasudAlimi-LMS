<?php

namespace App\Services\Courses;

use App\Models\Course;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of course_user. Enrolment says who takes a course so things can be sent to
 * that course's students; it never gates lessons or exams.
 */
class CourseEnrollmentService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Enrol the given students (non-students and unknown ids are ignored). Returns how many were added.
     *
     * @param  list<int>  $userIds
     */
    public function enroll(Course $course, array $userIds, User $actor): int
    {
        $ids = User::query()->students()->whereIn('id', $userIds)->pluck('id');
        $already = $course->students()->pluck('users.id');
        $new = $ids->diff($already)->values();

        if ($new->isNotEmpty()) {
            $course->students()->attach($new->mapWithKeys(fn ($id) => [$id => ['enrolled_at' => now()]])->all());
            $this->audit->log('course.enrolled', $course, null, ['students' => $new->count()], $actor);
        }

        return $new->count();
    }

    public function unenroll(Course $course, User $student, User $actor): void
    {
        if ($course->students()->detach($student->getKey()) > 0) {
            $this->audit->log('course.unenrolled', $course, ['student_id' => $student->getKey()], null, $actor);
        }
    }

    /**
     * Enrol everyone who has sat an official exam of this course — the quickest way to fill a
     * course that was running before enrolment existed. Returns how many were added.
     */
    public function enrollExamParticipants(Course $course, User $actor): int
    {
        $ids = DB::table('quiz_attempts')
            ->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
            ->where('quizzes.course_id', $course->getKey())
            ->where('quiz_attempts.kind', QuizAttempt::KIND_OFFICIAL)
            ->distinct()
            ->pluck('quiz_attempts.user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $this->enroll($course, $ids, $actor);
    }
}
