<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\EmailCode;
use App\Models\User;
use App\Services\Auth\EmailCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * A student adds or changes their email (owner 2026-12-08): a 6-digit code goes to the NEW address and the address
 * is saved (verified) only when the code is typed back. Same EmailCodeService as sign-up (10 min, 5 tries, 60 s
 * between sends). An address another account already uses is refused.
 */
class EmailController extends Controller
{
    private const SESSION = 'email_verify';

    public function __construct(private readonly EmailCodeService $codes) {}

    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:190']]);
        $email = mb_strtolower(trim($data['email']));

        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->whereKeyNot($user->getKey())->exists()) {
            return $this->back()->withErrors(['email' => __('email_verify.taken')])->withInput();
        }
        if (($wait = $this->codes->cooldown(EmailCode::VERIFY, $email)) > 0) {
            return $this->back()->withErrors(['email' => __('email_verify.wait', ['s' => bn($wait)])])->withInput();
        }

        try {
            $this->codes->issue(EmailCode::VERIFY, $email, $user->name, $user->getKey());
        } catch (\Throwable $e) {
            Log::warning('Email verification code could not be sent', ['user_id' => $user->getKey(), 'error' => $e::class]);

            return $this->back()->withErrors(['email' => __('email_verify.send_failed')])->withInput();
        }
        $request->session()->put(self::SESSION, $email);

        return $this->back()->with('success', __('email_verify.sent', ['email' => $email]));
    }

    public function verify(Request $request): RedirectResponse
    {
        $email = $request->session()->get(self::SESSION);
        if (! is_string($email)) {
            return $this->back()->withErrors(['code' => __('email_verify.expired')]);
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);

        $result = $this->codes->verify(EmailCode::VERIFY, $email, $data['code']);
        if ($result !== 'ok') {
            if ($result === 'expired') {
                $request->session()->forget(self::SESSION);
            }

            return $this->back()->withErrors(['code' => __('email_verify.'.($result === 'wrong' ? 'wrong' : 'expired'))]);
        }

        $user = $request->user();
        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->whereKeyNot($user->getKey())->exists()) {
            $request->session()->forget(self::SESSION);

            return $this->back()->withErrors(['email' => __('email_verify.taken')]);
        }
        $user->forceFill(['email' => $email, 'email_verified_at' => now(), 'notify_by_email' => true])->save();
        $request->session()->forget(self::SESSION);

        return $this->back()->with('success', __('email_verify.done'));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION);

        return $this->back();
    }

    private function back(): RedirectResponse
    {
        return redirect()->to(url()->previous().'#email-card');
    }
}
