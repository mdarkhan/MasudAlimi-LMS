<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\TestCase;

class GoogleSignupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seedRoles();
        config(['services.google.client_id' => 'test-id', 'services.google.client_secret' => 'test-secret']);
    }

    private function googleReturns(string $id, string $email, bool $verified = true, string $name = 'Md Hasan'): void
    {
        $user = (new GoogleUser)->setRaw(['email_verified' => $verified])->map([
            'id' => $id, 'email' => $email, 'name' => $name,
        ]);
        Socialite::shouldReceive('driver->user')->andReturn($user);
    }

    public function test_the_button_is_hidden_until_configured(): void
    {
        config(['services.google.client_id' => null]);
        $this->get(route('login'))->assertDontSee(__('auth.continue_google'));
        $this->get(route('auth.google'))->assertNotFound();

        config(['services.google.client_id' => 'test-id']);
        $this->get(route('login'))->assertSee(__('auth.continue_google'));
    }

    public function test_a_new_google_user_completes_the_form_and_gets_an_account(): void
    {
        $this->googleReturns('g-1', 'Hasan@Gmail.com');

        $this->get(route('auth.google.callback'))->assertRedirect(route('register.google.form'));
        $this->get(route('register.google.form'))->assertOk()->assertSee('hasan@gmail.com')->assertSee('Md Hasan');

        $this->post(route('register.google.store'), [
            'name' => 'মোঃ হাসান', 'name_en' => 'Md Hasan', 'guardian_name' => 'মোঃ করিম', 'guardian_name_en' => 'Md Karim', 'gender' => 'male',
            'phone' => '01812345678',
        ])->assertRedirect(route('student.dashboard'));

        $user = User::query()->where('email', 'hasan@gmail.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('g-1', $user->google_id);
        $this->assertSame(User::SIGNUP_GOOGLE, $user->signup_method);
        $this->assertSame(User::ACCESS_ENROLLMENT, $user->course_access);
        $this->assertNotNull($user->roll);
    }

    public function test_a_known_google_account_signs_straight_in(): void
    {
        $student = $this->makeStudent(['email' => 'old@gmail.com']);
        $student->forceFill(['google_id' => 'g-2'])->save();
        $this->googleReturns('g-2', 'old@gmail.com');

        $this->get(route('auth.google.callback'))->assertRedirect(route('student.dashboard'));
        $this->assertAuthenticatedAs($student);
    }

    public function test_an_existing_student_with_that_email_is_linked(): void
    {
        $student = $this->makeStudent(['email' => 'kid@gmail.com']);
        $this->googleReturns('g-3', 'kid@gmail.com');

        $this->get(route('auth.google.callback'))->assertRedirect(route('student.dashboard'));
        $this->assertAuthenticatedAs($student);
        $this->assertSame('g-3', $student->fresh()->google_id);
        $this->assertSame(User::ACCESS_OPEN, $student->fresh()->course_access);   // existing students keep everything open
    }

    public function test_staff_cannot_use_google(): void
    {
        $this->makeAdmin(['email' => 'boss@gmail.com']);
        $this->googleReturns('g-4', 'boss@gmail.com');

        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('identifier');
        $this->assertGuest();
    }

    public function test_unverified_email_and_a_different_linked_google_account_are_refused(): void
    {
        $this->googleReturns('g-5', 'x@gmail.com', verified: false);
        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('identifier');

        $student = $this->makeStudent(['email' => 'y@gmail.com']);
        $student->forceFill(['google_id' => 'g-original'])->save();
        \Mockery::close();
        $this->googleReturns('g-other', 'y@gmail.com');
        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('identifier');
        $this->assertGuest();
    }

    public function test_a_suspended_student_is_refused(): void
    {
        $student = $this->makeStudent(['email' => 'sus@gmail.com', 'status' => User::STATUS_SUSPENDED]);
        $this->googleReturns('g-6', 'sus@gmail.com');

        $this->get(route('auth.google.callback'))->assertRedirect(route('login'))->assertSessionHasErrors('identifier');
        $this->assertGuest();
    }
}
