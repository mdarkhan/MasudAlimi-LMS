<?php

namespace Tests\Feature;

use App\Services\Auth\TwoFactorService;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Optional two-step login for staff: set up with an app code, sign in with it or a recovery code, turn it off. */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private function totp(string $secret, int $offset = 0): string
    {
        $t = app(TwoFactorService::class);

        return $t->code($secret, intdiv(time(), 30) + $offset);
    }

    public function test_the_code_matches_the_rfc_6238_reference(): void
    {
        $this->assertSame('287082', app(TwoFactorService::class)->code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1));
    }

    public function test_setup_needs_a_correct_code_and_then_login_asks_for_one(): void
    {
        $admin = $this->makeAdmin(['email' => 'a@example.test', 'password' => Hash::make('secret-pass-1')]);

        $this->actingAs($admin)->post(route('admin.two-factor.start'))->assertRedirect();
        $secret = session('two_factor_setup');
        $this->actingAs($admin)->get(route('admin.account.edit'))->assertOk()->assertSee('<svg', false);

        $this->actingAs($admin)->post(route('admin.two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertNull($admin->fresh()->two_factor_confirmed_at);

        $this->actingAs($admin)->post(route('admin.two-factor.confirm'), ['code' => $this->totp($secret)])
            ->assertSessionHas('recovery_codes');
        $admin->refresh();
        $this->assertNotNull($admin->two_factor_confirmed_at);
        $this->assertSame($secret, Crypt::decryptString($admin->two_factor_secret));
        $recovery = session('recovery_codes');
        $this->assertCount(8, $recovery);
        $this->post(route('logout'));

        // Password alone no longer signs in.
        $this->post(route('login.store'), ['identifier' => 'a@example.test', 'password' => 'secret-pass-1'])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->post(route('two-factor.verify'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post(route('two-factor.verify'), ['code' => $this->totp($secret, -1)])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
        $this->post(route('logout'));

        // A recovery code works once.
        $this->post(route('login.store'), ['identifier' => 'a@example.test', 'password' => 'secret-pass-1']);
        $this->post(route('two-factor.verify'), ['code' => substr($recovery[0], 0, 5).'-'.substr($recovery[0], 5)])->assertRedirect(route('admin.dashboard'));
        $this->post(route('logout'));
        $this->post(route('login.store'), ['identifier' => 'a@example.test', 'password' => 'secret-pass-1']);
        $this->post(route('two-factor.verify'), ['code' => $recovery[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_the_same_app_code_cannot_be_used_twice(): void
    {
        $admin = $this->makeAdmin();
        $t = app(TwoFactorService::class);
        $secret = $t->newSecret();
        $t->enable($admin, $secret);
        $code = $this->totp($secret);

        $this->assertTrue($t->verifyLogin($admin->fresh(), $code));
        $this->assertFalse($t->verifyLogin($admin->fresh(), $code));
    }

    public function test_turning_off_needs_the_password(): void
    {
        $admin = $this->makeAdmin(['password' => Hash::make('secret-pass-1')]);
        app(TwoFactorService::class)->enable($admin, app(TwoFactorService::class)->newSecret());

        $this->actingAs($admin)->delete(route('admin.two-factor.disable'), ['confirm_password' => 'wrong'])->assertSessionHasErrors('confirm_password');
        $this->assertNotNull($admin->fresh()->two_factor_confirmed_at);
        $this->actingAs($admin)->delete(route('admin.two-factor.disable'), ['confirm_password' => 'secret-pass-1'])->assertSessionHas('success');
        $this->assertNull($admin->fresh()->two_factor_confirmed_at);
    }

    public function test_with_the_feature_switched_off_login_does_not_ask(): void
    {
        $admin = $this->makeAdmin(['email' => 'b@example.test', 'password' => Hash::make('secret-pass-1')]);
        app(TwoFactorService::class)->enable($admin, app(TwoFactorService::class)->newSecret());
        app(SettingService::class)->set(['feature_two_factor' => false]);

        $this->post(route('login.store'), ['identifier' => 'b@example.test', 'password' => 'secret-pass-1'])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }
}
