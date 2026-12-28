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

    public function test_the_welfare_fund_pays_the_whole_fee_or_a_part_and_the_ledger_sorts_it_out(): void
    {
        $this->enrol(['fee_status' => 'fund_full', 'trx_id' => '৫১'])->assertSessionHasNoErrors();
        $full = CourseEnrollmentRequest::query()->sole();
        $this->assertSame([CourseEnrollmentRequest::APPROVED, 1000, 1000, 0, false, '51'],
            [$full->status, $full->amount, $full->fund_amount, $full->ownAmount(), (bool) $full->scholarship, $full->trx_id]);

        $b = $this->makeStudent(['roll' => '15', 'phone' => '01755555555', 'gender' => 'female']);
        $this->enrol(['fee_status' => 'fund_part', 'fund_amount' => '৬০০', 'trx_id' => '৫২'], $b)->assertSessionHasNoErrors();
        $part = CourseEnrollmentRequest::query()->where('user_id', $b->id)->sole();
        $this->assertSame([600, 400], [$part->fund_amount, $part->ownAmount()]);

        // A receipt is always required; the fund's part is less than the fee and not more than the amount paid.
        $c = $this->makeStudent(['roll' => '16', 'phone' => '01766666666', 'gender' => 'female']);
        $this->enrol(['fee_status' => 'fund_full', 'trx_id' => ''], $c)->assertSessionHasErrors('trx_id');
        $this->enrol(['fee_status' => 'fund_part', 'fund_amount' => '1000', 'trx_id' => '৫৩'], $c)->assertSessionHasErrors('fund_amount');
        $this->enrol(['fee_status' => 'fund_part', 'fund_amount' => '900', 'amount' => '500', 'trx_id' => '৫৩'], $c)->assertSessionHasErrors('fund_amount');
        $this->enrol(['fee_status' => 'paid', 'trx_id' => '৫৩'], $c)->assertSessionHasNoErrors();

        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->get(route('admin.payments.index', ['source' => 'fund']))->assertOk()
            ->assertSee('MA-REG', false)->assertSee($full->receiptNo())->assertSee($part->receiptNo())
            ->assertDontSee(CourseEnrollmentRequest::query()->where('user_id', $c->id)->sole()->receiptNo());
        $this->get(route('admin.payments.index', ['source' => 'own']))->assertOk()->assertDontSee($full->receiptNo())->assertDontSee($part->receiptNo());
        $csv = $this->get(route('admin.payments.export', ['source' => 'fund']))->streamedContent();
        $this->assertStringContainsString('fund_amount,own_amount', $csv);
        $this->assertSame(2, substr_count(trim($csv), "\n"));   // header + two lines

        // Super admin may fix the fund's part; never above the amount.
        $keep = ['phone' => $part->phone, 'payment_method' => 'cash', 'trx_id' => '52', 'amount' => 1000, 'paid_on' => now()->toDateString()];
        $this->put(route('admin.enrollment-requests.correct', $part), $keep + ['fund_amount' => '700'])->assertSessionHas('success');
        $this->assertSame(700, $part->fresh()->fund_amount);
        $this->put(route('admin.enrollment-requests.correct', $part), $keep + ['fund_amount' => '1200'])->assertSessionHasErrors('fund_amount');
        $this->put(route('admin.enrollment-requests.correct', $part), $keep + ['fund_amount' => ''])->assertSessionHas('success');
        $this->assertNull($part->fresh()->fund_amount);
    }

    public function test_an_ordinary_entry_can_be_moved_to_the_fund_or_a_scholarship_afterwards(): void
    {
        $this->enrol()->assertSessionHasNoErrors();
        $row = CourseEnrollmentRequest::query()->sole();
        $pay = ['payment_method' => 'cash', 'trx_id' => '45', 'amount' => '1000', 'paid_on' => now()->toDateString()];
        $put = fn (array $o) => $this->put(route('admin.enrollment-requests.correct', $row), $o + $pay);
        $state = fn () => array_values($row->refresh()->only(['scholarship', 'scholarship_granted', 'amount', 'fund_amount', 'status']));

        $this->actingAs($this->makeSuperAdmin())->get(route('admin.enrollment-requests.index', ['status' => 'approved']))->assertOk()->assertSee('name="fee_kind"', false);
        $put(['fee_kind' => 'fund_full'])->assertSessionHasNoErrors();
        $this->assertSame([false, null, 1000, 1000, 'approved', 'fund_full'], [...$state(), $row->feeKind()]);

        $put(['fee_kind' => 'fund_part', 'fund_amount' => '1000'])->assertSessionHasErrors('fund_amount');
        $put(['fee_kind' => 'fund_part', 'fund_amount' => '400'])->assertSessionHasNoErrors();
        $this->assertSame([false, null, 1000, 400, 'approved', 'fund_part'], [...$state(), $row->feeKind()]);

        $put(['fee_kind' => 'scholarship', 'amount' => '500'])->assertSessionHasErrors('fee_percent');
        $put(['fee_kind' => 'scholarship', 'fee_percent' => '50', 'amount' => '', 'trx_id' => ''])->assertSessionHasErrors('amount');
        $put(['fee_kind' => 'scholarship', 'fee_percent' => '50', 'amount' => '500', 'fund_amount' => ''])->assertSessionHasNoErrors();
        $this->assertSame([true, 50, 500, null, 'approved', 500], [...$state(), $row->amountDue()]);

        // Waived: no money was received, so none is kept for the ledger.
        $put(['fee_kind' => 'waived'])->assertSessionHasNoErrors();
        $this->assertSame([true, 100, null, null, 'approved', null], [...$state(), $row->trx_id]);
        $this->assertTrue($this->course->students()->whereKey($this->student->id)->exists());

        $put(['fee_kind' => 'paid', 'amount' => '', 'trx_id' => ''])->assertSessionHasErrors('amount');
        $put(['fee_kind' => 'paid'])->assertSessionHasNoErrors();
        $this->assertSame([false, null, 1000, null, 'approved', 'paid'], [...$state(), $row->feeKind()]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'enrollment.corrected']);
    }

    public function test_a_pending_entry_keeps_waiting_for_the_decision_and_one_waiting_for_payment_can_be_settled(): void
    {
        $this->enrol(['fee_status' => 'scholarship', 'scholarship_percent' => '50', 'rest' => 'later', 'amount' => '', 'trx_id' => ''])->assertSessionHasNoErrors();
        $row = CourseEnrollmentRequest::query()->sole();
        $this->assertSame('payment_due', $row->status);
        $this->actingAs($this->makeSuperAdmin());

        $this->put(route('admin.enrollment-requests.correct', $row), ['fee_kind' => 'scholarship', 'fee_percent' => '70'])->assertSessionHasNoErrors();
        $this->assertSame(['payment_due', 70], [$row->refresh()->status, $row->scholarship_granted]);

        $this->put(route('admin.enrollment-requests.correct', $row), ['fee_kind' => 'fund_full', 'payment_method' => 'cash', 'trx_id' => '88', 'amount' => '1000', 'paid_on' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(['pending', false, 1000], [$row->refresh()->status, $row->scholarship, $row->fund_amount]);
        $this->assertFalse($this->course->students()->whereKey($this->student->id)->exists());

        $this->put(route('admin.enrollment-requests.correct', $row), ['fee_kind' => 'waived'])->assertSessionHasNoErrors();
        $this->assertSame(['pending', true, 100, null], [$row->refresh()->status, $row->scholarship, $row->scholarship_percent, $row->scholarship_granted]);
        $this->post(route('admin.enrollment-requests.approve', $row))->assertSessionHas('success');
        $this->assertSame(['approved', 100], [$row->refresh()->status, $row->scholarship_granted]);
    }

    public function test_the_student_page_lists_their_courses_and_open_registrations(): void
    {
        $this->actingAs($this->admin)->get(route('admin.students.show', $this->student))->assertOk()->assertSee(__('students.no_courses'));

        $this->enrol(['fee_status' => 'fund_full', 'trx_id' => '৬১', 'attendance' => 'offline'])->assertSessionHasNoErrors();
        $other = Course::factory()->create(['title' => 'তাফসীর ক্লাস', 'registration' => Course::REGISTRATION_OPEN, 'fee' => 500]);
        app(\App\Services\Courses\CourseEnrollmentService::class)->register($this->student, $other, [
            'phone' => '01711111111', 'payment_method' => 'cash', 'trx_id' => '62', 'amount' => 500, 'paid_on' => now()->toDateString(),
        ]);

        $receipt = CourseEnrollmentRequest::query()->where('course_id', $this->course->id)->sole()->receiptNo();
        $this->actingAs($this->admin)->get(route('admin.students.show', $this->student))->assertOk()
            ->assertSeeInOrder(['সূরা নূর', $receipt, __('payments.source_fund'), 'তাফসীর ক্লাস', __('enrollment.status_pending')])
            ->assertDontSee(__('students.no_courses'));
    }

    public function test_removing_a_student_from_the_course_cancels_their_approved_registration(): void
    {
        $this->course->update(['seats' => 1]);
        $this->enrol(['trx_id' => '৭১'])->assertSessionHasNoErrors();
        $waiting = $this->makeStudent(['roll' => '17', 'phone' => '01777777777', 'gender' => 'female']);
        $this->enrol(['trx_id' => '৭২'], $waiting)->assertSessionHasNoErrors();
        $this->assertSame(CourseEnrollmentRequest::WAITLISTED, CourseEnrollmentRequest::query()->where('user_id', $waiting->id)->sole()->status);

        $this->actingAs($this->admin)->get(route('admin.courses.students.index', $this->course))->assertOk()
            ->assertSee(e(__('courses.unenroll_confirm_registered', ['name' => $this->student->display_name])), false);
        $this->delete(route('admin.courses.students.destroy', [$this->course, $this->student]))->assertSessionHas('success');

        $row = CourseEnrollmentRequest::query()->where('user_id', $this->student->id)->sole();
        $this->assertSame([CourseEnrollmentRequest::REJECTED, __('enrollment.removed_note', [], 'bn')], [$row->status, $row->decision_note]);
        $this->assertFalse($this->course->students()->whereKey($this->student->id)->exists());
        $this->assertDatabaseHas('audit_logs', ['action' => 'enrollment.decision_changed', 'user_id' => $this->admin->id]);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $this->student->id]);
        // The freed seat moves the waiting list up; the cancelled payment no longer counts as received.
        $this->assertSame(CourseEnrollmentRequest::PENDING, CourseEnrollmentRequest::query()->where('user_id', $waiting->id)->sole()->status);
        $report = app(\App\Services\Courses\PaymentLedgerService::class)->report([
            'from' => now()->subYear()->toImmutable(), 'to' => now()->toImmutable(), 'course' => null, 'account' => null, 'method' => null, 'source' => null, 'status' => 'approved']);
        $this->assertSame(0, $report['received']);

        // A student without a registration (open course access) is simply taken off, as before.
        $plain = $this->makeStudent(['roll' => '18']);
        app(\App\Services\Courses\CourseEnrollmentService::class)->enroll($this->course, [$plain->id], $this->admin);
        $this->delete(route('admin.courses.students.destroy', [$this->course, $plain]))->assertSessionHas('success');
        $this->assertFalse($this->course->students()->whereKey($plain->id)->exists());
    }

    public function test_only_staff_who_manage_courses_and_only_students(): void
    {
        $this->actingAs($this->student)->get(route('admin.course-admission.create'))->assertForbidden();
        $this->enrol([], $this->makeAdmin())->assertNotFound();
        $this->assertSame(0, CourseEnrollmentRequest::query()->count());
    }
}
