<?php

namespace Tests\Feature\Auth;

use App\Mail\AccountMail;
use App\Mail\OneTimeCode;
use App\Models\EmailCode;
use App\Models\User;
use App\Services\Auth\EmailCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SelfSignupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seedRoles();
    }

    /** @return array<string, string> */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'মোঃ আব্দুল্লাহ',
            'name_en' => 'Md Abdullah',
            'guardian_name' => 'মোঃ আব্দুর রহমান',
            'guardian_name_en' => 'Md Abdur Rahman',
            'gender' => 'male',
            'email' => 'Abdullah@Example.com',
            'phone' => '০১৭১২-৩৪৫৬৭৮',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ], $overrides);
    }

    private function sentCode(): string
    {
        $code = null;
        Mail::assertSent(OneTimeCode::class, function (OneTimeCode $m) use (&$code) {
            $code = $m->code;

            return true;
        });

        return $code;
    }

    public function test_full_email_sign_up_creates_an_active_student_with_the_next_roll(): void
    {
        $this->makeStudent(['roll' => '81']);

        $this->post(route('register.store'), $this->form())->assertRedirect(route('register.verify'));
        $this->assertDatabaseMissing('users', ['email' => 'abdullah@example.com']);   // nothing stored before the code
        Mail::assertSent(OneTimeCode::class, fn ($m) => $m->hasTo('abdullah@example.com') && $m->purpose === EmailCode::SIGNUP);

        $this->get(route('register.verify'))->assertOk()->assertSee('abdullah@example.com');
        $this->post(route('register.verify.check'), ['code' => $this->sentCode()])
            ->assertRedirect(route('student.dashboard'))->assertSessionHas('signup_welcome', '82');

        $user = User::query()->where('email', 'abdullah@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('82', $user->roll);
        $this->assertTrue($user->isStudent());
        $this->assertTrue($user->isActive());
        $this->assertSame('Md Abdullah', $user->name_en);
        $this->assertSame('মোঃ আব্দুর রহমান', $user->guardian_name);
        $this->assertSame('01712345678', $user->phone);
        $this->assertSame(User::SIGNUP_EMAIL, $user->signup_method);
        $this->assertSame(User::ACCESS_ENROLLMENT, $user->course_access);
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse($user->force_password_change);
        $this->assertTrue(Hash::check('secret123', $user->password));
        Mail::assertSent(AccountMail::class, fn ($m) => $m->hasTo('abdullah@example.com') && ($m->facts['রোল নম্বর'] ?? null) === '82');
        $this->assertDatabaseHas('audit_logs', ['action' => 'student.self_registered', 'auditable_id' => $user->id]);

        // Both ways in work afterwards.
        auth()->logout();
        $this->post(route('login.store'), ['identifier' => '৮২', 'password' => 'secret123'])->assertRedirect(route('student.dashboard'));
        auth()->logout();
        $this->post(route('login.store'), ['identifier' => 'abdullah@example.com', 'password' => 'secret123'])->assertRedirect(route('student.dashboard'));
    }

    public function test_staff_are_told_by_bell_and_email(): void
    {
        $admin = $this->makeAdmin();
        $this->post(route('register.store'), $this->form());
        $this->post(route('register.verify.check'), ['code' => $this->sentCode()]);

        $this->assertDatabaseHas('app_notifications', ['user_id' => $admin->id, 'type' => 'student_signup']);
        Mail::assertSent(AccountMail::class, fn ($m) => $m->hasTo('hello@masudalimi.com'));
    }

    public function test_a_wrong_code_creates_nothing(): void
    {
        $this->post(route('register.store'), $this->form());
        $right = $this->sentCode();

        $this->post(route('register.verify.check'), ['code' => $right === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->assertDatabaseMissing('users', ['email' => 'abdullah@example.com']);
        $this->assertGuest();
    }

    public function test_an_existing_email_gets_a_notice_not_a_code_and_the_page_looks_the_same(): void
    {
        $this->makeStudent(['email' => 'abdullah@example.com']);

        $this->post(route('register.store'), $this->form())->assertRedirect(route('register.verify'));
        Mail::assertNotSent(OneTimeCode::class);
        Mail::assertSent(AccountMail::class, fn ($m) => $m->hasTo('abdullah@example.com') && str_contains($m->headline, 'আগে থেকেই'));
        $this->assertSame(1, User::query()->where('email', 'abdullah@example.com')->count());
    }

    public function test_validation_requires_bengali_and_english_names_phone_and_email(): void
    {
        $this->post(route('register.store'), $this->form([
            'name' => 'Abdullah', 'name_en' => 'আব্দুল্লাহ', 'guardian_name' => '', 'guardian_name_en' => '',
            'phone' => '123', 'email' => 'not-an-email',
        ]))->assertSessionHasErrors(['name', 'name_en', 'guardian_name', 'guardian_name_en', 'phone', 'email']);

        $this->post(route('register.store'), $this->form(['password_confirmation' => 'other']))->assertSessionHasErrors('password');
        $this->post(route('register.store'), $this->form(['website' => 'http://spam']))->assertSessionHasErrors('website');
        Mail::assertNothingSent();
    }

    public function test_resend_waits_a_minute(): void
    {
        $this->post(route('register.store'), $this->form());
        $this->post(route('register.resend'))->assertSessionHasErrors('code');
        Mail::assertSentCount(1);

        $this->travel(61)->seconds();
        $this->post(route('register.resend'))->assertSessionHas('status');
        Mail::assertSentCount(2);
    }

    public function test_only_the_latest_code_works(): void
    {
        $this->post(route('register.store'), $this->form());
        $first = $this->sentCode();
        $this->travel(61)->seconds();
        $this->post(route('register.resend'));

        $codes = [];
        Mail::assertSent(OneTimeCode::class, function ($m) use (&$codes) {
            $codes[] = $m->code;

            return true;
        });
        $latest = end($codes);

        if ($first !== $latest) {
            $this->post(route('register.verify.check'), ['code' => $first])->assertSessionHasErrors('code');
        }
        $this->post(route('register.verify.check'), ['code' => $latest])->assertRedirect(route('student.dashboard'));
    }

    public function test_two_sign_ups_get_different_rolls(): void
    {
        $this->post(route('register.store'), $this->form());
        $this->post(route('register.verify.check'), ['code' => $this->sentCode()]);
        auth()->logout();
        $this->flushSession();
        Mail::fake();

        $this->post(route('register.store'), $this->form(['email' => 'second@example.com']));
        $this->post(route('register.verify.check'), ['code' => $this->sentCode()]);

        $rolls = User::query()->whereIn('email', ['abdullah@example.com', 'second@example.com'])->pluck('roll')->all();
        $this->assertCount(2, array_unique($rolls));
    }

    public function test_the_verify_page_without_a_pending_sign_up_goes_back(): void
    {
        $this->get(route('register.verify'))->assertRedirect(route('register'));
        $this->post(route('register.verify.check'), ['code' => '123456'])->assertRedirect(route('register'));
    }

    public function test_pages_render_and_login_links_to_sign_up(): void
    {
        $this->get(route('register'))->assertOk()->assertSee(__('signup.title'));
        $this->get(route('login'))->assertOk()->assertSee(route('register'));
    }

    public function test_admin_can_still_create_a_student_without_an_email(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->post(route('admin.students.store'), [
            'roll' => '500', 'name' => 'ইমেইল ছাড়া', 'name_en' => 'No Email', 'guardian_name' => 'অভিভাবক', 'gender' => 'female',
            'password_mode' => 'generate',
        ])->assertSessionHasNoErrors();

        $student = User::query()->where('roll', '500')->firstOrFail();
        $this->assertNull($student->email);
        $this->assertSame('No Email', $student->name_en);
        $this->assertSame(User::ACCESS_OPEN, $student->course_access);
        $this->assertNull($student->signup_method);
    }

    public function test_a_failed_send_does_not_start_the_resend_wait(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('smtp down'));
        $this->post(route('register.store'), $this->form())->assertSessionHasErrors('email');
        $this->assertSame(0, EmailCode::query()->count());
        $this->assertSame(0, app(EmailCodeService::class)->cooldown(EmailCode::SIGNUP, 'abdullah@example.com'));
    }

    public function test_the_privacy_page_is_public_and_linked(): void
    {
        $this->get(route('privacy'))->assertOk()->assertSee(__('privacy.heading'))->assertSee('hello@masudalimi.com');
        $this->get(route('register'))->assertSee(route('privacy'));
        $this->get(route('sitemap'))->assertSee(route('privacy'));
    }
}
