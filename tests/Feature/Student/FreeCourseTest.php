<?php

namespace Tests\Feature\Student;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\Lesson;
use App\Models\User;
use App\Services\Certificates\CertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Free courses (owner 2026-12-22): joined and left with one click, never in the staff queue, a certificate by itself
 * once every class is finished, and listed apart from paid courses.
 */
class FreeCourseTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->course = Course::factory()->create(['title' => 'জুমার বয়ান', 'is_free' => true]);
    }

    private function signup(): User
    {
        $s = $this->makeStudent();
        $s->forceFill(['course_access' => User::ACCESS_ENROLLMENT])->save();

        return $s->fresh();
    }

    private function lesson(string $title): Lesson
    {
        return Lesson::factory()->create(['course_id' => $this->course->id, 'title' => $title, 'is_published' => true]);
    }

    public function test_a_student_joins_at_once_and_staff_have_nothing_to_decide(): void
    {
        $admin = $this->makeAdmin();
        $lesson = $this->lesson('প্রথম বয়ান');
        $s = $this->signup();

        $this->actingAs($s)->get(route('student.courses.show', $lesson->slug))->assertRedirect();
        $this->actingAs($s)->get(route('student.courses.index'))->assertOk()->assertSee(__('enrollment.join'))->assertDontSee(__('enrollment.apply'));

        $this->actingAs($s)->post(route('student.courses.join', $this->course))->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($s)->post(route('student.courses.join', $this->course))->assertSessionHasNoErrors();   // twice changes nothing

        $this->assertSame(1, DB::table('course_user')->where('user_id', $s->id)->count());
        $this->assertSame(0, CourseEnrollmentRequest::query()->count());
        $this->assertDatabaseMissing('app_notifications', ['user_id' => $admin->id]);
        $this->assertSame(1, DB::table('app_notifications')->where('user_id', $s->id)->where('subject_type', 'course_joined')->count());
        Mail::assertNothingSent();
        $this->actingAs($s->fresh())->get(route('student.courses.show', $lesson->slug))->assertOk();
    }

    public function test_a_student_leaves_keeps_the_progress_and_may_join_again(): void
    {
        $lesson = $this->lesson('প্রথম বয়ান');
        $this->lesson('দ্বিতীয় বয়ান');
        $s = $this->signup();
        $this->actingAs($s)->post(route('student.courses.join', $this->course));
        $this->actingAs($s)->postJson(route('student.lessons.done', $lesson->slug), ['done' => true])->assertJson(['completed' => 1, 'certificate' => null]);

        $this->actingAs($s)->get(route('student.courses.index'))->assertSee(__('enrollment.leave'));
        $this->actingAs($s)->delete(route('student.courses.leave', $this->course))->assertSessionHas('success');
        $this->assertFalse($s->fresh()->canAccessCourse($this->course->id));
        $this->assertSame(1, DB::table('lesson_views')->where('user_id', $s->id)->whereNotNull('completed_at')->count());

        $this->actingAs($s)->post(route('student.courses.join', $this->course));
        $this->assertTrue($s->fresh()->canAccessCourse($this->course->id));
    }

    public function test_a_paid_course_can_neither_be_joined_nor_left_this_way(): void
    {
        $paid = Course::factory()->create(['registration' => Course::REGISTRATION_OPEN, 'fee' => 700]);
        $s = $this->makeStudent();

        $this->actingAs($s)->post(route('student.courses.join', $paid))->assertSessionHasErrors('course');
        $this->assertFalse($s->canAccessCourse($paid->id));
        $paid->students()->attach($s->id);
        $this->actingAs($s)->delete(route('student.courses.leave', $paid))->assertSessionHasErrors('course');
        $this->assertSame(1, $paid->students()->count());

        // The one-line application is refused for a free course: it is joined instead.
        $this->actingAs($this->signup())->post(route('student.courses.apply', $this->course))->assertSessionHasErrors('course');
    }

    public function test_finishing_every_class_issues_one_certificate_and_a_revoked_one_stays_revoked(): void
    {
        [$a, $b] = [$this->lesson('১'), $this->lesson('২')];
        $s = $this->signup();
        $this->actingAs($s)->post(route('student.courses.join', $this->course));

        $this->actingAs($s)->postJson(route('student.lessons.done', $a->slug), ['done' => true]);
        $this->assertSame(0, Certificate::query()->count());
        $url = $this->actingAs($s)->postJson(route('student.lessons.done', $b->slug), ['done' => true])->assertOk()->json('certificate');

        $cert = Certificate::query()->sole();
        $this->assertSame(route('student.certificates.show', $cert->code), $url);
        $this->assertNull($cert->issued_by);
        $this->actingAs($s)->get($url)->assertOk();
        $this->get(route('certificates.verify', $cert->code))->assertOk()->assertSee(__('certificates.valid'));

        app(CertificateService::class)->revoke($cert);
        $c = $this->lesson('৩');   // next week's class
        $this->actingAs($s)->postJson(route('student.lessons.done', $c->slug), ['done' => true])->assertJson(['certificate' => null]);
        $this->assertNotNull(Certificate::query()->sole()->revoked_at);
    }

    public function test_no_automatic_certificate_when_switched_off_or_for_a_paid_course(): void
    {
        $s = $this->makeStudent();
        $this->course->update(['auto_certificate' => false]);
        $this->actingAs($s)->postJson(route('student.lessons.done', $this->lesson('১')->slug), ['done' => true])->assertOk();

        $paid = Course::factory()->create();
        $lesson = Lesson::factory()->create(['course_id' => $paid->id, 'is_published' => true]);
        $this->actingAs($s)->postJson(route('student.lessons.done', $lesson->slug), ['done' => true])->assertOk();

        $this->assertSame(0, Certificate::query()->count());
    }

    public function test_free_and_paid_courses_are_listed_apart_and_a_guest_comes_back_after_signing_up(): void
    {
        $this->lesson('১');
        Course::factory()->create(['title' => 'সূরা নূর', 'registration' => Course::REGISTRATION_OPEN, 'fee' => 700]);

        $this->get(route('home'))->assertOk()->assertSeeInOrder([__('courses.section_free'), 'জুমার বয়ান', __('courses.section_paid'), 'সূরা নূর']);
        $this->actingAs($this->makeStudent())->get(route('student.courses.index'))->assertOk()
            ->assertSeeInOrder([__('courses.section_free'), 'জুমার বয়ান', __('enrollment.heading'), 'সূরা নূর']);
        $this->actingAs($this->makeAdmin())->get(route('admin.courses.index'))->assertOk()
            ->assertSeeInOrder([__('courses.section_free'), 'জুমার বয়ান', __('courses.section_paid'), 'সূরা নূর']);
        auth()->logout();

        $this->get(route('courses.show', $this->course))->assertOk()->assertSee(__('public.course_free_signup'));
        $this->get(route('courses.join', $this->course))->assertRedirect(route('register'))
            ->assertSessionHas('url.intended', route('courses.show', $this->course).'#join');
        $this->get(route('courses.join', [$this->course, 'to' => 'login']))->assertRedirect(route('login'));
        $this->actingAs($this->signup())->get(route('courses.show', $this->course))->assertOk()->assertSee(__('enrollment.join'));
    }

    public function test_making_a_course_free_settles_who_was_waiting_and_clears_the_queue(): void
    {
        $admin = $this->makeAdmin();
        $course = Course::factory()->create(['title' => 'তাফসির', 'registration' => Course::REGISTRATION_OPEN, 'fee' => 500]);
        $s = $this->signup();
        $row = CourseEnrollmentRequest::query()->create(['user_id' => $s->id, 'course_id' => $course->id, 'status' => 'pending', 'trx_id' => 'PAID1234']);
        $post = ['title' => 'তাফসির', 'is_published' => '1', 'is_free' => '1', 'auto_certificate' => '1', 'registration' => 'open', 'fee' => '500'];

        // A payment nobody has checked yet must be decided first.
        $this->actingAs($admin)->put(route('admin.courses.update', $course), $post)->assertSessionHasErrors('is_free');
        $this->assertFalse($course->fresh()->is_free);

        $row->update(['trx_id' => null]);
        $this->actingAs($admin)->put(route('admin.courses.update', $course), $post)->assertSessionHasNoErrors();
        $course->refresh();
        $this->assertSame([true, true, 'none', null], [$course->is_free, $course->auto_certificate, $course->registration, $course->fee]);
        $this->assertTrue($s->fresh()->canAccessCourse($course->id));
        $this->assertSame('approved', $row->fresh()->status);

        $this->actingAs($admin)->get(route('admin.enrollment-requests.index', ['status' => 'approved']))->assertOk()
            ->assertSee(__('enrollment.none'))->assertDontSee('তাফসির');
    }

    public function test_the_arrows_move_a_course_within_its_own_section(): void
    {
        $this->course->update(['sort_order' => 1]);
        $paid = Course::factory()->create(['sort_order' => 2]);
        $free = Course::factory()->create(['sort_order' => 3, 'is_free' => true]);

        $this->actingAs($this->makeAdmin())->put(route('admin.courses.move', [$free, 'up']));
        $this->assertSame([3, 2, 1], [$this->course->fresh()->sort_order, $paid->fresh()->sort_order, $free->fresh()->sort_order]);
    }
}
