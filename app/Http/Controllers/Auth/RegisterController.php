<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\StudentSignupRequest;
use App\Mail\AccountMail;
use App\Models\EmailCode;
use App\Models\User;
use App\Services\Auth\EmailCodeService;
use App\Services\Auth\StudentRegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

/**
 * Student self sign-up by email. Nothing is written to `users` until the 6-digit code mailed to the
 * address is typed back: the details wait in the session (password already hashed). If the address
 * already has an account, that inbox gets a "you already have an account" mail instead of a code,
 * and the visitor sees the very same "code sent" page — the form never reveals who is registered.
 */
class RegisterController extends Controller
{
    public const SESSION = 'signup.pending';

    public function __construct(
        private readonly EmailCodeService $codes,
        private readonly StudentRegistrationService $registration,
    ) {}

    public function create(Request $request): View
    {
        return view('auth.register', [
            'pending' => $request->session()->get(self::SESSION, []),
            'googleEnabled' => GoogleAuthController::enabled(),
        ]);
    }

    public function store(StudentSignupRequest $request): RedirectResponse
    {
        $data = $request->safe()->except(['password', 'password_confirmation', 'website']);
        $email = mb_strtolower(trim($data['email']));
        $data['email'] = $email;

        $wait = $this->codes->cooldown(EmailCode::SIGNUP, $email);
        if ($wait > 0) {
            return back()->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['email' => __('signup.wait', ['seconds' => bn($wait)])]);
        }

        $request->session()->put(self::SESSION, $data + [
            'password_hash' => Hash::make($request->input('password')),
        ]);

        if (! $this->send($data)) {
            return back()->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['email' => __('signup.mail_failed')]);
        }

        return redirect()->route('register.verify');
    }

    public function verifyForm(Request $request): View|RedirectResponse
    {
        $pending = $request->session()->get(self::SESSION);
        if (! is_array($pending)) {
            return redirect()->route('register');
        }

        return view('auth.register-verify', [
            'email' => $pending['email'],
            'cooldown' => $this->codes->cooldown(EmailCode::SIGNUP, $pending['email']),
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);
        $pending = $request->session()->get(self::SESSION);
        if (! is_array($pending)) {
            return redirect()->route('register');
        }

        $result = $this->codes->verify(EmailCode::SIGNUP, $pending['email'], $request->input('code'));
        if ($result !== 'ok') {
            return back()->withErrors(['code' => __($result === 'wrong' ? 'signup.code_wrong' : 'signup.code_expired')]);
        }

        // The address was free when the code went out; it may not be now.
        if (User::query()->where('email', $pending['email'])->exists()) {
            $request->session()->forget(self::SESSION);

            return redirect()->route('login')->withErrors(['identifier' => __('signup.already_registered')]);
        }

        $student = $this->registration->register($pending, User::SIGNUP_EMAIL);

        $request->session()->forget(self::SESSION);
        Auth::login($student);
        $request->session()->regenerate();
        $student->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('student.dashboard'))->with('signup_welcome', $student->roll);
    }

    public function resend(Request $request): RedirectResponse
    {
        $pending = $request->session()->get(self::SESSION);
        if (! is_array($pending)) {
            return redirect()->route('register');
        }

        $wait = $this->codes->cooldown(EmailCode::SIGNUP, $pending['email']);
        if ($wait > 0) {
            return back()->withErrors(['code' => __('signup.wait', ['seconds' => bn($wait)])]);
        }

        return $this->send($pending)
            ? back()->with('status', __('signup.code_resent'))
            : back()->withErrors(['code' => __('signup.mail_failed')]);
    }

    /** Mail a code — or, for an address that already has an account, a "please sign in" note. */
    private function send(array $data): bool
    {
        try {
            if (User::query()->where('email', $data['email'])->exists()) {
                // Still counts toward the resend cooldown, exactly like a real code would.
                EmailCode::query()->create([
                    'purpose' => EmailCode::SIGNUP, 'email' => $data['email'], 'code_hash' => Hash::make(bin2hex(random_bytes(16))),
                    'expires_at' => now()->addMinutes(EmailCodeService::TTL_MINUTES), 'consumed_at' => now(),
                ]);
                Mail::to($data['email'])->send(new AccountMail(
                    mailSubject: 'এই ইমেইলে আগে থেকেই অ্যাকাউন্ট আছে · মাসউদ আলিমী',
                    headline: 'আপনার অ্যাকাউন্ট আগে থেকেই আছে',
                    recipientName: $data['name'],
                    lines: [
                        'কেউ (সম্ভবত আপনি) এই ইমেইল দিয়ে নতুন অ্যাকাউন্ট খোলার চেষ্টা করেছেন। কিন্তু এই ইমেইলে মাসউদ আলিমী-তে আগে থেকেই একটি অ্যাকাউন্ট আছে, তাই নতুন অ্যাকাউন্ট খোলা হয়নি।',
                        'রোল নম্বর বা এই ইমেইল দিয়ে লগইন করুন। পাসওয়ার্ড মনে না থাকলে লগইন পেজের "পাসওয়ার্ড ভুলে গেছেন?" ব্যবহার করুন।',
                    ],
                    buttonUrl: route('login'),
                    buttonLabel: 'লগইন করুন',
                    footnote: 'আপনি এই চেষ্টা না করে থাকলে কিছু করার দরকার নেই; আপনার অ্যাকাউন্ট নিরাপদ আছে।',
                ));

                return true;
            }

            $this->codes->issue(EmailCode::SIGNUP, $data['email'], $data['name']);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Sign-up mail could not be sent', ['error' => $e::class]);

            return false;
        }
    }
}
