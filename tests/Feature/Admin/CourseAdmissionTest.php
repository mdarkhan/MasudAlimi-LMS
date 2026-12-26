<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** An existing student put on a course from the office, with the fee or a scholarship (owner 2026-12-26). */
class CourseAdmissionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = $this->makeAdmin();
        $this->student = $this->makeStudent(['roll' => '10', 'name' => 'আমিনা খাতুন', 'phone' => '01711111111', 'gender' => 'female']);
        $this->course = Course::factory()->create(['title' => 'সূরা নূর', 'registration' => Course::REGISTRATION_OPEN, 'fee' => 1000]);
    }

    private function enrol(array $o = [], ?User $student = null)
    {
        return $this->actingAs($this->admin)->from(route('admin.course-admission.create'))
            ->post(route('admin.course-admission.store', $student ?? $this->student), array_merge([
                'course_id' => $this->course->id, 'fee_status' => 'paid', 'payment_method' => 'cash', 'trx_id' => '৪৫',
                'amount' => '১০০০', 'paid_on' => now()->toDateString(),
            ], $o));
    }

    public function test_staff_find_the_student_by_roll_and_both_pages_link_to_the_form(): void
    {
        $this->actingAs($this->admin)->get(route('admin.course-admission.create', ['q' => '১০']))
            ->assertOk()->assertSee('আমিনা খাতুন')->assertSee(route('admin.course-admission.create', ['student' => $this->student->id]), false);
        $this->get(route('admin.course-admission.create', ['student' => $this->student->id, 'course' => $this->course->id]))
            ->assertOk()->assertSee('সূরা নূর')->assertSee(route('admin.course-admission.store', $this->student), false);

        $link = route('admin.course-admission.create', ['student' => $this->student->id]);
        $this->get(route('admin.students.show', $this->student))->assertOk()->assertSee($link, false);
        $this->get(route('admin.enrollment-requests.index'))->assertOk()->assertSee(route('admin.course-admission.create'), false);
    }

    public function test_a_paid_fee_enrols_with_the_receipt_and_the_ledger_line(): void
    {
        $this->student->update(['email' => 'amina@example.test']);
        $this->enrol()->assertRedirect(route('admin.course-admission.create', ['student' => $this->student->id]))->assertSessionHasNoErrors();

        $row = CourseEnrollmentRequest::query()->sole();
        $this->assertSame([CourseEnrollmentRequest::APPROVED, 'cash', '45', 1000, 1000, $this->admin->id, false],
            [$row->status, $row->payment_method, $row->trx_id, $row->amount, $row->course_fee, $row->decided_by, (bool) $row->scholarship]);
        $this->assertTrue($this->course->students()->whereKey($this->student->id)->exists());
        $this->assertDatabaseHas('audit_logs', ['action' => 'enrollment.registered', 'user_id' => $this->admin->id]);
        Mail::assertSent(\App\Mail\RegistrationMail::class);   // the approval mail is the receipt

        // On the course now: not offered again, and a second entry is refused.
        $this->get(route('admin.course-admission.create', ['student' => $this->student->id]))->assertOk()->assertSee(__('admission.enrol_no_course'));
        $this->enrol(['trx_id' => '৪৬'])->assertSessionHasErrors('course');
    }

    public function test_a_part_scholarship_paid_now_enrols_and_one_paid_later_waits(): void
    {
        $this->enrol(['fee_status' => 'scholarship', 'scholarship_percent' => '৬০', 'rest' => 'now', 'amount' => '400'])->assertSessionHasNoErrors();
        $row = CourseEnrollmentRequest::query()->sole();
        $this->assertSame([CourseEnrollmentRequest::APPROVED, true, 60, 60, 400, 400],
            [$row->status, (bool) $row->scholarship, $row->scholarship_percent, $row->scholarship_granted, $row->amount, $row->amountDue()]);

        $other = $this->makeStudent(['roll' => '11', 'phone' => '01722222222', 'gender' => 'female']);
        $this->enrol(['fee_status' => 'scholarship', 'scholarship_percent' => '30', 'rest' => 'later'], $other)->assertSessionHasNoErrors();
        $due = CourseEnrollmentRequest::query()->where('user_id', $other->id)->sole();
        $this->assertSame([CourseEnrollmentRequest::PAYMENT_DUE, 30, null, 700], [$due->status, $due->scholarship_granted, $due->trx_id, $due->amountDue()]);
        $this->assertFalse($this->course->students()->whereKey($other->id)->exists());
        $this->assertSame('payment_due', session('course_admitted')['status']);
    }

    public function test_a_waived_fee_a_free_course_and_the_checks(): void
    {
        $this->enrol(['fee_status' => 'waived'])->assertSessionHasNoErrors();
        $row = CourseEnrollmentRequest::query()->sole();
        $this->assertSame([CourseEnrollmentRequest::APPROVED, 100, null], [$row->status, $row->scholarship_granted, $row->trx_id]);

        $free = Course::factory()->create(['is_free' => true]);
        $this->enrol(['course_id' => $free->id])->assertSessionHasNoErrors();
        $this->assertTrue($free->students()->whereKey($this->student->id)->exists());

        $sister = $this->makeStudent(['roll' => '13', 'phone' => '01744444444', 'gender' => 'female']);
        $this->enrol(['trx_id' => '৪৫'], $sister)->assertSessionHasNoErrors();

        $other = $this->makeStudent(['roll' => '12', 'phone' => null, 'gender' => 'female']);
        $this->enrol(['fee_status' => 'scholarship', 'scholarship_percent' => '100', 'rest' => 'later'], $other)->assertSessionHasErrors('scholarship_percent');
        $this->enrol(['course_id' => ''], $other)->assertSessionHasErrors('course_id');
        $this->enrol(['trx_id' => '৪৫', 'phone' => '01733333333'], $other)->assertSessionHasErrors('trx_id');   // receipt already used
        $this->assertSame(0, CourseEnrollmentRequest::query()->where('user_id', $other->id)->count());

        // No mobile is needed (owner 2026-12-26): a waived fee for a student without one.
        $quiet = $this->makeStudent(['roll' => '14', 'phone' => null, 'gender' => 'female']);
        $this->enrol(['fee_status' => 'waived'], $quiet)->assertSessionHasNoErrors();
        $this->assertSame([CourseEnrollmentRequest::APPROVED, null],
            CourseEnrollmentRequest::query()->where('user_id', $quiet->id)->get(['status', 'phone'])->map(fn ($r) => [$r->status, $r->phone])->sole());

        // The number typed here fills the empty one on the account.
        $this->enrol(['trx_id' => '৪৭', 'phone' => '01733333333'], $other)->assertSessionHasNoErrors();
        $this->assertSame('01733333333', $other->fresh()->phone);
    }

    public function test_only_staff_who_manage_courses_and_only_students(): void
    {
        $this->actingAs($this->student)->get(route('admin.course-admission.create'))->assertForbidden();
        $this->enrol([], $this->makeAdmin())->assertNotFound();
        $this->assertSame(0, CourseEnrollmentRequest::query()->count());
    }
}
