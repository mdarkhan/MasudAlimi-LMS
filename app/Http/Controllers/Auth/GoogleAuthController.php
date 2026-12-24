<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\StudentSignupRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\StudentRegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Laravel\Socialite\Facades\Socialite;

/**
 * "Continue with Google" for STUDENTS. Google proves the address, so no code is mailed:
 *  - a known Google account signs straight in;
 *  - a student whose email matches is linked to that Google account and signed in;
 *  - a staff email is refused (staff sign in with their password, never through Google);
 *  - anyone else completes a short form (names, guardian, phone) and gets an account.
 * Hidden entirely until GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET are set.
 */
class GoogleAuthController extends Controller
{
    public const SESSION = 'signup.google';

    public function __construct(
        private readonly StudentRegistrationService $registration,
        private readonly AuditLogger $audit,
    ) {}

    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function redirect(): RedirectResponse
    {
        abort_unless(self::enabled(), 404);

        return Socialite::driver('google')->scopes(['openid', 'email', 'profile'])->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless(self::enabled(), 404);

        try {
            $google = Socialite::driver('google')->user();
        } catch (\Throwable $e) {
            Log::info('Google sign-in was cancelled or failed', ['error' => $e::class]);

            return redirect()->route('login')->withErrors(['identifier' => __('signup.google_failed')]);
        }

        $email = mb_strtolower(trim((string) $google->getEmail()));
        $verified = (bool) ($google->user['email_verified'] ?? $google->user['verified_email'] ?? false);
        if ($email === '' || ! $verified) {
            return redirect()->route('login')->withErrors(['identifier' => __('signup.google_unverified')]);
        }

        $user = User::query()->where('google_id', (string) $google->getId())->first()
            ?? User::query()->where('email', $email)->first();

        if ($user !== null) {
            return $this->signIn($request, $user, (string) $google->getId());
        }

        $request->session()->put(self::SESSION, [
            'google_id' => (string) $google->getId(),
            'email' => $email,
            'name' => (string) $google->getName(),
        ]);

        return redirect()->route('register.google.form');
    }

    public function form(Request $request): View|RedirectResponse
    {
        $pending = $request->session()->get(self::SESSION);
        if (! is_array($pending)) {
            return redirect()->route('register');
        }

        return view('auth.register-google', ['pending' => $pending]);
    }

    public function store(StudentSignupRequest $request): RedirectResponse
    {
        $pending = $request->session()->get(self::SESSION);
        if (! is_array($pending)) {
            return redirect()->route('register');
        }

        // Taken while the form was open (another tab, or an admin added the address).
        $existing = User::query()->where('google_id', $pending['google_id'])->orWhere('email', $pending['email'])->first();
        if ($existing !== null) {
            $request->session()->forget(self::SESSION);

            return $this->signIn($request, $existing, $pending['google_id']);
        }

        $student = $this->registration->register(
            $request->safe()->only(['name', 'name_en', 'guardian_name', 'guardian_name_en', 'gender', 'phone']) + ['email' => $pending['email']],
            User::SIGNUP_GOOGLE,
            $pending['google_id'],
        );

        $request->session()->forget(self::SESSION);
        Auth::login($student);
        $request->session()->regenerate();
        $student->forceFill(['last_login_at' => now()])->save();

        app(\App\Services\Tracking\Tracking::class)->later('sign_up', ['method' => 'google']);

        return redirect()->intended(route('student.dashboard'))->with('signup_welcome', $student->roll);
    }

    private function signIn(Request $request, User $user, string $googleId): RedirectResponse
    {
        if (! $user->isStudent() || $user->isAdmin()) {
            return redirect()->route('login')->withErrors(['identifier' => __('signup.google_staff')]);
        }

        // A different Google account already claimed this student: never silently swap it.
        if ($user->google_id !== null && $user->google_id !== $googleId) {
            return redirect()->route('login')->withErrors(['identifier' => __('signup.google_other')]);
        }

        // Same messages as the password login (the person has proven who they are).
        if (! $user->isActive()) {
            return redirect()->route('login')->withErrors(['identifier' => $user->status === User::STATUS_SUSPENDED
                ? 'আপনার অ্যাকাউন্টটি সাময়িকভাবে স্থগিত রয়েছে। অনুগ্রহ করে কর্তৃপক্ষের সাথে যোগাযোগ করুন।'
                : 'আপনার অ্যাকাউন্টটি বন্ধ রয়েছে। অনুগ্রহ করে কর্তৃপক্ষের সাথে যোগাযোগ করুন।']);
        }

        if ($user->google_id === null) {
            $user->forceFill(['google_id' => $googleId, 'email_verified_at' => $user->email_verified_at ?? now()])->save();
            $this->audit->log('student.google_linked', $user, null, ['google' => true], $user);
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        app(\App\Services\Tracking\Tracking::class)->later('login', ['method' => 'google']);

        return redirect()->intended(route('student.dashboard'));
    }
}
