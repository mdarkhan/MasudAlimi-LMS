<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\SettingService;
use App\Support\Features;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Super admin and the ustaz → ফিচার চালু/বন্ধ: switch each optional feature on or off for the whole site. */
class FeatureController extends Controller
{
    /** The backups themselves are the super admin's, so is their switch. @return array<string, string> */
    private function switches(Request $request): array
    {
        return $request->user()->hasRole(Role::SUPER_ADMIN) ? Features::ALL : array_diff_key(Features::ALL, ['backups' => 1]);
    }

    public function edit(Request $request, SettingService $settings): View
    {
        $features = $this->switches($request);
        $states = collect($features)->mapWithKeys(fn ($icon, $key) => [$key => (bool) $settings->get('feature_'.$key, true)]);

        return view('admin.features', compact('features', 'states'));
    }

    public function update(Request $request, SettingService $settings, AuditLogger $audit): RedirectResponse
    {
        $values = [];
        foreach (array_keys($this->switches($request)) as $key) {
            $values['feature_'.$key] = $request->boolean('features.'.$key);
        }
        $settings->set($values, $request->user());
        $audit->log('settings.features_updated', null, after: $values);

        return back()->with('success', __('features.saved'));
    }
}
