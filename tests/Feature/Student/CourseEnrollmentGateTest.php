<?php

namespace Tests\Feature\Student;

use App\Mail\AccountMail;
use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\Lesson;
use App\Models\PointTransaction;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Notifications\ExamNotificationService;
use App\Services\Points\PointService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Tests\Support\QuizBuilder;
use Tests\TestCase;

/**
 * Self sign-ups (course_access = enrollment) open a course's lessons and official exams only after
 * staff approve an enrolment request. Every other student keeps every course open, as before.
 */
class CourseEnrollmentGateTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private Lesson $lesson;

    private Quiz $quiz;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->course = Course::factory()->create(['title' => 'সীরাত কোর্স']);
        $this->lesson = Lesson::factory()->create(['course_id' => $this->course->id, 'title' => 'প্রথম ক্লাস']);
        $this->quiz = Quiz::factory()->create(['course_id' => $this->course->id]);
        QuizBuilder::for($this->quiz)->question(['ক', 'খ'], correctPositions: [1]);
    }

    private function selfSignup(): User
    {
        $s = $this->makeStudent();
        $s->forceFill(['course_access' => User::ACCESS_ENROLLMENT, 'signup_method' => User::SIGNUP_EMAIL])->save();
        app(PointService::class)->credit($s, 5, PointTransaction::TYPE_ADJUSTMENT, 'seed');

        return $s->fresh();
    }

    public function test_an_existing_student_keeps_every_course_open(): void
    {
        $s = $this->makeStudent();
        app(PointService::class)->credit($s, 5, PointTransaction::TYPE_ADJUSTMENT, 'seed');

        $this->actingAs($s)->get(route('student.lessons.index'))->assertOk()->assertSee('প্রথম ক্লাস');
        $this->actingAs($s)->get(route('student.courses.index'))->assertOk()->assertSee(__('enrollment.open_course'))->assertDontSee(__('enrollment.apply'))->assertDontSee('প্রথম ক্লাস');
        $this->actingAs($s)->get(route('student.courses.show', $this->lesson->slug))->assertOk();
        $this->actingAs($s->fresh())->post(route('student.exams.start', $this->quiz))->assertRedirect();
        $this->assertSame(1, QuizAttempt::query()->where('user_id', $s->id)->count());
    }

    public function test_a_self_signup_is_locked_out_of_lessons_and_official_exams(): void
    {
        $s = $this->selfSignup();

        $this->actingAs($s)->get(route('student.courses.index'))->assertOk()
            ->assertSee(__('enrollment.heading'))->assertSee('সীরাত কোর্স')->assertDontSee('প্রথম ক্লাস');
        $this->actingAs($s)->get(route('student.lessons.index'))->assertOk()->assertDontSee('প্রথম ক্লাস');
        $this->actingAs($s)->get(route('student.courses.show', $this->lesson->slug))
            ->assertRedirect(route('student.courses.index', ['enroll' => $this->course->id]));

        $this->actingAs($s)->post(route('student.exams.start', $this->quiz))->assertSessionHas('error', __('enrollment.exam_locked'));
        $this->assertSame(0, QuizAttempt::query()->where('user_id', $s->id)->count());
        $this->assertSame(5, $s->fresh()->points_balance);   // nothing debited

        $this->actingAs($s)->get(route('student.exams.index'))->assertOk()->assertSee(__('enrollment.apply_to_sit'));
        $this->actingAs($s)->get(route('student.dashboard'))->assertOk();
    }

    public function test_apply_approve_opens_the_course_and_tells_everyone(): void
    {
        $admin = $this->makeAdmin();
        $s = $this->selfSignup();

        $this->actingAs($s)->post(route('student.courses.apply', $this->course), ['message' => 'ভর্তি হতে চাই'])
            ->assertRedirect(route('student.courses.index'))->assertSessionHas('success');
        $request = CourseEnrollmentRequest::query()->firstOrFail();
        $this->assertTrue($request->isPending());
        $this->assertDatabaseHas('app_notifications', ['user_id' => $admin->id, 'type' => 'enrollment_request']);
        Mail::assertSent(AccountMail::class, fn ($m) => $m->hasTo('hello@masudalimi.com'));

        // A second application while pending is refused.
        $this->actingAs($s)->post(route('student.courses.apply', $this->course))->assertSessionHasErrors('course');

        $this->actingAs($admin)->get(route('admin.enrollment-requests.index'))->assertOk()->assertSee('ভর্তি হতে চাই');
        $this->actingAs($admin)->post(route('admin.enrollment-requests.approve', $request))->assertSessionHas('success');

        $this->assertTrue($s->fresh()->canAccessCourse($this->course->id));
        $this->assertDatabaseHas('course_user', ['user_id' => $s->id, 'course_id' => $this->course->id]);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $s->id, 'type' => 'enrollment_decision']);
        Mail::assertSent(AccountMail::class, fn ($m) => $m->hasTo($s->email) && str_contains($m->headline, 'অনুমোদিত'));

        $this->actingAs($s->fresh())->get(route('student.courses.show', $this->lesson->slug))->assertOk();
        $this->actingAs($s->fresh())->post(route('student.exams.start', $this->quiz))->assertRedirect();
        $this->assertSame(1, QuizAttempt::query()->where('user_id', $s->id)->count());

        // Deciding twice does nothing.
        $this->actingAs($admin)->post(route('admin.enrollment-requests.reject', $request))->assertSessionHas('error');
    }

    public function test_a_rejected_student_may_apply_again(): void
    {
        $admin = $this->makeAdmin();
        $s = $this->selfSignup();
        $this->actingAs($s)->post(route('student.courses.apply', $this->course));
        $request = CourseEnrollmentRequest::query()->firstOrFail();

        $this->actingAs($admin)->post(route('admin.enrollment-requests.reject', $request), ['note' => 'পরে আবেদন করুন']);
        $this->assertSame(CourseEnrollmentRequest::REJECTED, $request->fresh()->status);
        $this->assertFalse($s->fresh()->canAccessCourse($this->course->id));
        $this->actingAs($s)->get(route('student.courses.index'))->assertSee('পরে আবেদন করুন');

        $this->actingAs($s)->post(route('student.courses.apply', $this->course))->assertSessionHasNoErrors();
        $this->assertSame(CourseEnrollmentRequest::PENDING, $request->fresh()->status);
        $this->assertSame(1, CourseEnrollmentRequest::query()->count());
    }

    public function test_practice_stays_open_without_enrolment(): void
    {
        $s = $this->selfSignup();
        $closed = Quiz::factory()->create([
            'course_id' => $this->course->id, 'practice_enabled' => true,
            'starts_at' => now()->subDays(3), 'ends_at' => now()->subDays(2), 'result_release_at' => now()->subDay(),
        ]);
        QuizBuilder::for($closed)->question(['ক', 'খ'], correctPositions: [1]);

        $this->actingAs($s)->post(route('student.practice.start', $closed))->assertRedirect();
        $this->assertSame(1, QuizAttempt::query()->where('user_id', $s->id)->where('kind', QuizAttempt::KIND_PRACTICE)->count());
    }

    public function test_staff_can_switch_a_student_between_open_and_enrolment(): void
    {
        $admin = $this->makeAdmin();
        $s = $this->selfSignup();

        $this->actingAs($admin)->put(route('admin.students.update', $s), [
            'roll' => $s->roll, 'name' => $s->name, 'course_access' => User::ACCESS_OPEN,
        ])->assertSessionHasNoErrors();

        $this->assertTrue($s->fresh()->canAccessCourse($this->course->id));
    }

    public function test_students_without_access_hear_nothing_about_that_courses_exams(): void
    {
        $locked = $this->selfSignup();
        $open = $this->makeStudent();
        Quiz::factory()->create(['course_id' => $this->course->id, 'starts_at' => now()->addHours(5), 'ends_at' => now()->addHours(6)]);

        app(ExamNotificationService::class)->run();

        $this->assertDatabaseMissing('app_notifications', ['user_id' => $locked->id]);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $open->id]);
    }
}
