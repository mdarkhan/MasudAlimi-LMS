<?php

namespace Tests\Feature\Public;

use App\Mail\RegistrationMail;
use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Online or offline at registration, with an optional reason, and who attends how for staff (owner 2026-12-22). */
class CourseAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->course = Course::factory()->create(['title' => 'সূরা নূর', 'registration' => Course::REGISTRATION_OPEN,
            'attendance_choice' => true, 'online_needs_reason' => true]);
    }

    private function register(User $s, array $data)
    {
        return $this->actingAs($s)->post(route('student.courses.register', $this->course), ['phone' => '01711111111'] + $data);
    }

    private function mode(User $s): ?string
    {
        return DB::table('course_user')->where('user_id', $s->id)->value('attendance');
    }

    public function test_the_choice_is_required_and_online_needs_a_reason(): void
    {
        $s = $this->makeStudent(['email' => 'a@example.test']);
        $this->actingAs($s)->get(route('courses.register', $this->course))->assertOk()->assertSee(__('registration.section_attendance'));

        $this->register($s, [])->assertSessionHasErrors('attendance');
        $this->register($s, ['attendance' => 'moon'])->assertSessionHasErrors('attendance');
        $this->register($s, ['attendance' => 'online'])->assertSessionHasErrors('attendance_reason');
        $this->assertSame(0, CourseEnrollmentRequest::query()->count());

        $this->register($s, ['attendance' => 'online', 'attendance_reason' => 'ঢাকার বাইরে থাকি'])->assertSessionHasNoErrors();
        $row = CourseEnrollmentRequest::query()->sole();
        $this->assertSame(['online', 'ঢাকার বাইরে থাকি', null], [$row->attendance, $row->attendance_reason, $row->attendance_granted]);

        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.enrollment-requests.index'))->assertOk()
            ->assertSee('ঢাকার বাইরে থাকি')->assertSee(__('registration.attendance_asks_permission'));
        $this->actingAs($admin)->post(route('admin.enrollment-requests.approve', $row))->assertSessionHas('success');
        $this->assertSame('online', $this->mode($s));
        $this->assertStringContainsString('(অনলাইন)', DB::table('app_notifications')->where('user_id', $s->id)->value('title'));
        Mail::assertSent(RegistrationMail::class, fn ($m) => $m->kind === 'approved' && str_contains($m->render(), 'অনলাইন'));
    }

    public function test_staff_may_give_an_offline_place_instead(): void
    {
        $s = $this->makeStudent();
        $this->register($s, ['attendance' => 'online', 'attendance_reason' => 'সুবিধা']);
        $row = CourseEnrollmentRequest::query()->sole();
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->post(route('admin.enrollment-requests.approve', $row), ['attendance' => 'offline']);

        $this->assertSame('offline', $this->mode($s));
        $this->assertTrue($row->fresh()->onlineRefused());
        $this->assertSame('online', $row->fresh()->attendance);   // what was asked is kept
    }

    public function test_the_reason_can_be_switched_off_and_so_can_the_whole_question(): void
    {
        $this->course->update(['online_needs_reason' => false]);
        $this->register($this->makeStudent(), ['attendance' => 'online'])->assertSessionHasNoErrors();

        $this->course->update(['attendance_choice' => false]);
        $s = $this->makeStudent();
        $this->actingAs($s)->get(route('courses.register', $this->course))->assertDontSee(__('registration.section_attendance'));
        $this->register($s, ['attendance' => 'online'])->assertSessionHasNoErrors();
        $this->assertNull(CourseEnrollmentRequest::query()->where('user_id', $s->id)->sole()->attendance);

        $this->actingAs($this->makeAdmin())->put(route('admin.courses.update', $this->course),
            ['title' => 'সূরা নূর', 'registration' => 'open', 'attendance_choice' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([true, false], [$this->course->fresh()->attendance_choice, $this->course->fresh()->online_needs_reason]);
    }

    public function test_the_mode_survives_a_partial_scholarship(): void
    {
        $this->course->update(['fee' => 700]);
        $s = $this->makeStudent();
        $this->register($s, ['attendance' => 'online', 'attendance_reason' => 'দূরে থাকি', 'scholarship' => '1', 'scholarship_percent' => '50', 'message' => 'কারণ']);
        $row = CourseEnrollmentRequest::query()->sole();
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->post(route('admin.enrollment-requests.approve', $row), ['scholarship_granted' => '50', 'attendance' => 'online']);
        $this->actingAs($s)->post(route('student.courses.pay', $this->course), ['payment_method' => 'bkash', 'payer_number' => '01722222222',
            'trx_id' => 'ABC12345', 'amount' => '350', 'paid_on' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.enrollment-requests.approve', $row));
        $this->assertSame('online', $this->mode($s));
    }

    public function test_staff_filter_count_change_and_export_how_students_attend(): void
    {
        [$on, $off, $none] = [$this->makeStudent(['name' => 'অনলাইনের জন']), $this->makeStudent(['name' => 'অফলাইনের জন']), $this->makeStudent(['name' => 'অজানা জন'])];
        $this->register($on, ['attendance' => 'online', 'attendance_reason' => 'দূরে']);
        $this->register($off, ['attendance' => 'offline']);
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.enrollment-requests.index', ['attendance' => 'online']))->assertOk()->assertSee('অনলাইনের জন')->assertDontSee('অফলাইনের জন');
        $this->actingAs($admin)->get(route('admin.enrollment-requests.index', ['attendance' => 'offline']))->assertSee('অফলাইনের জন')->assertDontSee('অনলাইনের জন');
        $csv = $this->actingAs($admin)->get(route('admin.enrollment-requests.export', ['attendance' => 'online']))->streamedContent();
        $this->assertStringContainsString('online', $csv);
        $this->assertStringNotContainsString('অফলাইনের জন', $csv);

        foreach (CourseEnrollmentRequest::all() as $row) {
            $this->actingAs($admin)->post(route('admin.enrollment-requests.approve', $row));
        }
        $this->course->students()->attach($none->id, ['enrolled_at' => now()]);

        $page = fn ($m = null) => $this->actingAs($admin)->get(route('admin.courses.students.index', array_filter([$this->course, 'attendance' => $m])))->assertOk()->viewData('shown')->modelKeys();
        $this->assertCount(3, $page());
        $this->assertSame([[$on->id], [$off->id], [$none->id]], [$page('online'), $page('offline'), $page('unset')]);

        $this->actingAs($admin)->put(route('admin.courses.students.attendance', [$this->course, $on]), ['attendance' => 'offline'])->assertSessionHas('success');
        $this->assertSame('offline', $this->mode($on));
        $this->assertSame('offline', CourseEnrollmentRequest::query()->where('user_id', $on->id)->sole()->attendance_granted);
        $this->assertDatabaseHas('audit_logs', ['action' => 'course.attendance_changed']);
        $this->assertStringContainsString('offline', $this->actingAs($admin)->get(route('admin.courses.students.export', $this->course))->streamedContent());
        $this->actingAs($off)->put(route('admin.courses.students.attendance', [$this->course, $on]), ['attendance' => 'online'])->assertForbidden();
    }

    public function test_the_course_page_counts_men_and_women_and_combines_with_how_they_attend(): void
    {
        foreach ([['male', 'offline'], ['male', 'online'], ['female', 'offline'], [null, null]] as [$gender, $mode]) {
            $s = $this->makeStudent(['gender' => $gender]);
            $this->course->students()->attach($s, ['attendance' => $mode, 'enrolled_at' => now()]);
        }
        $admin = $this->makeAdmin();
        $page = fn (array $q = []) => $this->actingAs($admin)->get(route('admin.courses.students.index', [$this->course, ...$q]))->assertOk();

        $all = $page()->assertSee(__('registration.attendance_unset'));
        $this->assertEquals(['all' => 4, 'male' => 2, 'female' => 1, 'unset' => 1], $all->viewData('genderCounts')->all());

        $offline = $page(['attendance' => 'offline']);
        $this->assertEquals(['all' => 2, 'male' => 1, 'female' => 1], $offline->viewData('genderCounts')->all());
        $women = $page(['gender' => 'female']);
        $this->assertEquals(['all' => 1, 'offline' => 1], $women->viewData('counts')->all());
        $this->assertCount(1, $page(['gender' => 'male', 'attendance' => 'online'])->viewData('shown'));
        $this->assertCount(4, $page(['gender' => 'x'])->viewData('shown'));   // an unknown value is no filter
    }
}
