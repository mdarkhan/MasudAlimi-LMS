<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\SettingService;
use App\Support\Features;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Super admin → ফিচার চালু/বন্ধ: switch each optional feature on or off for the whole site. */
class FeatureController extends Controller
{
    public function edit(SettingService $settings): View
    {
        $states = collect(Features::ALL)->mapWithKeys(fn ($icon, $key) => [$key => (bool) $settings->get('feature_'.$key, true)]);

        return view('admin.features', ['features' => Features::ALL, 'states' => $states]);
    }

    public function update(Request $request, SettingService $settings, AuditLogger $audit): RedirectResponse
    {
        $values = [];
        foreach (array_keys(Features::ALL) as $key) {
            $values['feature_'.$key] = $request->boolean('features.'.$key);
        }
        $settings->set($values, $request->user());
        $audit->log('settings.features_updated', null, after: $values);

        return back()->with('success', __('features.saved'));
    }
}
