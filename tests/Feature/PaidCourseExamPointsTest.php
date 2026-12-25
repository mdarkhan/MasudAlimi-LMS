<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\PointTransaction;
use App\Models\Quiz;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\User;
use App\Services\Courses\CourseEnrollmentService;
use App\Services\Points\InsufficientPointsException;
use App\Services\Points\PointService;
use App\Services\Quiz\AttemptNotAllowedException;
use App\Services\Quiz\QuizAttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A paid course's fee covers all of its exams: enrolled students pay no points (owner 2026-12-25). */
class PaidCourseExamPointsTest extends TestCase
{
    use RefreshDatabase;

    private function course(bool $free, string $registration = 'none'): Course
    {
        $course = Course::factory()->create(['is_published' => true]);
        $course->forceFill(['is_free' => $free, 'registration' => $registration, 'fee' => $free ? null : 700])->save();

        return $course;
    }

    private function exam(?Course $course): Quiz
    {
        $quiz = Quiz::factory()->create(['course_id' => $course?->id, 'point_cost' => 2, 'status' => Quiz::STATUS_PUBLISHED,
            'starts_at' => now()->subHour(), 'ends_at' => now()->addDay()]);
        $question = QuizQuestion::factory()->create(['quiz_id' => $quiz->id]);
        QuizOption::factory()->create(['question_id' => $question->id, 'is_correct' => true]);

        return $quiz;
    }

    private function enrol(Course $course, User $student): void
    {
        app(CourseEnrollmentService::class)->enroll($course, [$student->id], $this->makeAdmin());
    }

    public function test_an_enrolled_student_sits_every_exam_of_a_paid_course_with_no_points(): void
    {
        $course = $this->course(false, 'open');
        $student = $this->makeStudent();
        $this->enrol($course, $student);

        foreach ([$this->exam($course), $this->exam($course)] as $quiz) {   // the second one is added later: nothing to top up
            $this->actingAs($student)->get(route('student.exams.index'))->assertOk()
                ->assertSee(__('exams.start'))->assertDontSee(__('exams.points', ['count' => bn(2)]))->assertDontSee(__('exams.insufficient_points'));
            $this->post(route('student.exams.start', $quiz))->assertRedirect();
            $attempt = $quiz->attempts()->where('user_id', $student->id)->sole();
            $this->assertNull($attempt->point_transaction_id);
            app(QuizAttemptService::class)->submit($attempt);
        }
        $this->assertSame(0, PointTransaction::query()->where('user_id', $student->id)->count());
    }

    public function test_points_already_held_are_left_alone(): void
    {
        $course = $this->course(false, 'open');
        $student = $this->makeStudent();
        app(PointService::class)->credit($student, 5);
        $this->enrol($course, $student);

        app(QuizAttemptService::class)->startOfficial($this->exam($course), $student);

        $this->assertSame(5, $student->fresh()->points_balance);
        $this->assertSame([], app(PointService::class)->findBalanceDrift());
    }

    public function test_someone_not_enrolled_still_cannot_sit_a_registration_course_exam(): void
    {
        $this->expectException(AttemptNotAllowedException::class);
        app(QuizAttemptService::class)->startOfficial($this->exam($this->course(false, 'open')), $this->makeStudent());
    }

    public function test_free_courses_and_exams_without_a_course_cost_points_as_before(): void
    {
        $free = $this->course(true);
        $student = $this->makeStudent();
        $this->enrol($free, $student);
        app(PointService::class)->credit($student, 4);

        app(QuizAttemptService::class)->startOfficial($this->exam($free), $student);
        app(QuizAttemptService::class)->startOfficial($this->exam(null), $student);
        $this->assertSame(0, $student->fresh()->points_balance);

        $this->expectException(InsufficientPointsException::class);
        app(QuizAttemptService::class)->startOfficial($this->exam($free), $student);
    }

    public function test_an_open_student_not_on_a_paid_course_without_registration_pays(): void
    {
        $student = $this->makeStudent();
        app(PointService::class)->credit($student, 2);
        app(QuizAttemptService::class)->startOfficial($this->exam($this->course(false)), $student);
        $this->assertSame(0, $student->fresh()->points_balance);
    }

    public function test_staff_see_it_on_the_exam_list_and_form(): void
    {
        $quiz = $this->exam($this->course(false, 'open'));
        $this->actingAs($this->makeAdmin());
        $this->get(route('admin.quizzes.index'))->assertOk()->assertSee(__('quizzes.paid_course_badge'));
        $this->get(route('admin.quizzes.edit', $quiz))->assertOk()->assertSee(__('quizzes.paid_course_no_points'));
        $this->get(route('admin.quizzes.create'))->assertOk();
    }
}
