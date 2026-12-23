<?php

namespace Tests\Feature\Admin;

use App\Mail\OneTimeCode;
use App\Mail\RegistrationMail;
use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\MailTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Owner 2026-12-21: the super admin edits the registration mails' wording (admin → ইমেইল টেমপ্লেট), and staff — who
 * sign in with a login name — set a verified recovery email so "forgot password" can reach them.
 */
class MailTemplatesAndRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function sentCode(): string
    {
        $code = null;
        Mail::assertSent(OneTimeCode::class, function (OneTimeCode $m) use (&$code) {
            $code = $m->code;

            return true;
        });

        return (string) $code;
    }

    public function test_only_the_super_admin_sees_and_edits_the_templates(): void
    {
        $this->actingAs($this->makeAdmin())->get(route('admin.mail-templates.index'))->assertForbidden();
        $this->actingAs($this->makeAdmin())->put(route('admin.mail-templates.update', 'registration.approved'), [
            'subject' => 'x', 'headline' => 'x', 'body' => 'x',
        ])->assertForbidden();

        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->get(route('admin.mail-templates.index'))->assertOk()
            ->assertSee('রেজিস্ট্রেশন সম্পন্ন — পেমেন্ট রসিদ')->assertSee('srcdoc=', false)->assertSee('{course}');
        $this->actingAs($super)->put(route('admin.mail-templates.update', 'registration.unknown'), ['subject' => 'x', 'headline' => 'x', 'body' => 'x'])
            ->assertNotFound();
    }

    public function test_a_refused_save_opens_only_its_own_editor_with_what_was_typed(): void
    {
        $super = $this->makeSuperAdmin();
        $html = $this->actingAs($super)->followingRedirects()->from(route('admin.mail-templates.index'))
            ->put(route('admin.mail-templates.update', 'registration.approved'), [
                'template' => 'registration.approved', 'subject' => 'আমার নতুন বিষয়', 'headline' => 'x', 'body' => '',
            ])->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'আমার নতুন বিষয়'));
        $this->assertSame(1, substr_count($html, '{ open: true, preview:'));
    }

    public function test_saved_wording_is_used_by_the_next_mail_and_can_be_reset(): void
    {
        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->put(route('admin.mail-templates.update', 'registration.approved'), [
            'subject' => 'স্বাগতম {name} — {course}',
            'headline' => 'অভিনন্দন, {name}!',
            'body' => "\"{course}\" কোর্সে আপনি ভর্তি হয়েছেন। <b>নিরাপদ</b>\n\n{payment_note}\n\nরোল {roll}",
            'button' => 'দারস শুরু করুন',
        ])->assertSessionHas('success');

        $course = Course::factory()->create(['title' => 'পরীক্ষার কোর্স', 'registration' => Course::REGISTRATION_OPEN, 'fee' => 500]);
        $student = $this->makeStudent(['name' => 'আয়েশা', 'roll' => '77', 'email' => 'a@example.test']);
        $row = CourseEnrollmentRequest::query()->create([
            'user_id' => $student->id, 'course_id' => $course->id, 'status' => CourseEnrollmentRequest::APPROVED,
            'payment_method' => 'bkash', 'payer_number' => '01700000000', 'trx_id' => 'TRX12345', 'amount' => 500,
            'paid_on' => now()->toDateString(), 'course_fee' => 500, 'decided_at' => now(),
        ])->load('student', 'course', 'account');

        $mail = new RegistrationMail($row, 'approved');
        $this->assertSame('স্বাগতম আয়েশা — পরীক্ষার কোর্স', $mail->envelope()->subject);
        $html = $mail->render();
        $this->assertStringContainsString('অভিনন্দন, আয়েশা!', $html);
        $this->assertStringContainsString('রোল 77', $html);
        $this->assertStringContainsString('রসিদ হিসেবে সংরক্ষণ করুন', $html);   // {payment_note} filled
        $this->assertStringContainsString('দারস শুরু করুন', $html);
        $this->assertStringNotContainsString('<b>নিরাপদ</b>', $html);          // always escaped
        $this->assertStringContainsString('TRX12345', $html);                   // the tables stay automatic

        $this->actingAs($super)->delete(route('admin.mail-templates.reset', 'registration.approved'))->assertSessionHas('success');
        $this->assertSame(0, MailTemplate::query()->count());
        $this->assertSame('অভিনন্দন! রেজিস্ট্রেশন সম্পন্ন — পরীক্ষার কোর্স', (new RegistrationMail($row, 'approved'))->envelope()->subject);
        $this->assertDatabaseHas('audit_logs', ['action' => 'mail_template.updated']);
    }

    public function test_a_staff_member_sets_a_verified_recovery_email_and_recovers_the_password_by_login_name(): void
    {
        $super = $this->makeSuperAdmin(['email' => 'superadmin', 'password' => Hash::make('old-password-1')]);
        $this->assertNull($super->resetAddress());

        $this->actingAs($super)->get(route('admin.account.edit'))->assertOk()->assertSee(__('admin.recovery_title'))->assertSee(__('admin.recovery_missing'));
        $this->actingAs($super)->post(route('admin.account.recovery.send'), ['recovery_email' => 'Owner@Example.com'])->assertSessionHas('success');
        $this->assertNull($super->fresh()->recovery_email);   // nothing saved before the code
        $this->actingAs($super)->post(route('admin.account.recovery.verify'), ['recovery_code' => '000000'])->assertSessionHasErrors('recovery_code');
        $this->actingAs($super)->post(route('admin.account.recovery.verify'), ['recovery_code' => $this->sentCode()])->assertSessionHas('success');
        $this->assertSame('owner@example.com', $super->fresh()->recovery_email);
        $this->assertSame('superadmin', $super->fresh()->email);   // the login name is untouched

        // Forgot password with the login name: the code goes to the recovery address.
        auth()->logout();
        $this->post(route('password.email'), ['identifier' => 'superadmin'])->assertRedirect(route('password.reset'));
        Mail::assertSent(OneTimeCode::class, fn (OneTimeCode $m) => $m->hasTo('owner@example.com') && $m->purpose === \App\Models\EmailCode::RESET);
        $this->post(route('password.reset.verify'), ['code' => $this->sentCode()])->assertRedirect(route('password.reset'));
        $this->post(route('password.update'), ['password' => 'NewStrongPass#2026', 'password_confirmation' => 'NewStrongPass#2026'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('NewStrongPass#2026', $super->fresh()->password));

        // The recovery address itself also works as the identifier (once the 60 s wait between codes has passed).
        $this->travel(2)->minutes();
        $this->post(route('password.email'), ['identifier' => 'owner@example.com']);
        Mail::assertSent(OneTimeCode::class, 3);
    }

    public function test_a_recovery_email_used_by_another_account_is_refused(): void
    {
        $this->makeStudent(['email' => 'taken@example.com']);
        $admin = $this->makeAdmin(['email' => 'adminname']);
        $this->actingAs($admin)->post(route('admin.account.recovery.send'), ['recovery_email' => 'taken@example.com'])
            ->assertSessionHasErrors('recovery_email');
        Mail::assertNotSent(OneTimeCode::class);
    }

    public function test_every_mail_is_listed_by_group_with_a_working_preview(): void
    {
        $html = $this->actingAs($this->makeSuperAdmin())->get(route('admin.mail-templates.index'))->assertOk()->getContent();
        foreach (\App\Support\MailTemplates::GROUPS as $title) {
            $this->assertStringContainsString(e($title), $html);
        }
        $this->assertSame(count(\App\Support\MailTemplates::all()), substr_count($html, 'srcdoc='));
        $this->assertStringNotContainsString(__('admin.mt_preview_failed'), $html);
    }

    public function test_an_edited_code_mail_keeps_the_code_box(): void
    {
        $this->actingAs($this->makeSuperAdmin())->put(route('admin.mail-templates.update', 'account.reset_code'), [
            'subject' => 'কোড {code} — রিসেট', 'headline' => 'নতুন পাসওয়ার্ড, {name}', 'body' => 'আপনার কোড নিচে আছে।',
            'button' => 'পাসওয়ার্ড দিন', 'footnote' => 'ছোট লেখা',
        ])->assertSessionHas('success');

        $mail = new OneTimeCode(\App\Models\EmailCode::RESET, 'আয়েশা', '654321', 10, 'https://example.test/link');
        $this->assertSame('কোড 654321 — রিসেট', $mail->envelope()->subject);
        $html = $mail->render();
        foreach (['নতুন পাসওয়ার্ড, আয়েশা', 'আপনার কোড নিচে আছে।', 'পাসওয়ার্ড দিন', 'ছোট লেখা', '654321'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
    }
}
