<?php

namespace Tests\Feature\Public;

use App\Mail\AccountMail;
use App\Models\AppNotification;
use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Course registration (owner 2026-12-20): a course may take registrations — fee (paid by bKash/Nagad with a
 * transaction id, or a scholarship request), seats with a waiting list, a deadline. Such a course is open only to
 * the students enrolled in it, every student, and staff approve each registration.
 */
class CourseRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->course = Course::factory()->create([
            'slug' => 'surah-nur', 'title' => 'সূরা নূর থেকে নূর অর্জন', 'registration' => Course::REGISTRATION_OPEN,
            'fee' => 700, 'seats' => 2, 'class_starts_on' => '2027-01-02', 'class_schedule' => 'শনি ও মঙ্গল, বাদ এশা',
            'payment_info' => 'বিকাশ: ০১৭০০০০০০০০', 'group_link' => 'https://chat.whatsapp.com/example',
            'details' => "১. পরিচালক: উস্তায\n২. পদ্ধতি: অফলাইন",
        ]);
        Lesson::factory()->create(['course_id' => $this->course->id, 'title' => 'প্রথম দারস', 'slug' => 'first']);
    }

    private function paid(array $o = []): array
    {
        return array_merge(['phone' => '01711111111', 'payment_method' => 'bkash', 'payer_number' => '01722222222', 'trx_id' => 'ABC123XYZ'], $o);
    }

    public function test_a_course_with_registration_is_closed_to_every_student_until_enrolled(): void
    {
        $open = $this->makeStudent();   // an ordinary (course_access = open) student
        $other = Course::factory()->create();

        $this->assertFalse($open->canAccessCourse($this->course->id));
        $this->assertTrue($open->canAccessCourse($other->id));
        $this->assertNotContains($this->course->id, $open->accessibleCourseIds());
        $this->assertContains($other->id, $open->accessibleCourseIds());

        $this->actingAs($open)->get(route('student.courses.index'))->assertOk()
            ->assertDontSee('প্রথম দারস')
            ->assertSee(route('courses.register', $this->course));

        $this->course->students()->attach($open->id, ['enrolled_at' => now()]);
        $this->assertTrue($open->fresh()->canAccessCourse($this->course->id));
    }

    public function test_course_page_and_homepage_show_the_registration_facts(): void
    {
        $this->get(route('courses.show', $this->course))->assertOk()
            ->assertSee(__('registration.open_badge'))
            ->assertSee('শনি ও মঙ্গল, বাদ এশা')
            ->assertSee(__('registration.seats_left', ['left' => bn(2), 'total' => bn(2)]))
            ->assertSee('পরিচালক:')
            ->assertSee(route('courses.register', $this->course));

        $this->get(route('home'))->assertOk()->assertSee(__('registration.open_badge'));
    }

    public function test_a_guest_is_asked_for_an_account_and_brought_back_afterwards(): void
    {
        $this->get(route('courses.register', $this->course))->assertOk()
            ->assertSee(__('registration.guest_title'))
            ->assertSee(route('register'))
            ->assertSessionHas('url.intended', route('courses.register', $this->course));

        $this->post(route('student.courses.register', $this->course), $this->paid())->assertRedirect(route('login'));
        $this->assertSame(0, CourseEnrollmentRequest::query()->count());
    }

    public function test_a_student_registers_with_the_payment_details_and_staff_are_told(): void
    {
        $admin = $this->makeAdmin();
        $s = $this->makeStudent(['phone' => '01799999999']);

        $this->actingAs($s)->get(route('courses.register', $this->course))->assertOk()
            ->assertSee(__('registration.section_fee'))->assertSee('বিকাশ: ০১৭০০০০০০০০')->assertSee('01799999999');

        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid(['trx_id' => 'abc 123xyz']))
            ->assertRedirect(route('courses.register', $this->course))->assertSessionHas('success');

        $r = CourseEnrollmentRequest::query()->sole();
        $this->assertSame([CourseEnrollmentRequest::PENDING, '01711111111', 'bkash', '01722222222', 'ABC123XYZ', false],
            [$r->status, $r->phone, $r->payment_method, $r->payer_number, $r->trx_id, $r->scholarship]);
        $this->assertTrue(AppNotification::query()->where('user_id', $admin->id)->where('subject_type', 'enrollment_request')->exists());

        $this->actingAs($s)->get(route('courses.register', $this->course))->assertOk()
            ->assertSee(__('registration.waiting_title_pending'))->assertSee('ABC123XYZ');
        // Not twice
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid(['trx_id' => 'OTHER999']))
            ->assertSessionHasErrors('course');
    }

    public function test_payment_details_are_required_unless_a_scholarship_is_asked_with_a_reason(): void
    {
        $s = $this->makeStudent();

        $this->actingAs($s)->post(route('student.courses.register', $this->course), ['phone' => '01711111111'])
            ->assertSessionHasErrors(['payment_method', 'payer_number', 'trx_id']);
        $this->actingAs($s)->post(route('student.courses.register', $this->course), ['phone' => '01711111111', 'scholarship' => '1'])
            ->assertSessionHasErrors('message');
        $this->actingAs($s)->post(route('student.courses.register', $this->course), ['phone' => '01711111111', 'scholarship' => '1', 'message' => 'সামর্থ্য নেই'])
            ->assertSessionHasNoErrors();

        $r = CourseEnrollmentRequest::query()->sole();
        $this->assertTrue($r->scholarship);
        $this->assertNull($r->trx_id);
    }

    public function test_a_transaction_id_cannot_be_used_twice_for_the_same_course(): void
    {
        $this->actingAs($this->makeStudent())->post(route('student.courses.register', $this->course), $this->paid())->assertSessionHasNoErrors();
        $this->actingAs($this->makeStudent())->post(route('student.courses.register', $this->course), $this->paid(['trx_id' => 'abc123xyz']))
            ->assertSessionHasErrors('trx_id');
        $this->assertSame(1, CourseEnrollmentRequest::query()->count());
    }

    public function test_full_seats_mean_the_waiting_list_and_a_rejection_moves_the_first_one_up(): void
    {
        [$a, $b, $c] = [$this->makeStudent(), $this->makeStudent(), $this->makeStudent()];
        $this->actingAs($a)->post(route('student.courses.register', $this->course), $this->paid(['trx_id' => 'TRXA1']));
        $this->actingAs($b)->post(route('student.courses.register', $this->course), $this->paid(['trx_id' => 'TRXB1']));

        $this->actingAs($c)->get(route('courses.register', $this->course))->assertSee(__('registration.full_waitlist'));
        $this->actingAs($c)->post(route('student.courses.register', $this->course), $this->paid(['trx_id' => 'TRXC1']))
            ->assertSessionHas('success', __('registration.done_waitlisted', ['course' => $this->course->title]));
        $this->assertSame(CourseEnrollmentRequest::WAITLISTED, CourseEnrollmentRequest::query()->where('user_id', $c->id)->value('status'));

        $admin = $this->makeAdmin();
        $rowA = CourseEnrollmentRequest::query()->where('user_id', $a->id)->sole();
        $this->actingAs($admin)->post(route('admin.enrollment-requests.reject', $rowA), ['note' => 'TrxID মেলেনি'])->assertSessionHas('success');

        $this->assertSame(CourseEnrollmentRequest::PENDING, CourseEnrollmentRequest::query()->where('user_id', $c->id)->value('status'));
        $this->assertTrue(AppNotification::query()->where('user_id', $c->id)->exists());
    }

    public function test_approval_enrols_opens_the_lessons_and_mails_the_group_link(): void
    {
        $s = $this->makeStudent(['email' => 'student@example.test']);
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid());
        $row = CourseEnrollmentRequest::query()->sole();

        $this->actingAs($this->makeAdmin())->post(route('admin.enrollment-requests.approve', $row))->assertSessionHas('success');

        $this->assertTrue($s->fresh()->canAccessCourse($this->course->id));
        Mail::assertSent(AccountMail::class, fn (AccountMail $m) => collect($m->lines)->contains(fn ($l) => str_contains($l, 'https://chat.whatsapp.com/example')));
        $this->actingAs($s->fresh())->get(route('courses.register', $this->course))->assertOk()
            ->assertSee(__('registration.enrolled_title'))->assertSee('https://chat.whatsapp.com/example');
        $this->actingAs($s->fresh())->get(route('courses.show', $this->course))->assertOk()->assertSee('https://chat.whatsapp.com/example');
    }

    public function test_the_group_link_is_never_shown_to_people_who_are_not_enrolled(): void
    {
        $this->get(route('courses.show', $this->course))->assertDontSee('chat.whatsapp.com');
        $this->actingAs($this->makeStudent())->get(route('courses.register', $this->course))->assertDontSee('chat.whatsapp.com');
    }

    public function test_registration_after_the_deadline_or_when_closed_is_refused(): void
    {
        $s = $this->makeStudent();
        $this->course->update(['registration_closes_at' => now()->subMinute()]);
        $this->actingAs($s)->get(route('courses.register', $this->course))->assertSee(__('registration.closed'));
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid())->assertSessionHasErrors('course');

        $this->course->update(['registration_closes_at' => null, 'registration' => Course::REGISTRATION_CLOSED]);
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid())->assertSessionHasErrors('course');
        $this->assertSame(0, CourseEnrollmentRequest::query()->count());

        // A course without registration has no registration page.
        $this->get(route('courses.register', Course::factory()->create()))->assertNotFound();
    }

    public function test_the_eligibility_rule_must_be_confirmed(): void
    {
        $this->course->update(['eligibility' => 'শুধু মহিলা শিক্ষার্থী']);
        $s = $this->makeStudent();

        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid())->assertSessionHasErrors('eligible');
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid(['eligible' => '1']))->assertSessionHasNoErrors();
    }

    public function test_the_one_line_apply_route_is_refused_for_a_registration_course(): void
    {
        $s = $this->makeStudent();
        $s->forceFill(['course_access' => User::ACCESS_ENROLLMENT])->save();

        $this->actingAs($s->fresh())->post(route('student.courses.apply', $this->course), ['message' => 'x'])->assertSessionHasErrors('course');
        $this->assertSame(0, CourseEnrollmentRequest::query()->count());
    }

    public function test_staff_see_payment_details_filter_by_status_and_download_a_csv(): void
    {
        $s = $this->makeStudent();
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid());
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.enrollment-requests.index', ['course' => $this->course->id]))->assertOk()
            ->assertSee('ABC123XYZ')->assertSee('01722222222')->assertSee(__('enrollment.seats_free'));
        $this->actingAs($admin)->get(route('admin.enrollment-requests.index', ['status' => 'approved']))->assertOk()->assertDontSee('ABC123XYZ');

        $csv = $this->actingAs($admin)->get(route('admin.enrollment-requests.export', ['course' => $this->course->id]))->assertOk()->streamedContent();
        $this->assertStringContainsString('ABC123XYZ', $csv);
        $this->assertStringContainsString('01711111111', $csv);

        $this->actingAs($s)->get(route('admin.enrollment-requests.export'))->assertForbidden();
    }

    public function test_staff_set_up_registration_on_the_course_form(): void
    {
        $course = Course::factory()->create(['title' => 'নতুন কোর্স']);
        $this->actingAs($this->makeAdmin())->put(route('admin.courses.update', $course), [
            'title' => 'নতুন কোর্স', 'is_published' => '1', 'registration' => 'open', 'fee' => '500', 'seats' => '30',
            'class_starts_on' => '2027-01-02', 'registration_closes_at' => '2027-01-01T20:00', 'class_schedule' => 'শনিবার',
            'payment_info' => 'বিকাশ', 'group_link' => 'https://chat.whatsapp.com/x', 'eligibility' => '',
        ])->assertSessionHasNoErrors();

        $course->refresh();
        $this->assertSame(['open', 500, 30, '2027-01-02', null], [$course->registration, $course->fee, $course->seats, $course->class_starts_on->format('Y-m-d'), $course->eligibility]);
        $this->assertTrue($course->requiresEnrollment());

        $this->actingAs($this->makeAdmin())->put(route('admin.courses.update', $course), [
            'title' => 'নতুন কোর্স', 'registration' => 'open', 'group_link' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('group_link');
    }
}
