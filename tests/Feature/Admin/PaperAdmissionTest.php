<?php

namespace Tests\Feature\Admin;

use App\Models\AppNotification;
use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\User;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Paper admission form (owner 2026-12-25): one entry = account + course + fee, through the existing services. */
class PaperAdmissionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = $this->makeAdmin();
        $this->course = Course::factory()->create(['title' => 'সূরা নূর', 'registration' => Course::REGISTRATION_OPEN, 'fee' => 700]);
    }

    private function form(array $o = []): array
    {
        return array_merge(['name' => 'আমিনা খাতুন', 'guardian_name' => 'আব্দুল করিম', 'phone' => '০১৭১১১১১১১১', 'gender' => 'female',
            'course_id' => $this->course->id, 'fee_status' => 'paid', 'payment_method' => 'cash', 'trx_id' => '১২', 'amount' => '৭০০',
            'paid_on' => now()->toDateString()], $o);
    }

    private function enter(array $o = [])
    {
        return $this->actingAs($this->admin)->from(route('admin.students.create'))->post(route('admin.students.store'), $this->form($o));
    }

    public function test_one_entry_makes_the_account_the_enrolment_and_the_ledger_line(): void
    {
        $this->makeStudent(['roll' => '150']);
        $this->enter()->assertRedirect(route('admin.students.create'))->assertSessionHasNoErrors();

        $student = User::query()->where('roll', '151')->firstOrFail();
        $slip = session('admitted');
        $this->assertTrue(Hash::check($slip['password'], $student->password));
        $this->assertTrue($student->force_password_change);
        $this->assertNull($student->email);
        $this->assertSame('01711111111', $student->phone);
        $this->assertTrue($student->canAccessCourse($this->course->id));

        $row = CourseEnrollmentRequest::query()->sole();
        $this->assertSame([CourseEnrollmentRequest::APPROVED, 'cash', '12', 700, $this->admin->id],
            [$row->status, $row->payment_method, $row->trx_id, $row->amount, $row->decided_by]);
        $this->assertSame(0, AppNotification::query()->where('type', 'enrollment_request')->count());
        Mail::assertNothingSent();
        $this->assertDatabaseMissing('audit_logs', ['user_id' => $student->id]);
        $this->assertStringNotContainsString($slip['password'], json_encode(\DB::table('audit_logs')->get()));

        // Shown once, then gone; and the roll with that password signs in.
        $this->get(route('admin.students.create'))->assertOk()->assertSee($slip['password'])->assertSee('wa.me/8801711111111', false);
        $this->get(route('admin.students.create'))->assertOk()->assertDontSee($slip['password']);
        $this->post(route('logout'));
        $this->post(route('login'), ['identifier' => '১৫১', 'password' => $slip['password']]);
        $this->assertAuthenticatedAs($student);
    }

    public function test_a_payment_that_is_refused_leaves_no_account_behind(): void
    {
        $this->enter()->assertSessionHasNoErrors();
        $count = User::query()->count();
        $this->enter(['name' => 'ফাতিমা'])->assertSessionHasErrors('trx_id');   // receipt 12 again
        $this->assertSame($count, User::query()->count());
        $this->enter(['name' => 'ফাতিমা', 'payment_method' => 'bkash', 'trx_id' => 'AB12CD', 'payer_number' => ''])->assertSessionHasErrors('payer_number');
        $this->assertSame($count, User::query()->count());
    }

    public function test_the_same_form_twice_is_stopped_unless_staff_say_it_is_someone_else(): void
    {
        $this->enter(['course_id' => ''])->assertSessionHasNoErrors();
        $this->enter(['course_id' => '', 'phone' => '+8801711111111'])->assertSessionHasErrors('confirm_new');
        $this->enter(['course_id' => '', 'name' => 'বোন'])->assertSessionHasNoErrors();   // a family shares a number
        $this->enter(['course_id' => '', 'confirm_new' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(3, User::query()->students()->count());
        $this->assertSame(0, CourseEnrollmentRequest::query()->count());
    }

    public function test_a_late_form_a_waiver_and_a_free_course(): void
    {
        $this->course->update(['registration_closes_at' => now()->subDay()]);
        $this->enter()->assertSessionHasNoErrors();

        $this->enter(['name' => 'মারইয়াম', 'fee_status' => 'waived'])->assertSessionHasNoErrors();
        $row = CourseEnrollmentRequest::query()->latest('id')->first();
        $this->assertSame([CourseEnrollmentRequest::APPROVED, 100, null], [$row->status, $row->scholarship_granted, $row->trx_id]);

        $free = Course::factory()->create(['is_free' => true]);
        $this->enter(['name' => 'হাফসা', 'course_id' => $free->id])->assertSessionHasNoErrors();
        $this->assertSame(['হাফসা'], $free->students()->pluck('name')->all());

        // The student's own online registration still obeys the deadline.
        $this->actingAs($this->makeStudent())->post(route('student.courses.register', $this->course), ['phone' => '01711111111', 'payment_method' => 'cash', 'trx_id' => '77', 'amount' => 700, 'paid_on' => now()->toDateString()])
            ->assertSessionHasErrors('course');
    }

    public function test_the_email_is_optional_checked_and_never_shared(): void
    {
        $this->enter(['course_id' => '', 'email' => 'amina@example.test'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['name' => 'আমিনা খাতুন', 'email' => 'amina@example.test']);
        $this->enter(['course_id' => '', 'name' => 'বোন', 'email' => 'amina@example.test'])->assertSessionHasErrors('email');
        $this->enter(['course_id' => '', 'name' => 'বোন', 'email' => 'abc'])->assertSessionHasErrors('email');

    }

    public function test_a_used_roll_is_told_while_typing_and_refused_on_save(): void
    {
        $old = $this->makeStudent(['roll' => '100', 'name' => 'আগের জন']);
        $this->actingAs($this->admin);
        $this->getJson(route('admin.students.roll-check', ['roll' => '১০০']))->assertOk()->assertJson(['taken' => true, 'message' => __('admission.roll_taken_by', ['roll' => bn('100'), 'name' => 'আগের জন'])]);
        $this->getJson(route('admin.students.roll-check', ['roll' => ' 105 ']))->assertOk()->assertJson(['taken' => false]);
        $this->getJson(route('admin.students.roll-check'))->assertOk()->assertExactJson(['taken' => false, 'message' => '']);

        $this->enter(['roll' => '১০০'])->assertSessionHasErrors('roll');
        $this->assertFalse($this->course->students()->whereKey($old->id)->exists());
        $this->assertSame(1, User::query()->students()->count());
        $this->enter(['roll' => '১০৫'])->assertSessionHasNoErrors();
        $this->assertSame('105', User::query()->where('name', 'আমিনা খাতুন')->value('roll'));
        $this->get(route('admin.students.create'))->assertSee(bn('106'));

        $this->actingAs($this->makeStudent())->getJson(route('admin.students.roll-check', ['roll' => '100']))->assertForbidden();
    }

    public function test_gender_is_always_asked_and_mobile_only_for_a_registration_course(): void
    {
        $this->enter(['phone' => '', 'gender' => ''])->assertSessionHasErrors(['phone', 'gender']);
        $this->enter(['phone' => '', 'gender' => '', 'course_id' => ''])->assertSessionHasErrors('gender')->assertSessionDoesntHaveErrors('phone');
        $this->assertSame(0, User::query()->students()->count());
        $this->enter(['phone' => '', 'course_id' => ''])->assertSessionHasNoErrors();
        $this->get(route('admin.students.create'))->assertOk()->assertSee(session('admitted')['password'] ?? __('admission.done_new'))->assertDontSee('wa.me', false);
    }

    public function test_a_full_course_puts_the_paper_form_on_the_waiting_list(): void
    {
        $this->course->update(['seats' => 1]);
        $this->enter()->assertSessionHasNoErrors();
        $this->enter(['name' => 'হাফসা', 'trx_id' => '13'])->assertSessionHasNoErrors();
        $this->assertSame('waitlisted', session('admitted')['status']);
        $this->assertSame(1, $this->course->students()->count());
        $this->get(route('admin.students.create'))->assertSee(__('admission.done_waitlisted'));
    }

    public function test_the_paper_has_two_forms_and_only_staff_with_the_switch_on_see_it(): void
    {
        $html = $this->actingAs($this->admin)->get(route('admin.students.admission.paper', ['course' => $this->course->id]))->assertOk()
            ->assertSee('কোর্স ফি ৭০০ টাকা')->assertSee('পিতা / স্বামীর নাম (ইংরেজিতে)')->getContent();
        $this->assertSame(2, substr_count($html, '<section class="af">'));
        $this->get(route('admin.students.admission.paper'))->assertOk()->assertSee('অনলাইন হলে কারণ');
        $this->get('/admin/students/admission')->assertRedirect('/admin/students/create');
        $this->get(route('admin.students.create'))->assertOk()->assertSee(route('admin.students.admission.paper'))->assertSee('name="course_id"', false);

        // Switched off: the page still makes accounts, without course and fee.
        app(SettingService::class)->set(['feature_paper_admission' => false]);
        $this->get(route('admin.students.admission.paper'))->assertNotFound();
        $this->get(route('admin.students.create'))->assertOk()->assertDontSee(route('admin.students.admission.paper'))->assertDontSee('name="course_id"', false);
        $this->enter()->assertSessionHasNoErrors();
        $this->assertSame(0, CourseEnrollmentRequest::query()->count());
        $this->assertSame(1, User::query()->students()->count());
        app(SettingService::class)->set(['feature_paper_admission' => true]);
        $this->actingAs($this->makeStudent())->get(route('admin.students.create'))->assertForbidden();
    }
}
