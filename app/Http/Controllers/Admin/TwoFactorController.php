<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * A staff member turns two-step login on or off for their OWN account (optional, recommended). The new secret waits
 * in the session until one correct code proves the app was set up; only then is it saved.
 */
class TwoFactorController extends Controller
{
    public function __construct(private readonly TwoFactorService $twoFactor, private readonly AuditLogger $audit) {}

    public function start(Request $request): RedirectResponse
    {
        abort_if($this->twoFactor->enabled($request->user()), 409);
        $request->session()->put('two_factor_setup', $this->twoFactor->newSecret());

        return redirect()->to(route('admin.account.edit').'#two-factor');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget('two_factor_setup');

        return redirect()->to(route('admin.account.edit').'#two-factor');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $secret = $request->session()->get('two_factor_setup');
        abort_unless(is_string($secret), 409);
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);

        if ($this->twoFactor->check($secret, $data['code']) === null) {
            return redirect()->to(route('admin.account.edit').'#two-factor')->withErrors(['code' => __('two_factor.wrong_code')]);
        }

        $codes = $this->twoFactor->enable($request->user(), $secret);
        $request->session()->forget('two_factor_setup');
        $this->audit->log('two_factor.enabled', $request->user());

        return redirect()->to(route('admin.account.edit').'#two-factor')
            ->with('success', __('two_factor.enabled'))->with('recovery_codes', $codes);
    }

    public function recovery(Request $request): RedirectResponse
    {
        $this->checkPassword($request);
        $codes = $this->twoFactor->regenerateRecoveryCodes($request->user());
        $this->audit->log('two_factor.recovery_regenerated', $request->user());

        return redirect()->to(route('admin.account.edit').'#two-factor')->with('recovery_codes', $codes);
    }

    public function disable(Request $request): RedirectResponse
    {
        $this->checkPassword($request);
        $this->twoFactor->disable($request->user());
        $this->audit->log('two_factor.disabled', $request->user());

        return redirect()->to(route('admin.account.edit').'#two-factor')->with('success', __('two_factor.disabled'));
    }

    private function checkPassword(Request $request): void
    {
        $request->validate(['confirm_password' => ['required', 'string']]);
        if (! Hash::check($request->input('confirm_password'), $request->user()->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['confirm_password' => __('two_factor.wrong_password')]);
        }
    }
}
