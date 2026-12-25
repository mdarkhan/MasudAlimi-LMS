<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\SettingService;
use App\Services\Tracking\Tracking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Super admin → ডেভেলপার সেটিংস (owner 2026-12-24): code for the header, right after <body> and the footer. It is printed
 * as typed, so only a super admin may change it and every change is audited. It never runs in the admin panel, so broken
 * code can always be taken out again here.
 */
class DeveloperSettingController extends Controller
{
    private const KEYS = ['tracking_enabled', 'tracking_code_head', 'tracking_code_body', 'tracking_code_footer', 'tracking_domains'];

    public function __construct(
        private readonly SettingService $settings,
        private readonly Tracking $tracking,
        private readonly AuditLogger $audit,
    ) {}

    public function edit(): View
    {
        return view('admin.developer-settings', [
            'values' => $this->values(),
            'detected' => $this->tracking->detected(),
            'disabledHere' => $this->tracking->disabledHere(),
            'quranClientId' => (string) $this->settings->get('quran_api_client_id'),
            'quranSecretSet' => (string) $this->settings->get('quran_api_client_secret') !== '',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tracking_enabled' => ['sometimes', 'boolean'],
            'tracking_code_head' => ['nullable', 'string', 'max:20000'],
            'tracking_code_body' => ['nullable', 'string', 'max:20000'],
            'tracking_code_footer' => ['nullable', 'string', 'max:20000'],
            'tracking_domains' => ['nullable', 'string', 'max:2000', function ($attribute, $value, $fail) {
                foreach (preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                    if (Tracking::parseDomains($part) === []) {
                        $fail(__('developer.bad_domain', ['domain' => mb_substr($part, 0, 80)]));

                        return;
                    }
                }
            }],
        ]);

        $before = $this->values();
        $after = [
            'tracking_enabled' => $request->boolean('tracking_enabled'),
            'tracking_code_head' => $data['tracking_code_head'] ?? '',
            'tracking_code_body' => $data['tracking_code_body'] ?? '',
            'tracking_code_footer' => $data['tracking_code_footer'] ?? '',
            'tracking_domains' => implode("\n", array_map(
                fn (string $source) => substr($source, 8),
                Tracking::parseDomains((string) ($data['tracking_domains'] ?? '')),
            )),
        ];
        $this->settings->set($after, $request->user());
        $this->audit->log('settings.tracking_updated', null, $before, $after, $request->user());

        return redirect()->route('admin.developer.edit')->with('success', __('developer.saved'));
    }

    private function values(): array
    {
        return collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => $this->settings->get($k)])->all();
    }
}
