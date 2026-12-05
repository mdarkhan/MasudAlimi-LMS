<?php

namespace Tests\Feature\Auth;

use App\Mail\OneTimeCode;
use App\Models\EmailCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Self-service password reset with a 6-digit code mailed to the account's own address. */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
    }

    private function studentWithEmail(string $email = 'kid@example.com'): User
    {
        $s = $this->makeStudent();
        $s->forceFill(['email' => $email])->save();

        return $s->fresh();
    }

    /** Ask for a code and return it from the mail that would have been sent (null if none). */
    private function requestCode(string $identifier): ?string
    {
        $this->post(route('password.email'), ['identifier' => $identifier])
            ->assertRedirect(route('password.reset'))->assertSessionHas('status');

        $code = null;
        Mail::assertSent(OneTimeCode::class, function (OneTimeCode $m) use (&$code) {
            $code = $m->code;

            return true;
        });

        return $code;
    }

    /** Step 1 (check the code) then, only if that passed, step 2 (the new password). */
    private function submit(string $code, string $password = 'নতুনপাস১২৩'): TestResponse
    {
        $checked = $this->post(route('password.reset.verify'), ['code' => $code]);
        if (session()->has('errors')) {
            return $checked;
        }
        $checked->assertRedirect(route('password.reset'));

        return $this->post(route('password.update'), ['password' => $password, 'password_confirmation' => $password]);
    }

    public function test_the_code_is_checked_first_and_only_then_the_new_password_is_asked(): void
    {
        $s = $this->studentWithEmail();
        $code = $this->requestCode($s->roll);
        $wrong = $code === '111111' ? '222222' : '111111';

        // step 1 shows only the code box
        $this->get(route('password.reset'))->assertOk()
            ->assertSee('name="code"', false)->assertDontSee('name="password"', false);

        // a password posted before the code was checked is never accepted
        $this->post(route('password.update'), ['code' => $code, 'password' => 'skipped12', 'password_confirmation' => 'skipped12'])
            ->assertRedirect(route('password.reset'));
        $this->assertFalse(Hash::check('skipped12', $s->fresh()->password));

        // a wrong code stays on step 1
        $this->post(route('password.reset.verify'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->get(route('password.reset'))->assertDontSee('name="password"', false);

        // the right code opens step 2 (password + confirmation only), without using the code up yet
        $this->post(route('password.reset.verify'), ['code' => $code])->assertRedirect(route('password.reset'));
        $this->get(route('password.reset'))->assertOk()->assertSee(__('auth.reset_code_ok'))
            ->assertSee('name="password"', false)->assertSee('name="password_confirmation"', false)
            ->assertDontSee('name="code"', false);
        $this->assertNull(EmailCode::query()->latest('id')->first()->consumed_at);

        // mismatched confirmation is refused and step 2 stays open
        $this->post(route('password.update'), ['password' => 'newpass12', 'password_confirmation' => 'other123'])
            ->assertSessionHasErrors('password');

        // saved → code used up, back to login to sign in again
        $this->post(route('password.update'), ['password' => 'newpass12', 'password_confirmation' => 'newpass12'])
            ->assertRedirect(route('login'))->assertSessionHas('success', __('auth.reset_done'));
        $this->assertTrue(Hash::check('newpass12', $s->fresh()->password));
        $this->assertNotNull(EmailCode::query()->latest('id')->first()->consumed_at);
    }

    public function test_a_checked_code_that_expires_before_saving_goes_back_to_step_one(): void
    {
        $s = $this->studentWithEmail();
        $code = $this->requestCode($s->roll);
        $this->post(route('password.reset.verify'), ['code' => $code])->assertRedirect(route('password.reset'));

        $this->travel(11)->minutes();
        $this->post(route('password.update'), ['password' => 'late1234', 'password_confirmation' => 'late1234'])
            ->assertRedirect(route('password.reset'))->assertSessionHasErrors('code');
        $this->assertFalse(Hash::check('late1234', $s->fresh()->password));
        $this->get(route('password.reset'))->assertSee('name="code"', false);
    }

    public function test_a_student_gets_a_code_by_roll_and_can_reset(): void
    {
        $s = $this->studentWithEmail();
        $code = $this->requestCode($s->roll);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        Mail::assertSent(OneTimeCode::class, fn ($m) => $m->hasTo('kid@example.com') && $m->purpose === EmailCode::RESET);

        $this->get(route('password.reset'))->assertOk();
        $this->submit($code)->assertRedirect(route('login'))->assertSessionHas('success');

        $this->assertTrue(Hash::check('নতুনপাস১২৩', $s->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'password.reset_by_email', 'auditable_id' => $s->id]);
    }

    public function test_the_code_works_by_email_too_and_bengali_digits_are_accepted(): void
    {
        $s = $this->studentWithEmail('Mixed@Example.com');
        $code = $this->requestCode('mixed@example.com');

        $bn = strtr($code, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
        $this->submit($bn, 'secret12')->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('secret12', $s->fresh()->password));
    }

    public function test_the_code_is_single_use(): void
    {
        $s = $this->studentWithEmail();
        $code = $this->requestCode($s->roll);
        $this->submit($code, 'first-pass')->assertRedirect(route('login'));

        // A second try with the same code (session gone → back to the start; re-armed session → refused).
        $this->post(route('password.email'), ['identifier' => $s->roll]);
        $this->submit($code, 'second-pass')->assertSessionHasErrors('code');
        $this->assertTrue(Hash::check('first-pass', $s->fresh()->password));
    }

    public function test_wrong_codes_are_counted_and_the_code_dies_after_five(): void
    {
        $s = $this->studentWithEmail();
        $code = $this->requestCode($s->roll);
        $wrong = $code === '111111' ? '222222' : '111111';

        for ($i = 0; $i < 5; $i++) {
            $this->submit($wrong)->assertSessionHasErrors('code');
        }
        // Even the right code is now refused.
        $this->submit($code)->assertSessionHasErrors('code');
        $this->assertFalse(Hash::check('নতুনপাস১২৩', $s->fresh()->password));
    }

    public function test_an_expired_code_is_refused(): void
    {
        $s = $this->studentWithEmail();
        $code = $this->requestCode($s->roll);
        $this->travel(11)->minutes();

        $this->submit($code)->assertSessionHasErrors('code');
        $this->assertFalse(Hash::check('নতুনপাস১২৩', $s->fresh()->password));
    }

    public function test_unknown_no_email_and_suspended_accounts_get_the_same_answer_and_no_mail(): void
    {
        $noEmail = $this->makeStudent();
        $noEmail->forceFill(['email' => null])->save();
        $suspended = $this->studentWithEmail('sus@example.com');
        $suspended->forceFill(['status' => User::STATUS_SUSPENDED])->save();
        $this->withoutMiddleware(ThrottleRequests::class);

        foreach (['99999', $noEmail->roll, $suspended->roll, 'nobody@example.com'] as $id) {
            $this->post(route('password.email'), ['identifier' => $id])
                ->assertRedirect(route('password.reset'))->assertSessionHas('status', __('auth.reset_code_sent'));
            $this->submit('123456')->assertSessionHasErrors('code');
        }

        Mail::assertNothingSent();
    }

    public function test_a_code_is_never_sent_to_an_address_supplied_in_the_form(): void
    {
        $s = $this->studentWithEmail('real@example.com');
        $this->post(route('password.email'), ['identifier' => 'attacker@example.com']);
        Mail::assertNothingSent();

        $this->requestCode($s->roll);
        Mail::assertSent(OneTimeCode::class, fn ($m) => $m->hasTo('real@example.com') && ! $m->hasTo('attacker@example.com'));
    }

    public function test_reset_drops_existing_sessions_and_remember_tokens(): void
    {
        $s = $this->studentWithEmail();
        $s->forceFill(['remember_token' => 'old-token'])->save();
        DB::table('sessions')->insert(['id' => 'live-sess', 'user_id' => $s->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'x', 'payload' => 'x', 'last_activity' => time()]);

        $this->submit($this->requestCode($s->roll))->assertRedirect(route('login'));

        $this->assertDatabaseMissing('sessions', ['id' => 'live-sess']);
        $this->assertNotSame('old-token', $s->fresh()->remember_token);
    }

    public function test_staff_must_meet_the_stronger_password_rule(): void
    {
        $admin = $this->makeAdmin();
        $admin->forceFill(['email' => 'boss@example.com'])->save();
        $code = $this->requestCode('boss@example.com');

        $this->submit($code, 'short1')->assertSessionHasErrors('password');
        $this->submit($code, 'LongEnough123')->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('LongEnough123', $admin->fresh()->password));
    }

    public function test_resend_is_rate_limited_per_address(): void
    {
        $s = $this->studentWithEmail();
        $this->requestCode($s->roll);
        $this->post(route('password.email'), ['identifier' => $s->roll]);

        Mail::assertSentCount(1);   // the second request inside a minute sends nothing new
        $this->travel(61)->seconds();
        $this->post(route('password.email'), ['identifier' => $s->roll]);
        Mail::assertSentCount(2);
    }

    public function test_reset_page_without_a_request_goes_back_to_the_start(): void
    {
        $this->get(route('password.reset'))->assertRedirect(route('password.request'));
    }

    /** The reset link that went out in the mail. */
    private function sentLink(): string
    {
        $link = null;
        Mail::assertSent(OneTimeCode::class, function (OneTimeCode $m) use (&$link) {
            $link = $m->link;

            return true;
        });

        return $link;
    }

    public function test_the_mail_link_opens_the_form_with_the_code_filled_in(): void
    {
        $s = $this->studentWithEmail();
        $this->requestCode($s->roll);
        $link = $this->sentLink();
        $this->assertNotNull($link);
        $this->flushSession();   // e.g. opened on the phone, not where the code was asked for

        $this->get($link)->assertRedirect(route('password.reset'));
        $this->get(route('password.reset'))->assertOk()->assertSee(__('auth.reset_link_ok'))->assertDontSee('name="code"', false);

        $this->post(route('password.update'), ['password' => 'linkpass1', 'password_confirmation' => 'linkpass1'])
            ->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('linkpass1', $s->fresh()->password));

        // used once — the same link is now dead
        $this->get($link)->assertRedirect(route('password.request'))->assertSessionHasErrors('identifier');
    }

    public function test_a_tampered_or_expired_link_is_refused(): void
    {
        $s = $this->studentWithEmail();
        $code = $this->requestCode($s->roll);
        $link = $this->sentLink();
        $this->flushSession();

        $other = $code === '111111' ? '222222' : '111111';
        $this->get(str_replace('token='.$code, 'token='.$other, $link))->assertForbidden();   // signature breaks

        $this->travel(11)->minutes();
        $this->get($link)->assertForbidden();
        $this->assertFalse(Hash::check('linkpass1', $s->fresh()->password));
    }

    public function test_a_replaced_code_kills_the_old_link(): void
    {
        $s = $this->studentWithEmail();
        $this->requestCode($s->roll);
        $first = $this->sentLink();

        $this->travel(61)->seconds();
        $this->post(route('password.email'), ['identifier' => $s->roll]);
        $this->flushSession();

        $this->get($first)->assertRedirect(route('password.request'))->assertSessionHasErrors('identifier');
    }

    public function test_the_signup_code_mail_has_no_link(): void
    {
        $html = (new OneTimeCode(EmailCode::SIGNUP, 'নাম', '123456', 10))->render();
        $this->assertStringContainsString('123456', $html);
        $this->assertStringNotContainsString('password/reset/link', $html);
    }
}
