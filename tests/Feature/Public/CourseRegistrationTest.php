<?php

namespace Tests\Feature\Public;

use App\Mail\RegistrationMail;
use App\Models\AppNotification;
use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\Lesson;
use App\Models\PaymentAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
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
            'group_link' => 'https://chat.whatsapp.com/example',
            'details' => "১. পরিচালক: উস্তায\n২. পদ্ধতি: অফলাইন",
        ]);
        Lesson::factory()->create(['course_id' => $this->course->id, 'title' => 'প্রথম দারস', 'slug' => 'first']);
    }

    private function paid(array $o = []): array
    {
        return array_merge(['phone' => '01711111111', 'payment_method' => 'bkash', 'payer_number' => '01722222222', 'trx_id' => 'ABC123XYZ',
            'amount' => '700', 'paid_on' => now()->toDateString()], $o);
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
        $this->get(route('student.lessons.index'))->assertOk()->assertDontSee('প্রথম দারস');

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

    public function test_seat_numbers_show_only_while_a_count_is_set_and_the_audience_has_its_icons(): void
    {
        $page = fn () => $this->get(route('courses.show', $this->course))->assertOk();
        $line = __('registration.gender_male').': '.__('registration.seats_left_short', ['left' => bn(100), 'total' => bn(100)]);
        $this->course->update(['seats' => null, 'seats_male' => 100, 'seats_female' => 30, 'registration_closes_at' => now()->addWeek()]);
        // In the facts and on the green card; the deadline only in the facts.
        $this->assertSame(2, substr_count($page()->getContent(), $line));
        $this->assertSame(1, substr_count($page()->getContent(), dt_label($this->course->registration_closes_at)));

        $this->course->update(['seats_male' => null, 'seats_female' => null]);
        $page()->assertDontSee('বাকি')->assertDontSee(__('registration.fact_seats').'</p>', false)
            ->assertSee(__('registration.audience_both'))->assertSee('href="#av-male"', false)->assertSee('href="#av-female"', false);

        $this->course->update(['audience_female' => true]);
        $page()->assertSee(__('registration.audience_female_only'))->assertDontSee('href="#av-male"', false);
    }

    public function test_the_green_card_counts_down_to_the_deadline_only_while_registration_is_open(): void
    {
        $this->travelTo('2026-12-24 21:23:12');
        $this->course->update(['registration_closes_at' => '2026-12-31 23:59:00']);
        $page = fn () => $this->get(route('courses.show', $this->course))->assertOk();
        $left = 7 * 86400 + 2 * 3600 + 35 * 60 + 48;
        $page()->assertSee("countdown($left)", false)->assertSee('শেষ সময়: ৩১ ডিসেম্বর ২০২৬')
            ->assertSeeInOrder(['>০৭<', '>০২<', '>৩৫<', '>৪৮<'], false);

        $this->course->update(['registration_closes_at' => null]);
        $page()->assertDontSee('countdown(', false);
        $this->course->update(['registration_closes_at' => now()->subMinute()]);
        $page()->assertDontSee('countdown(', false);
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
        $s = $this->makeStudent(['phone' => '01799999999', 'email' => 'me@example.test', 'roll' => '4321']);
        $qr = PaymentAccount::query()->create(['kind' => 'bangla_qr', 'label' => 'বাংলা কিউআর', 'account_name' => 'TEST SHOP',
            'merchant_id' => '4600000000001', 'terminal_id' => '86000001', 'is_active' => true]);
        PaymentAccount::query()->create(['kind' => 'bkash', 'label' => 'পুরোনো নম্বর', 'number' => '01700000000', 'is_active' => false]);

        $this->actingAs($s)->get(route('courses.register', $this->course))->assertOk()
            ->assertSee(__('registration.section_fee'))->assertSee('TEST SHOP')->assertSee('4600000000001')->assertSee('86000001')
            ->assertSee('bangla-qr-wordmark.webp')->assertDontSee('01700000000')->assertSee('01799999999')
            ->assertSee(__('registration.your_roll'))->assertSee(bn('4321'))->assertSee(__('registration.phone'));

        // A course with an account needs it named (here the only one is sent as a hidden field by the form).
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid())->assertSessionHasErrors('payment_account_id');
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid(['trx_id' => 'abc 123xyz', 'payment_account_id' => $qr->id]))
            ->assertRedirect(route('courses.register', $this->course))->assertSessionHas('success');

        $r = CourseEnrollmentRequest::query()->sole();
        $this->assertSame([CourseEnrollmentRequest::PENDING, '01711111111', 'bkash', '01722222222', 'ABC123XYZ', false, $qr->id, 700, 700, now()->toDateString()],
            [$r->status, $r->phone, $r->payment_method, $r->payer_number, $r->trx_id, $r->scholarship, $r->payment_account_id, $r->amount, $r->course_fee, $r->paid_on->toDateString()]);
        Mail::assertSent(RegistrationMail::class, fn (RegistrationMail $m) => $m->kind === 'received' && $m->hasTo('me@example.test'));
        $this->assertTrue(AppNotification::query()->where('user_id', $admin->id)->where('subject_type', 'enrollment_request')->exists());

        $this->actingAs($s)->get(route('courses.register', $this->course))->assertOk()
            ->assertSee(__('registration.waiting_title_pending'))->assertSee('ABC123XYZ');
        // Not twice
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid(['trx_id' => 'OTHER999', 'payment_account_id' => $qr->id]))
            ->assertSessionHasErrors('course');
    }

    public function test_payment_details_are_required_unless_a_scholarship_is_asked_with_a_reason(): void
    {
        $s = $this->makeStudent();

        $this->actingAs($s)->post(route('student.courses.register', $this->course), ['phone' => '01711111111'])
            ->assertSessionHasErrors(['payment_method', 'payer_number', 'trx_id', 'amount', 'paid_on']);
        $this->actingAs($s)->post(route('student.courses.register', $this->course), ['phone' => '01711111111', 'scholarship' => '1'])
            ->assertSessionHasErrors('message');
        $this->actingAs($s)->post(route('student.courses.register', $this->course), ['phone' => '01711111111', 'scholarship' => '1', 'scholarship_percent' => '১২০', 'message' => 'x'])
            ->assertSessionHasErrors('scholarship_percent');
        // A scholarship request carries no payment, whatever the percentage: the ustaz decides first.
        $this->actingAs($s)->post(route('student.courses.register', $this->course), ['phone' => '01711111111', 'scholarship' => '1', 'scholarship_percent' => '৯০', 'message' => 'সামর্থ্য নেই'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', __('registration.done_scholarship', ['course' => $this->course->title]));

        $r = CourseEnrollmentRequest::query()->sole();
        $this->assertTrue($r->scholarship);
        $this->assertSame([90, null, null], [$r->scholarship_percent, $r->scholarship_granted, $r->amountDue()]);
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
        Mail::assertSent(RegistrationMail::class, function (RegistrationMail $m) use ($row) {
            $html = $m->render();

            return $m->kind === 'approved' && str_contains($html, 'https://chat.whatsapp.com/example') && str_contains($html, 'ABC123XYZ')
                && str_contains($html, $row->receiptNo()) && str_contains($html, '01722222222')
                && str_contains($html, 'অভিনন্দন') && str_contains($html, 'উপকারী ইলম দান করুন') && ! str_contains($html, 'যাচাই করে সঠিক');
        });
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

    public function test_a_women_only_course_refuses_men_and_asks_a_student_without_a_gender(): void
    {
        $this->course->update(['audience_female' => true, 'eligibility' => 'বয়স ১২+']);
        $man = $this->makeStudent(['gender' => User::GENDER_MALE]);
        $woman = $this->makeStudent(['gender' => User::GENDER_FEMALE]);
        $unknown = $this->makeStudent();

        $this->get(route('courses.show', $this->course))->assertSee(__('registration.audience_female_only').' · বয়স ১২+');
        $this->actingAs($man)->get(route('courses.register', $this->course))->assertSee(__('registration.only_female'));
        $this->actingAs($man)->post(route('student.courses.register', $this->course), $this->paid())->assertSessionHasErrors('course');
        $this->actingAs($woman)->post(route('student.courses.register', $this->course), $this->paid())->assertSessionHasNoErrors();

        $this->actingAs($unknown)->get(route('courses.register', $this->course))->assertSee(__('registration.gender_once'));
        $this->actingAs($unknown)->post(route('student.courses.register', $this->course), $this->paid(['trx_id' => 'XX11']))->assertSessionHasErrors('gender');
        $this->actingAs($unknown)->post(route('student.courses.register', $this->course), $this->paid(['trx_id' => 'XX22', 'gender' => 'male']))
            ->assertSessionHasErrors('course');
        $this->assertSame(User::GENDER_MALE, $unknown->fresh()->gender);
        $this->assertSame(1, CourseEnrollmentRequest::query()->count());
    }

    public function test_seats_can_be_counted_for_women_and_men_apart(): void
    {
        $this->course->update(['seats' => null, 'seats_female' => 1, 'seats_male' => 1]);
        [$w1, $w2, $m1] = [$this->makeStudent(['gender' => 'female']), $this->makeStudent(['gender' => 'female']), $this->makeStudent(['gender' => 'male'])];

        $this->get(route('courses.show', $this->course))->assertSeeInOrder(['#av-male', __('registration.gender_male').':', '#av-female', __('registration.gender_female').':'], false);
        $this->actingAs($w1)->post(route('student.courses.register', $this->course), $this->paid(['trx_id' => 'WOMAN1']));
        $this->actingAs($w2)->post(route('student.courses.register', $this->course), $this->paid(['trx_id' => 'WOMAN2']));
        $this->actingAs($m1)->post(route('student.courses.register', $this->course), $this->paid(['trx_id' => 'MAN111']));

        $status = CourseEnrollmentRequest::query()->pluck('status', 'user_id');
        $this->assertSame(['pending', 'waitlisted', 'pending'], [$status[$w1->id], $status[$w2->id], $status[$m1->id]]);

        // The man's rejection frees a men's seat only: the waiting woman stays waiting.
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->post(route('admin.enrollment-requests.reject', CourseEnrollmentRequest::query()->where('user_id', $m1->id)->sole()));
        $this->assertSame('waitlisted', CourseEnrollmentRequest::query()->where('user_id', $w2->id)->value('status'));
        $this->actingAs($admin)->post(route('admin.enrollment-requests.reject', CourseEnrollmentRequest::query()->where('user_id', $w1->id)->sole()));
        $this->assertSame('pending', CourseEnrollmentRequest::query()->where('user_id', $w2->id)->value('status'));
    }

    public function test_a_transaction_id_is_refused_when_used_in_another_course_too(): void
    {
        $other = Course::factory()->create(['registration' => Course::REGISTRATION_OPEN, 'fee' => 300]);
        $this->actingAs($this->makeStudent())->post(route('student.courses.register', $this->course), $this->paid())->assertSessionHasNoErrors();
        $this->actingAs($this->makeStudent())->post(route('student.courses.register', $other), $this->paid(['amount' => '300']))->assertSessionHasErrors('trx_id');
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
            ->assertSee('ABC123XYZ')->assertSee('01722222222')->assertSee(__('registration.seats_label_all'))
            ->assertDontSee(__('enrollment.correct'));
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
            'class_ends_on' => '2027-06-30', 'group_link' => 'https://chat.whatsapp.com/x', 'eligibility' => '',
            'audience_female' => '1', 'audience_children' => '1',
            'details' => '<p><strong>পরিচালক:</strong> উস্তায</p><script>alert(1)</script><ol><li><u>নিয়ম</u></li></ol>',
        ])->assertSessionHasNoErrors();

        $course->refresh();
        $this->assertSame(['open', 500, 30, '2027-01-02', '2027-06-30', null], [$course->registration, $course->fee, $course->seats,
            $course->class_starts_on->format('Y-m-d'), $course->class_ends_on->format('Y-m-d'), $course->eligibility]);
        $this->assertTrue($course->audience_female && $course->audience_children && ! $course->audience_male);
        $this->assertSame('female', $course->onlyGender());
        $this->assertStringContainsString('<strong>পরিচালক:</strong>', $course->detailsHtml());
        $this->assertStringContainsString('<u>নিয়ম</u>', $course->detailsHtml());
        $this->assertStringNotContainsString('script', $course->details);

        // Seats for women and men apart replace the single total.
        $this->actingAs($this->makeAdmin())->put(route('admin.courses.update', $course), [
            'title' => 'নতুন কোর্স', 'registration' => 'open', 'seats' => '30', 'seats_by_gender' => '1', 'seats_female' => '20', 'seats_male' => '10',
        ])->assertSessionHasNoErrors();
        $course->refresh();
        $this->assertSame([null, 20, 10], [$course->seats, $course->seats_female, $course->seats_male]);
        $this->assertTrue($course->requiresEnrollment());

        $this->actingAs($this->makeAdmin())->put(route('admin.courses.update', $course), [
            'title' => 'নতুন কোর্স', 'registration' => 'open', 'group_link' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('group_link');
    }

    public function test_old_plain_details_still_show_as_a_numbered_list(): void
    {
        $html = $this->course->detailsHtml();
        $this->assertStringContainsString('<ol><li><strong>পরিচালক:</strong> উস্তায</li>', $html);
        $this->get(route('courses.show', $this->course))->assertOk()->assertSee('reg-details', false);

        // A number alone on its line, its text on the next (pasted from a phone notice), is still one list item.
        $this->course->update(['details' => "শুরুর কথা\n১\nপরিচালক: উস্তায\n২\nপদ্ধতি: অফলাইন\n৩\nমোট ৯টি দারস"]);
        $this->assertSame('<p>শুরুর কথা</p><ol><li><strong>পরিচালক:</strong> উস্তায</li><li><strong>পদ্ধতি:</strong> অফলাইন</li><li>মোট ৯টি দারস</li></ol>',
            $this->course->fresh()->detailsHtml());
    }

    public function test_only_the_super_admin_may_correct_a_registration_or_change_a_decision(): void
    {
        $s = $this->makeStudent(['email' => 'st@example.test']);
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid());
        $row = CourseEnrollmentRequest::query()->sole();
        $admin = $this->makeAdmin();
        $super = $this->makeSuperAdmin();

        $fix = ['phone' => '01711111111', 'payment_method' => 'nagad', 'payer_number' => '01733333333', 'trx_id' => 'fixed777', 'amount' => '700', 'paid_on' => now()->toDateString()];
        $this->actingAs($admin)->put(route('admin.enrollment-requests.correct', $row), $fix)->assertForbidden();
        $this->actingAs($super)->put(route('admin.enrollment-requests.correct', $row), $fix)->assertSessionHas('success');
        $row->refresh();
        $this->assertSame(['nagad', '01733333333', 'FIXED777'], [$row->payment_method, $row->payer_number, $row->trx_id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'enrollment.corrected']);
        $this->actingAs($super)->get(route('admin.enrollment-requests.index'))->assertSee(__('enrollment.correct'));

        // Approve, then the super admin cancels it (the student leaves the course), then approves again.
        $this->actingAs($admin)->post(route('admin.enrollment-requests.approve', $row));
        $this->assertTrue($this->course->students()->whereKey($s->id)->exists());
        $this->actingAs($admin)->post(route('admin.enrollment-requests.decision', $row), ['status' => 'rejected'])->assertForbidden();
        $this->actingAs($super)->post(route('admin.enrollment-requests.decision', $row), ['status' => 'rejected', 'note' => 'ভুলবশত'])->assertSessionHas('success');
        $this->assertFalse($this->course->students()->whereKey($s->id)->exists());
        Mail::assertSent(RegistrationMail::class, fn (RegistrationMail $m) => $m->kind === 'revoked');
        $this->actingAs($super)->post(route('admin.enrollment-requests.decision', $row), ['status' => 'approved'])->assertSessionHas('success');
        $this->assertTrue($this->course->students()->whereKey($s->id)->exists());
        $this->assertSame(CourseEnrollmentRequest::APPROVED, $row->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'enrollment.decision_changed']);
    }

    public function test_a_rejection_mails_the_student(): void
    {
        $s = $this->makeStudent(['email' => 'st@example.test']);
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid());
        $this->actingAs($this->makeAdmin())->post(route('admin.enrollment-requests.reject', CourseEnrollmentRequest::query()->sole()), ['note' => 'TrxID মেলেনি']);

        Mail::assertSent(RegistrationMail::class, fn (RegistrationMail $m) => $m->kind === 'rejected' && str_contains($m->render(), 'TrxID মেলেনি'));
    }

    public function test_the_super_admin_sets_up_payment_accounts_with_a_qr_image(): void
    {
        Storage::fake(config('filesystems.uploads_disk'));
        $data = ['kind' => 'bangla_qr', 'label' => 'বাংলা কিউআর', 'account_name' => 'TEST SHOP', 'merchant_id' => '4600000000001',
            'terminal_id' => '86000001', 'is_active' => '1', 'qr' => UploadedFile::fake()->image('qr.png', 300, 300)];

        $this->actingAs($this->makeAdmin())->get(route('admin.payment-accounts.index'))->assertForbidden();
        $this->actingAs($this->makeAdmin())->post(route('admin.payment-accounts.store'), $data)->assertForbidden();

        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->post(route('admin.payment-accounts.store'), $data)->assertRedirect(route('admin.payment-accounts.index'));
        $account = PaymentAccount::query()->sole();
        Storage::disk(config('filesystems.uploads_disk'))->assertExists($account->qr_path);
        $this->actingAs($super)->get(route('admin.payment-accounts.index'))->assertOk()->assertSee('TEST SHOP')->assertSee('4600000000001');

        // Used by a registration → switched off, never deleted.
        $this->actingAs($this->makeStudent())->post(route('student.courses.register', $this->course), $this->paid(['payment_account_id' => $account->id]))
            ->assertSessionHasNoErrors();
        $this->actingAs($super)->delete(route('admin.payment-accounts.destroy', $account))->assertSessionHas('success');
        $this->assertFalse($account->fresh()->is_active);
        // An inactive account is no longer offered.
        $this->assertTrue($this->course->paymentAccounts()->isEmpty());
    }

    public function test_the_payment_ledger_counts_only_approved_payments(): void
    {
        [$a, $b] = [$this->makeStudent(), $this->makeStudent()];
        $this->actingAs($a)->post(route('student.courses.register', $this->course), $this->paid(['trx_id' => 'PAIDONE']));
        $this->actingAs($b)->post(route('student.courses.register', $this->course), $this->paid(['trx_id' => 'WAITTWO', 'amount' => '500']));
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->post(route('admin.enrollment-requests.approve', CourseEnrollmentRequest::query()->where('user_id', $a->id)->sole()));

        $report = app(\App\Services\Courses\PaymentLedgerService::class)->report([
            'from' => now()->subDay()->toImmutable(), 'to' => now()->toImmutable(), 'course' => null, 'account' => null, 'method' => null, 'status' => 'approved',
        ]);
        $this->assertSame([700, 1, 500, 1], [$report['received'], $report['received_count'], $report['unverified'], $report['unverified_count']]);

        $this->actingAs($admin)->get(route('admin.payments.index'))->assertOk()->assertSee('PAIDONE')->assertDontSee('WAITTWO')
            ->assertSee(bn(number_format(700)));
        $this->actingAs($admin)->get(route('admin.payments.index', ['status' => 'open']))->assertOk()->assertSee('WAITTWO');
        $this->actingAs($admin)->get(route('admin.payments.index', ['status' => 'all']))->assertOk()->assertSee(__('payments.flag_underpaid'));
        $csv = $this->actingAs($admin)->get(route('admin.payments.export', ['status' => 'all']))->assertOk()->streamedContent();
        $this->assertStringContainsString('PAIDONE', $csv);
        $this->assertStringContainsString('WAITTWO', $csv);
        $this->actingAs($a)->get(route('admin.payments.index'))->assertForbidden();
    }

    public function test_courses_sharing_an_order_number_can_still_be_moved(): void
    {
        Course::factory()->count(2)->create();
        Course::query()->update(['sort_order' => 0]);
        $first = Course::query()->orderBy('id')->first();
        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->put(route('admin.courses.move', [$first, 'down']));

        $orders = Course::query()->orderBy('sort_order')->pluck('sort_order')->all();
        $this->assertSame(range(1, count($orders)), $orders);
        $this->assertSame(2, $first->fresh()->sort_order);
    }

    public function test_a_granted_scholarship_below_100_is_paid_then_approved(): void
    {
        $s = $this->makeStudent(['email' => 'sch@example.test']);
        $this->actingAs($s)->post(route('student.courses.register', $this->course), ['phone' => '01711111111', 'scholarship' => '1', 'scholarship_percent' => '90', 'message' => 'সামর্থ্য নেই']);
        $row = CourseEnrollmentRequest::query()->sole();
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.enrollment-requests.index'))->assertSee(__('enrollment.grant_percent'))->assertSee('value="90"', false);
        // The ustaz grants 80 % instead of 90 %.
        $this->actingAs($admin)->post(route('admin.enrollment-requests.approve', $row), ['scholarship_granted' => '80'])->assertSessionHas('success');
        $row->refresh();
        $this->assertSame([CourseEnrollmentRequest::PAYMENT_DUE, 80, 140], [$row->status, $row->scholarship_granted, $row->amountDue()]);
        $this->assertFalse($this->course->students()->whereKey($s->id)->exists());
        Mail::assertSent(RegistrationMail::class, fn (RegistrationMail $m) => $m->kind === 'scholarship' && str_contains($m->render(), '140'));
        // Nothing to approve until the student pays.
        $this->actingAs($admin)->post(route('admin.enrollment-requests.approve', $row))->assertSessionHas('error');

        $this->actingAs($s)->get(route('courses.register', $this->course))->assertOk()->assertSee(__('registration.pay_title'))->assertSee(bn('140'));
        $this->actingAs($s)->post(route('student.courses.pay', $this->course), [])->assertSessionHasErrors(['trx_id', 'amount']);
        $this->actingAs($s)->post(route('student.courses.pay', $this->course), $this->paid(['amount' => '140', 'trx_id' => 'REST140']))->assertSessionHasNoErrors();
        $row->refresh();
        $this->assertSame([CourseEnrollmentRequest::PENDING, 'REST140', 140, 80], [$row->status, $row->trx_id, $row->amount, $row->scholarship_granted]);
        $this->assertFalse($row->isUnderpaid());

        $this->actingAs($admin)->post(route('admin.enrollment-requests.approve', $row))->assertSessionHas('success');
        $this->assertSame(CourseEnrollmentRequest::APPROVED, $row->fresh()->status);
        $this->assertTrue($this->course->students()->whereKey($s->id)->exists());
        Mail::assertSent(RegistrationMail::class, fn (RegistrationMail $m) => $m->kind === 'approved' && str_contains($m->render(), '80%'));
    }

    public function test_a_full_scholarship_enrols_at_once(): void
    {
        $s = $this->makeStudent();
        $this->actingAs($s)->post(route('student.courses.register', $this->course), ['phone' => '01711111111', 'scholarship' => '1', 'scholarship_percent' => '60', 'message' => 'x']);
        $row = CourseEnrollmentRequest::query()->sole();
        $this->actingAs($this->makeAdmin())->post(route('admin.enrollment-requests.approve', $row), ['scholarship_granted' => '100']);
        $this->assertSame([CourseEnrollmentRequest::APPROVED, 100], [$row->fresh()->status, $row->fresh()->scholarship_granted]);
        $this->assertTrue($this->course->students()->whereKey($s->id)->exists());
    }

    public function test_the_same_brand_shows_one_badge_and_the_qr_opens_in_a_popup(): void
    {
        $bk = PaymentAccount::query()->create(['kind' => 'bkash', 'label' => 'বিকাশ (সেন্ড মানি)', 'number' => '01800000000', 'qr_path' => 'payments/x.png', 'is_active' => true]);
        $s = $this->makeStudent();
        $this->actingAs($s)->get(route('courses.register', $this->course))->assertOk()
            ->assertSee('x-teleport="body"', false)->assertDontSee('target="_blank" rel="noopener" class="group shrink-0', false);
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid(['payment_account_id' => $bk->id]));
        $html = $this->actingAs($this->makeAdmin())->get(route('admin.enrollment-requests.index'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'images/payments/bkash.webp'));
    }

    public function test_several_payment_accounts_show_as_buttons_with_one_card_at_a_time(): void
    {
        $qr = PaymentAccount::query()->create(['kind' => 'bangla_qr', 'label' => 'বাংলা কিউআর', 'merchant_id' => '4600000000001', 'is_active' => true, 'sort_order' => 1]);
        $rk = PaymentAccount::query()->create(['kind' => 'rocket', 'label' => 'রকেট', 'number' => '01900000000', 'is_active' => true, 'sort_order' => 2]);

        $html = $this->actingAs($this->makeStudent())->get(route('courses.register', $this->course))->assertOk()->getContent();
        $this->assertStringContainsString('role="radiogroup"', $html);
        $this->assertStringContainsString('x-show="method !== \'cash\' && account == '.$qr->id.'"', $html);
        $this->assertStringContainsString('x-show="method !== \'cash\' && account == '.$rk->id.'"', $html);
        // Cash / offline is a choice in step 1 too.
        $this->assertStringContainsString(__('registration.method_cash'), $html);
        $this->assertStringContainsString('images/payments/rocket.webp', $html);
        // The first one is chosen at first.
        $this->assertMatchesRegularExpression('/value="'.$qr->id.'"[^>]*x-model="account"[^>]*\n?\s*checked/', $html);
    }

    public function test_cash_paid_to_the_ustaz_needs_only_the_receipt_number_amount_and_date(): void
    {
        $qr = PaymentAccount::query()->create(['kind' => 'bangla_qr', 'label' => 'বাংলা কিউআর', 'is_active' => true]);
        $s = $this->makeStudent(['email' => 'cash@example.test']);
        $this->actingAs($s)->get(route('courses.register', $this->course))->assertOk()
            ->assertSee(__('registration.method_cash'))->assertSee(__('registration.receipt_no'));

        $cash = ['phone' => '01711111111', 'payment_method' => 'cash', 'amount' => '700', 'paid_on' => now()->toDateString()];
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $cash)->assertSessionHasErrors('trx_id');
        // No account, no sender number needed; Bengali digits are fine.
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $cash + ['trx_id' => '১২৩৪'])->assertSessionHasNoErrors();

        $r = CourseEnrollmentRequest::query()->sole();
        $this->assertSame(['cash', '1234', null, null, 700], [$r->payment_method, $r->trx_id, $r->payer_number, $r->payment_account_id, $r->amount]);
        $this->assertSame(__('registration.receipt_no'), $r->refLabel());

        // The same receipt number cannot be used twice; a transaction id with the same text is a different series.
        $this->actingAs($this->makeStudent())->post(route('student.courses.register', $this->course), $cash + ['trx_id' => '1234'])
            ->assertSessionHasErrors('trx_id');

        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.enrollment-requests.index'))->assertSee(__('registration.receipt_no'))->assertSee('1234');
        $this->actingAs($admin)->post(route('admin.enrollment-requests.approve', $r));
        Mail::assertSent(RegistrationMail::class, fn (RegistrationMail $m) => $m->kind === 'approved' && str_contains($m->render(), 'রসিদ নম্বর'));
        $this->actingAs($admin)->get(route('admin.payments.index'))->assertOk()->assertSee('1234')->assertSee(__('registration.method_cash'));
        $this->assertNotNull($qr);
    }

    public function test_a_channel_not_in_the_list_is_named(): void
    {
        $s = $this->makeStudent();
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid(['payment_method' => 'other']))
            ->assertSessionHasErrors('payment_via');
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid(['payment_method' => 'other', 'payment_via' => 'SureCash']))
            ->assertSessionHasNoErrors();
        $r = CourseEnrollmentRequest::query()->sole();
        $this->assertSame(['other', 'SureCash'], [$r->payment_method, $r->payment_via]);
        $this->assertSame(__('registration.method_other').' (SureCash)', $r->methodLabel());
        $this->actingAs($this->makeAdmin())->get(route('admin.enrollment-requests.index'))->assertSee('SureCash');
    }

    public function test_a_bank_app_payment_names_the_bank(): void
    {
        $s = $this->makeStudent();
        $this->actingAs($s)->get(route('courses.register', $this->course))->assertSee(__('registration.bank_name'));
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid(['payment_method' => 'bank']))
            ->assertSessionHasErrors(['payment_via' => __('registration.bank_required')]);
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid(['payment_method' => 'bank', 'payment_via' => 'ডাচ্-বাংলা ব্যাংক']))
            ->assertSessionHasNoErrors();
        $r = CourseEnrollmentRequest::query()->sole();
        $this->assertSame(__('registration.method_bank').' (ডাচ্-বাংলা ব্যাংক)', $r->methodLabel());
        $this->actingAs($this->makeAdmin())->get(route('admin.payments.index', ['status' => 'all']))->assertSee('ডাচ্-বাংলা ব্যাংক');
    }

    public function test_the_super_admin_fills_in_online_or_offline_for_older_registrations(): void
    {
        // Registered before the course asked online / offline (owner 2026-12-25).
        $s = $this->makeStudent(['email' => 'st@example.test']);
        $this->actingAs($s)->post(route('student.courses.register', $this->course), $this->paid());
        $row = CourseEnrollmentRequest::query()->sole();
        $this->actingAs($this->makeAdmin())->post(route('admin.enrollment-requests.approve', $row));
        $this->assertNull($row->fresh()->attendanceMode());
        $this->course->update(['attendance_choice' => true]);
        $super = $this->makeSuperAdmin();

        $this->actingAs($super)->get(route('admin.enrollment-requests.index', ['status' => 'approved']))
            ->assertOk()->assertSee('name="attendance"', false)->assertSee(__('enrollment.cancel'));

        $keep = ['phone' => $row->phone, 'payment_method' => $row->payment_method, 'payer_number' => $row->payer_number,
            'trx_id' => $row->trx_id, 'amount' => $row->amount, 'paid_on' => $row->paid_on?->toDateString()];
        $this->actingAs($super)->put(route('admin.enrollment-requests.correct', $row), $keep + ['attendance' => 'online'])->assertSessionHas('success');
        $this->assertSame('online', $row->fresh()->attendance_granted);
        $this->assertSame('online', $this->course->students()->whereKey($s->id)->first()->pivot->attendance);
        $this->assertDatabaseMissing('app_notifications', ['user_id' => $s->id, 'subject_type' => 'course_attendance']);   // filled in quietly
        // The correction's own log entry shows the class mode, before and after (owner 2026-12-27).
        $log = \App\Models\AuditLog::query()->where('action', 'enrollment.corrected')->latest('id')->first();
        $this->assertSame([null, 'online'], [$log->before['class_mode'], $log->after['class_mode']]);

        // Blank leaves it; a change of a set mode tells the student.
        $this->actingAs($super)->put(route('admin.enrollment-requests.correct', $row), $keep + ['attendance' => ''])->assertSessionHas('success');
        $this->assertSame('online', $row->fresh()->attendance_granted);
        $log = \App\Models\AuditLog::query()->where('action', 'enrollment.corrected')->latest('id')->first();
        $this->assertSame(['online', 'online'], [$log->before['class_mode'], $log->after['class_mode']]);
        $this->actingAs($super)->put(route('admin.enrollment-requests.correct', $row), $keep + ['attendance' => 'offline'])->assertSessionHas('success');
        $log = \App\Models\AuditLog::query()->where('action', 'enrollment.corrected')->latest('id')->first();
        $this->assertSame(['online', 'offline'], [$log->before['class_mode'], $log->after['class_mode']]);
        $this->assertSame('offline', $this->course->students()->whereKey($s->id)->first()->pivot->attendance);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $s->id, 'subject_type' => 'course_attendance']);

        $this->actingAs($super)->put(route('admin.enrollment-requests.correct', $row), $keep + ['attendance' => 'hybrid'])->assertSessionHasErrors('attendance');
    }
}
