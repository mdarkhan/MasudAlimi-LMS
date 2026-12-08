<?php

namespace Tests\Feature;

use App\Mail\AccountMail;
use App\Services\Auth\NewDeviceAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Staff sign-in from a browser never seen before → "was this you?" email + bell. */
class NewDeviceAlertTest extends TestCase
{
    use RefreshDatabase;

    private function login(string $email, array $cookies = [])
    {
        $response = $this->withCookies($cookies)->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 Chrome/131.0 Safari/537.36')
            ->post(route('login.store'), ['identifier' => $email, 'password' => 'secret-pass-1']);
        $this->post(route('logout'));
        $this->defaultCookies = [];   // each login is its own browser unless a cookie is passed

        return $response;
    }

    public function test_a_new_browser_alerts_a_known_one_does_not(): void
    {
        Mail::fake();
        $admin = $this->makeAdmin(['email' => 'staff@example.test', 'password' => Hash::make('secret-pass-1')]);
        $cookie = NewDeviceAlertService::COOKIE.'_'.$admin->id;

        // First browser ever: recorded silently.
        $first = $this->login('staff@example.test');
        $token = $first->getCookie($cookie)?->getValue();
        $this->assertNotNull($token);
        Mail::assertNothingSent();

        // Same browser again: nothing.
        $this->login('staff@example.test', [$cookie => $token]);
        Mail::assertNothingSent();

        // Another browser (no cookie): email + bell.
        $this->login('staff@example.test');
        Mail::assertSent(AccountMail::class, fn ($m) => $m->hasTo('staff@example.test') && ($m->facts['ডিভাইস'] ?? '') === 'Chrome · Windows');
        $this->assertSame(1, DB::table('app_notifications')->where('user_id', $admin->id)->where('type', 'new_device')->count());
        $this->assertSame(2, DB::table('known_devices')->where('user_id', $admin->id)->count());
        $this->assertNotSame($token, DB::table('known_devices')->value('token_hash'));   // only the hash is stored
    }

    public function test_students_are_never_checked(): void
    {
        Mail::fake();
        $student = $this->makeStudent(['email' => 'student@example.test', 'password' => Hash::make('secret-pass-1')]);

        $this->login('student@example.test');
        $this->login('student@example.test');

        Mail::assertNothingSent();
        $this->assertSame(0, DB::table('known_devices')->count());
    }
}
