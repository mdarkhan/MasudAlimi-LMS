<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Quran\QuranWordsService;
use App\Services\Settings\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Super admin → ডেভেলপার সেটিংস → Quran.com API (owner 2026-12-25): the Quran Foundation Content API keys for word by
 * word. Saving checks them by asking for a token; keys that fail are not saved. The secret is write-only (blank keeps it)
 * and never reaches the audit log.
 */
class QuranApiController extends Controller
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly QuranWordsService $words,
        private readonly AuditLogger $audit,
    ) {}

    public function update(Request $request): RedirectResponse
    {
        if ($request->boolean('remove')) {
            $this->settings->set(['quran_api_client_id' => '', 'quran_api_client_secret' => ''], $request->user());
            $this->words->forgetToken();
            $this->audit->log('settings.quran_api_updated', null, ['keys' => true], ['keys' => false], $request->user());

            return redirect()->to(route('admin.developer.edit').'#quran-api')->with('success', __('developer.quran_removed'));
        }

        $data = $request->validate([
            'quran_api_client_id' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9._\-]+$/'],
            'quran_api_client_secret' => ['nullable', 'string', 'max:500'],
        ]);
        $id = trim($data['quran_api_client_id']);
        $secret = trim((string) ($data['quran_api_client_secret'] ?? ''));
        if ($secret === '') {
            $secret = (string) $this->settings->get('quran_api_client_secret');
        }
        if ($secret === '') {
            return back()->withErrors(['quran_api_client_secret' => __('developer.quran_secret_needed')])->withInput();
        }

        $problem = $this->words->test($id, $secret);
        if ($problem !== null) {
            return back()->withErrors(['quran_api_client_id' => __('developer.quran_failed', ['reason' => $problem])])->withInput();
        }

        $before = ['client_id' => (string) $this->settings->get('quran_api_client_id')];
        $this->words->forgetToken();
        $this->settings->set(['quran_api_client_id' => $id, 'quran_api_client_secret' => $secret], $request->user());
        $this->audit->log('settings.quran_api_updated', null, $before, ['client_id' => $id], $request->user());

        return redirect()->to(route('admin.developer.edit').'#quran-api')->with('success', __('developer.quran_saved'));
    }
}
