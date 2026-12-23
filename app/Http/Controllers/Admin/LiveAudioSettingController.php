<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Live\LiveRecordingService;
use App\Services\Live\RealtimeException;
use App\Services\Live\RealtimeSfu;
use App\Services\Media\AudioStorageService;
use App\Services\Settings\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Super admin → অডিও স্টোরেজ, the live audio part: the two keys of the Cloudflare Realtime app (saving also tests them) and recording. */
class LiveAudioSettingController extends Controller
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly RealtimeSfu $sfu,
        private readonly AuditLogger $audit,
        private readonly LiveRecordingService $recordings,
    ) {}

    /** The old address of this setup, now a part of the audio storage page. */
    public function edit(): RedirectResponse
    {
        return $this->section();
    }

    /** What the live audio part of the audio storage page shows. */
    public function data(AudioStorageService $storage): array
    {
        return [
            'appId' => (string) $this->settings->get('rtc_app_id'),
            'hasSecret' => filled($this->settings->get('rtc_app_secret')),
            'configured' => $this->sfu->configured(),
            'recordDefault' => $this->recordings->byDefault(),
            'kbps' => $this->recordings->kbps(),
            'hoursLeft' => $this->recordings->hoursLeft($this->recordings->kbps()),
            'storageReady' => $storage->configured(),
        ];
    }

    private function section(): RedirectResponse
    {
        return redirect()->to($this->url());
    }

    private function url(): string
    {
        return route('admin.audio-storage.index').'#live-audio';
    }

    /** Validate, and on a mistake come back to this part of the long page. */
    private function check(Request $request, array $rules, array $messages = []): array
    {
        try {
            return $request->validate($rules, $messages);
        } catch (ValidationException $e) {
            throw $e->redirectTo($this->url());
        }
    }

    /** Recording: on or off for new classes, and its quality. */
    public function recording(Request $request): RedirectResponse
    {
        $data = $this->check($request, ['rtc_record_kbps' => ['required', 'integer', Rule::in(LiveRecordingService::KBPS)]]);
        $before = ['rtc_record_default' => $this->recordings->byDefault(), 'rtc_record_kbps' => $this->recordings->kbps()];
        $after = ['rtc_record_default' => $request->boolean('rtc_record_default'), 'rtc_record_kbps' => (int) $data['rtc_record_kbps']];
        $this->settings->set($after, $request->user());
        $this->audit->log('settings.live_audio_updated', null, $before, $after, $request->user());

        return $this->section()->with('success', __('live.setup_saved'));
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge(['rtc_app_id' => trim((string) $request->input('rtc_app_id')), 'rtc_app_secret' => trim((string) $request->input('rtc_app_secret'))]);
        $data = $this->check($request, [
            'rtc_app_id' => ['nullable', 'string', 'regex:/^[a-f0-9]{32}$/i'],
            'rtc_app_secret' => ['nullable', 'string', 'max:255', 'regex:/^[\x21-\x7E]+$/'],
        ], ['rtc_app_id.regex' => __('live.setup_bad_id'), 'rtc_app_secret.regex' => __('live.setup_bad_secret')]);

        $before = (string) $this->settings->get('rtc_app_id');
        $values = ['rtc_app_id' => strtolower((string) ($data['rtc_app_id'] ?? ''))];
        $newSecret = filled($data['rtc_app_secret'] ?? null);
        if ($newSecret) {
            $values['rtc_app_secret'] = $data['rtc_app_secret'];
        }
        $this->settings->set($values, $request->user());
        $this->audit->log('settings.live_audio_updated', null, ['rtc_app_id' => $before], ['rtc_app_id' => $values['rtc_app_id'], 'secret_changed' => $newSecret], $request->user());

        $back = $this->section();
        if (! $this->sfu->configured()) {
            return $back->with('success', __('live.setup_saved'));
        }
        try {
            $this->sfu->test();
        } catch (RealtimeException $e) {
            return $back->with('live_audio_error', __('live.setup_failed', ['reason' => $e->getMessage()]));
        }

        return $back->with('success', __('live.setup_connected'));
    }
}
