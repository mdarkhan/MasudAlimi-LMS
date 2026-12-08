<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Step two of an optional two-step login: the code from the authenticator app (or a recovery code). */
class TwoFactorChallengeController extends Controller
{
    private const MAX_SECONDS = 600;

    public function show(Request $request): View|RedirectResponse
    {
        return $this->pending($request) ? view('auth.two-factor') : redirect()->route('login');
    }

    public function store(Request $request, TwoFactorService $twoFactor, AuditLogger $audit): RedirectResponse
    {
        $user = $this->pending($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['identifier' => __('two_factor.expired')]);
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        if (! $twoFactor->verifyLogin($user, $data['code'])) {
            $audit->log('login.two_factor_failed', $user);

            return back()->withErrors(['code' => __('two_factor.wrong_code')]);
        }

        $remember = (bool) $request->session()->get('two_factor.remember');
        $request->session()->forget('two_factor');
        Auth::login($user, remember: $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended($user->isAdmin() ? route('admin.dashboard') : route('student.dashboard'));
    }

    private function pending(Request $request): ?User
    {
        $p = $request->session()->get('two_factor');
        if (! is_array($p) || time() - (int) ($p['at'] ?? 0) > self::MAX_SECONDS) {
            $request->session()->forget('two_factor');

            return null;
        }
        $user = User::query()->find($p['user'] ?? 0);

        return $user && $user->isActive() ? $user : null;
    }
}
