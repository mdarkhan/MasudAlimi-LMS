<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * One login screen for both audiences. An identifier containing "@" is treated as
 * a staff email; anything else is a student roll (Bengali or Latin digits, via
 * User::normaliseRoll).
 *
 * Credentials are verified before any account-status message is shown, so a
 * suspended-account notice never leaks the existence of an account to someone who
 * does not already know its password.
 */
class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    // Rolls are short sequential numbers, so a per-identifier limit alone lets one IP
    // cycle through every roll looking for a weak password. This is a second ceiling on how
    // many DIFFERENT accounts one IP may be failing at once — the enumeration signature.
    //
    // It counts distinct accounts that are STILL failing, not raw attempts, and an account
    // is forgiven the moment its owner logs in (see forgiveIpFailure). So a school lab where
    // thirty students each mistype once and then get in never accumulates anything, while a
    // script cycling through rolls never succeeds and hits the ceiling. (A raw per-IP attempt
    // count locked out whole shared networks.) The ledger is per-IP and only its owner's own
    // success can clear an entry, so one attacker's success cannot wipe the others' failures.
    private const MAX_FAILING_ACCOUNTS_PER_IP = 40;

    private const IP_WINDOW_SECONDS = 600;

    public function show(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string'],
        ]);

        $this->ensureNotRateLimited($request, $data['identifier']);

        $user = $this->resolveUser($data['identifier']);

        // Constant-ish work whether or not the user exists: still run a hash check
        // against a dummy so timing does not trivially reveal account existence.
        $passwordOk = $user
            ? Hash::check($data['password'], $user->password)
            : Hash::check($data['password'], '$2y$12$'.str_repeat('x', 53));

        if (! $user || ! $passwordOk) {
            RateLimiter::hit($this->throttleKey($request, $data['identifier']));
            $this->recordIpFailure($request, $data['identifier']);

            throw ValidationException::withMessages([
                'identifier' => 'রোল/ইমেইল অথবা পাসওয়ার্ড সঠিক নয়।',
            ]);
        }

        // Credentials are right, so this person is not guessing: forgive their earlier typos
        // on this IP (before the status check — a suspended account's owner is not an attacker).
        $this->forgiveIpFailure($request, $data['identifier']);

        // Credentials verified — now it is safe to explain a blocked account.
        if (! $user->isActive()) {
            $message = $user->status === User::STATUS_SUSPENDED
                ? 'আপনার অ্যাকাউন্টটি সাময়িকভাবে স্থগিত রয়েছে। অনুগ্রহ করে কর্তৃপক্ষের সাথে যোগাযোগ করুন।'
                : 'আপনার অ্যাকাউন্টটি বন্ধ রয়েছে। অনুগ্রহ করে কর্তৃপক্ষের সাথে যোগাযোগ করুন।';

            throw ValidationException::withMessages(['identifier' => $message]);
        }

        RateLimiter::clear($this->throttleKey($request, $data['identifier']));

        // Two-step login (optional, staff): password is right, now ask for the authenticator code before signing in.
        if (\App\Support\Features::on('two_factor') && app(\App\Services\Auth\TwoFactorService::class)->enabled($user)) {
            $request->session()->regenerate();
            $request->session()->put('two_factor', ['user' => $user->getKey(), 'remember' => $request->boolean('remember'), 'at' => time()]);

            return redirect()->route('two-factor.challenge');
        }

        Auth::login($user, remember: $request->boolean('remember'));
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        app(\App\Services\Tracking\Tracking::class)->later('login', ['method' => 'password']);

        return redirect()->intended($this->homeFor($user));
    }

    public function destroy(Request $request): RedirectResponse
    {
        // Staff inside a student's panel: "log out" there means going back to their own account.
        if (\App\Services\Students\StudentActing::active()) {
            return app(\App\Http\Controllers\Admin\StudentActingController::class)->stop($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function resolveUser(string $identifier): ?User
    {
        $trimmed = trim($identifier);

        // Matches staff email or username directly (e.g. 'admin' or email addresses)
        $user = User::query()->where('email', $trimmed)->first();
        if ($user) {
            return $user;
        }

        // Otherwise resolve student roll (handles Bengali digits and Latin digits)
        $roll = User::normaliseRoll($trimmed);

        return $roll !== null ? User::query()->where('roll', $roll)->first() : null;
    }

    private function homeFor(User $user): string
    {
        return $user->isAdmin() ? route('admin.dashboard') : route('student.dashboard');
    }

    private function ensureNotRateLimited(Request $request, string $identifier): void
    {
        $ledger = $this->ipLedger($request);
        if (count($ledger['accounts']) >= self::MAX_FAILING_ACCOUNTS_PER_IP) {
            $seconds = max(1, $ledger['since'] + self::IP_WINDOW_SECONDS - time());

            throw ValidationException::withMessages([
                'identifier' => "অনেকবার চেষ্টা করা হয়েছে। অনুগ্রহ করে {$seconds} সেকেন্ড পর আবার চেষ্টা করুন।",
            ]);
        }

        if (! RateLimiter::tooManyAttempts($this->throttleKey($request, $identifier), self::MAX_ATTEMPTS)) {
            return;
        }

        $seconds = RateLimiter::availableIn($this->throttleKey($request, $identifier));

        throw ValidationException::withMessages([
            'identifier' => "অনেকবার চেষ্টা করা হয়েছে। অনুগ্রহ করে {$seconds} সেকেন্ড পর আবার চেষ্টা করুন।",
        ]);
    }

    private function ipLedgerKey(Request $request): string
    {
        return 'login-ip-failing:'.$request->ip();
    }

    /** @return array{since: int, accounts: array<string, true>} */
    private function ipLedger(Request $request): array
    {
        $ledger = Cache::get($this->ipLedgerKey($request));

        return is_array($ledger) && ($ledger['since'] ?? 0) + self::IP_WINDOW_SECONDS > time()
            ? $ledger
            : ['since' => time(), 'accounts' => []];
    }

    private function recordIpFailure(Request $request, string $identifier): void
    {
        $ledger = $this->ipLedger($request);
        $ledger['accounts'][$this->canonicalIdentifier($identifier)] = true;

        Cache::put($this->ipLedgerKey($request), $ledger, max(1, $ledger['since'] + self::IP_WINDOW_SECONDS - time()));
    }

    private function forgiveIpFailure(Request $request, string $identifier): void
    {
        $ledger = $this->ipLedger($request);
        unset($ledger['accounts'][$this->canonicalIdentifier($identifier)]);

        $ledger['accounts'] === []
            ? Cache::forget($this->ipLedgerKey($request))
            : Cache::put($this->ipLedgerKey($request), $ledger, max(1, $ledger['since'] + self::IP_WINDOW_SECONDS - time()));
    }

    /**
     * Canonicalise the identifier BEFORE building the throttle key so a single
     * account shares one bucket regardless of representation: "১০১" and "101" both
     * normalise to the same roll, and "Boss@Example.test " to the same email. Without
     * this, one account would get separate throttle buckets per spelling.
     */
    private function throttleKey(Request $request, string $identifier): string
    {
        return 'login:'.$this->canonicalIdentifier($identifier).'|'.$request->ip();
    }

    private function canonicalIdentifier(string $identifier): string
    {
        $trimmed = trim($identifier);

        if (str_contains($trimmed, '@') || mb_strtolower($trimmed) === 'admin') {
            return mb_strtolower($trimmed);
        }

        return User::normaliseRoll($trimmed) ?? $trimmed;
    }
}
