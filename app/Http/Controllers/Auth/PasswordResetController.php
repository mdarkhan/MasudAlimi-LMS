<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\EmailCode;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\EmailCodeService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Self-service password reset with a 6-digit code mailed to the address ALREADY on the account
 * (never to an address typed into this form). The visitor sees the same "if an account with an
 * email exists, a code was sent" page whether or not the account exists, has an email, or is
 * suspended, so the form cannot be used to probe for accounts. The session only remembers which
 * account (if any) the code was for; a wrong or missing code is reported identically.
 */
class PasswordResetController extends Controller
{
    private const SESSION = 'password.reset';

    public function __construct(private readonly EmailCodeService $codes) {}

    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function sendCode(Request $request): RedirectResponse
    {
        $data = $request->validate(['identifier' => ['required', 'string', 'max:190']]);

        $key = 'password-reset:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return back()->withErrors(['identifier' => __('auth.reset_throttled', ['seconds' => RateLimiter::availableIn($key)])]);
        }
        RateLimiter::hit($key, 3600);

        $user = $this->resolveUser($data['identifier']);
        $eligible = $user && $user->isActive() && filled($user->resetAddress());

        $request->session()->put(self::SESSION, ['user_id' => $eligible ? $user->id : null]);

        if ($eligible && $this->codes->cooldown(EmailCode::RESET, $user->resetAddress()) === 0) {
            try {
                $this->codes->issue(EmailCode::RESET, $user->resetAddress(), $user->name, $user->id);
            } catch (\Throwable $e) {
                // Never tell the visitor (that would confirm the account); never log the address.
                Log::warning('Password reset code could not be sent', ['user_id' => $user->id, 'error' => $e::class]);
            }
        }

        return redirect()->route('password.reset')->with('status', __('auth.reset_code_sent'));
    }

    /**
     * The one-click link from the reset mail (signed route, so the id/code pair cannot be forged or
     * outlive the code). A still-valid code arms the session for its account with the code already
     * known, so the form only asks for the new password. The code is consumed only when the new
     * password is saved; a dead link sends the visitor to ask for a fresh code.
     */
    public function link(Request $request, EmailCode $emailCode): RedirectResponse
    {
        $code = (string) $request->query('token');
        $account = $emailCode->user_id ? User::query()->find($emailCode->user_id) : null;

        if (! $account || ! $account->isActive() || ! filled($account->resetAddress())
            || $account->resetAddress() !== $emailCode->email
            || ! $this->codes->peek($emailCode, EmailCode::RESET, $code)) {
            return redirect()->route('password.request')->withErrors(['identifier' => __('auth.reset_link_dead')]);
        }

        $request->session()->put(self::SESSION, ['user_id' => $account->id, 'code' => $code]);

        return redirect()->route('password.reset');
    }

    /** How long the link in an admin-reset mail stays usable. */
    public const TEMP_LINK_HOURS = 48;

    /**
     * The "set a new password" link mailed with an admin-issued temporary password. It is bound to the
     * CURRENT password hash, so it dies the moment the password changes (used, reset again, or changed
     * by hand) — single-use without storing anything — and it expires after TEMP_LINK_HOURS.
     */
    public static function tempLinkFor(User $user): string
    {
        return URL::temporarySignedRoute('password.reset.temp', now()->addHours(self::TEMP_LINK_HOURS), [
            'user' => $user->getKey(),
            'v' => self::fingerprint($user),
        ]);
    }

    private static function fingerprint(User $user): string
    {
        return substr(hash_hmac('sha256', (string) $user->getAuthPassword(), (string) config('app.key')), 0, 32);
    }

    private static function tempLinkStillValid(?User $user, ?string $v): bool
    {
        return $user !== null && $user->isActive() && $user->force_password_change
            && is_string($v) && hash_equals(self::fingerprint($user), $v);
    }

    public function tempLink(Request $request, User $user): RedirectResponse
    {
        $v = (string) $request->query('v');
        if (! self::tempLinkStillValid($user, $v)) {
            return redirect()->route('login')->withErrors(['identifier' => __('auth.temp_link_dead')]);
        }

        $request->session()->put(self::SESSION, ['user_id' => $user->id, 'temp' => $v]);

        return redirect()->route('password.reset');
    }

    /**
     * Two steps on one page: first only the 6-digit code; once that code has been checked (typed here, or
     * known from a mail link), only the new password + confirmation.
     */
    public function form(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has(self::SESSION)) {
            return redirect()->route('password.request');
        }

        $state = (array) $request->session()->get(self::SESSION);

        return view('auth.reset-password', [
            'verified' => filled($state['code'] ?? null) || filled($state['temp'] ?? null),
            'typed' => (bool) ($state['typed'] ?? false),
        ]);
    }

    /**
     * Step 1: check the typed code. A wrong guess counts toward the code's limit, a right one is NOT
     * used up yet (EmailCodeService::check) — it is remembered in the session and consumed only when
     * the new password is saved. Unknown / no-email accounts get the same "wrong code" answer.
     */
    public function verifyCode(Request $request): RedirectResponse
    {
        $state = $request->session()->get(self::SESSION);
        if (! is_array($state)) {
            return redirect()->route('password.request');
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $account = $state['user_id'] ? User::query()->find($state['user_id']) : null;

        $result = ($account && $account->isActive() && filled($account->resetAddress()))
            ? $this->codes->check(EmailCode::RESET, $account->resetAddress(), $data['code'])
            : 'wrong';

        if ($result !== 'ok') {
            return back()->withErrors(['code' => __($result === 'expired' ? 'auth.reset_code_expired' : 'auth.reset_code_wrong')]);
        }

        $request->session()->put(self::SESSION, ['user_id' => $account->id, 'code' => $data['code'], 'typed' => true]);

        return redirect()->route('password.reset');
    }

    public function reset(Request $request, AuditLogger $audit): RedirectResponse
    {
        $state = $request->session()->get(self::SESSION);
        if (! is_array($state)) {
            return redirect()->route('password.request');
        }

        $account = $state['user_id'] ? User::query()->find($state['user_id']) : null;

        // Step 2 needs a code already checked in step 1 (or known from a mail link / the admin-reset link).
        $viaTemp = filled($state['temp'] ?? null);
        $code = (string) ($state['code'] ?? '');
        if (! $viaTemp && $code === '') {
            return redirect()->route('password.reset');
        }
        $request->validate([
            'password' => ['required', 'confirmed', $account?->passwordRule() ?? Password::min(6)],
        ]);

        if ($viaTemp) {
            $result = self::tempLinkStillValid($account, $state['temp']) ? 'ok' : 'expired';
        } else {
            $result = ($account && $account->isActive() && filled($account->resetAddress()))
                ? $this->codes->verify(EmailCode::RESET, $account->resetAddress(), $code)
                : 'wrong';
        }

        if ($result !== 'ok') {
            if ($viaTemp) {
                $request->session()->forget(self::SESSION);

                return redirect()->route('login')->withErrors(['identifier' => __('auth.temp_link_dead')]);
            }
            if ($state['typed'] ?? false) {
                // the checked code died meanwhile (expired or replaced) — back to step 1 for this account
                $request->session()->put(self::SESSION, ['user_id' => $state['user_id']]);

                return redirect()->route('password.reset')->withErrors(['code' => __('auth.reset_code_expired')]);
            }
            // the linked code died meanwhile (used, expired or replaced) — start over
            $request->session()->forget(self::SESSION);

            return redirect()->route('password.request')->withErrors(['identifier' => __('auth.reset_link_dead')]);
        }

        DB::transaction(function () use ($account, $request, $audit, $viaTemp) {
            $account->forceFill(['password' => $request->input('password'), 'force_password_change' => false])->save();
            $account->rotateRememberToken();
            DB::table('sessions')->where('user_id', $account->id)->delete();   // signed-in copies of the old password die
            $audit->log($viaTemp ? 'password.set_from_admin_reset_link' : 'password.reset_by_email', $account, actor: $account);
        });
        event(new PasswordReset($account));

        $request->session()->forget(self::SESSION);

        return redirect()->route('login')->with('success', __('auth.reset_done'));
    }

    private function resolveUser(string $identifier): ?User
    {
        $identifier = trim($identifier);

        if (str_contains($identifier, '@')) {
            $email = mb_strtolower($identifier);

            return User::query()->whereRaw('LOWER(email) = ?', [$email])->first()
                ?? User::query()->whereRaw('LOWER(recovery_email) = ?', [$email])->first();
        }

        // A staff login name (users.email without "@", e.g. "superadmin"), as on the login screen; else a student roll.
        return User::query()->where('email', $identifier)->whereDoesntHave('roles', fn ($q) => $q->where('name', \App\Models\Role::STUDENT))->first()
            ?? User::query()->where('roll', User::normaliseRoll($identifier))->first();
    }
}
