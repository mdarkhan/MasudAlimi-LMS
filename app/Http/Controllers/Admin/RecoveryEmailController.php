<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailCode;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\EmailCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * A staff member's password-recovery address (owner 2026-12-21). Staff sign in with a login name kept in users.email,
 * so "forgot password" had nowhere to send the code. The address is saved only when the 6-digit code mailed to it is
 * typed back (same EmailCodeService as everywhere: 10 min, 5 tries, 60 s between sends), so a typo can never lock
 * anyone out. Audited (the address itself is not a secret).
 */
class RecoveryEmailController extends Controller
{
    private const SESSION = 'recovery_email_verify';

    public function __construct(private readonly EmailCodeService $codes, private readonly AuditLogger $audit) {}

    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['recovery_email' => ['required', 'email:rfc', 'max:190']]);
        $email = mb_strtolower(trim($data['recovery_email']));

        $taken = User::query()->whereKeyNot($user->getKey())
            ->where(fn ($q) => $q->whereRaw('LOWER(email) = ?', [$email])->orWhereRaw('LOWER(recovery_email) = ?', [$email]))->exists();
        if ($taken) {
            return $this->back()->withErrors(['recovery_email' => __('admin.recovery_taken')])->withInput();
        }
        if (($wait = $this->codes->cooldown(EmailCode::VERIFY, $email)) > 0) {
            return $this->back()->withErrors(['recovery_email' => __('admin.recovery_wait', ['s' => bn($wait)])])->withInput();
        }

        try {
            $this->codes->issue(EmailCode::VERIFY, $email, $user->name, $user->getKey());
        } catch (\Throwable $e) {
            Log::warning('Recovery email code could not be sent', ['user_id' => $user->getKey(), 'error' => $e::class]);

            return $this->back()->withErrors(['recovery_email' => __('admin.recovery_send_failed')])->withInput();
        }

        $request->session()->put(self::SESSION, $email);

        return $this->back()->with('success', __('admin.recovery_sent', ['email' => $email]));
    }

    public function verify(Request $request): RedirectResponse
    {
        $email = $request->session()->get(self::SESSION);
        if (! is_string($email)) {
            return $this->back()->withErrors(['recovery_code' => __('admin.recovery_expired')]);
        }
        $data = $request->validate(['recovery_code' => ['required', 'string', 'max:12']]);

        $result = $this->codes->verify(EmailCode::VERIFY, $email, $data['recovery_code']);
        if ($result !== 'ok') {
            if ($result === 'expired') {
                $request->session()->forget(self::SESSION);
            }

            return $this->back()->withErrors(['recovery_code' => __('admin.recovery_'.($result === 'wrong' ? 'wrong' : 'expired'))]);
        }

        $user = $request->user();
        $before = $user->recovery_email;
        $user->forceFill(['recovery_email' => $email])->save();
        $request->session()->forget(self::SESSION);
        $this->audit->log('account.recovery_email_set', $user, ['recovery_email' => $before], ['recovery_email' => $email], $user);

        return $this->back()->with('success', __('admin.recovery_done'));
    }

    public function remove(Request $request): RedirectResponse
    {
        $user = $request->user();
        $before = $user->recovery_email;
        $user->forceFill(['recovery_email' => null])->save();
        $request->session()->forget(self::SESSION);
        $this->audit->log('account.recovery_email_removed', $user, ['recovery_email' => $before], null, $user);

        return $this->back()->with('success', __('admin.recovery_removed'));
    }

    private function back(): RedirectResponse
    {
        return redirect()->to(route('admin.account.edit').'#recovery-email');
    }
}
