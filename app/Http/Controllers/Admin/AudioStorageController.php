<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MediaFile;
use App\Services\Audit\AuditLogger;
use App\Services\Media\AudioStorageService;
use App\Services\Settings\SettingService;
use Aws\Exception\AwsException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Super admin → "অডিও স্টোরেজ": connect the Cloudflare R2 bucket (credentials typed here, the secret
 * stored encrypted and never shown again) and see how full it is.
 */
class AudioStorageController extends Controller
{
    private const KEYS = ['r2_account_id', 'r2_access_key_id', 'r2_bucket', 'r2_public_url', 'r2_quota_gb', 'r2_max_file_mb'];

    public function __construct(
        private readonly SettingService $settings,
        private readonly AudioStorageService $storage,
        private readonly AuditLogger $audit,
    ) {}

    public function index(LiveAudioSettingController $live): View
    {
        return view('admin.audio-storage', [
            'values' => collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => $this->settings->get($k)])->all(),
            'hasSecret' => filled($this->settings->get('r2_secret_access_key')),
            'configured' => $this->storage->configured(),
            'corsOk' => (bool) $this->settings->get('r2_cors_ok'),
            'stats' => $this->storage->stats(),
            'origins' => $this->origins(),
            'live' => $live->data($this->storage),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'r2_account_id' => ['nullable', 'string', 'max:64', 'regex:/^[a-f0-9]{32}$/i'],
            'r2_access_key_id' => ['nullable', 'string', 'max:128', 'regex:/^[A-Za-z0-9]+$/'],
            'r2_secret_access_key' => ['nullable', 'string', 'max:255'],
            'r2_bucket' => ['nullable', 'string', 'max:63', 'regex:/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/'],
            'r2_public_url' => ['nullable', 'url:https', 'max:255'],
            'r2_quota_gb' => ['required', 'integer', 'between:1,10000'],
            'r2_max_file_mb' => ['required', 'integer', 'between:1,5000'],
        ], [
            'r2_account_id.regex' => __('media.bad_account_id'),
            'r2_bucket.regex' => __('media.bad_bucket'),
        ]);

        $values = collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => trim((string) ($data[$k] ?? ''))])->all();
        $values['r2_account_id'] = strtolower($values['r2_account_id']);
        $values['r2_public_url'] = rtrim($values['r2_public_url'], '/');

        $secretChanged = filled($data['r2_secret_access_key'] ?? null);
        if ($secretChanged) {
            $values['r2_secret_access_key'] = trim($data['r2_secret_access_key']);
        }

        $before = collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => $this->settings->get($k)])->all();
        // New credentials or bucket → the browser-upload permission must be checked again.
        if ($secretChanged || $values['r2_bucket'] !== $before['r2_bucket'] || $values['r2_account_id'] !== $before['r2_account_id']) {
            $values['r2_cors_ok'] = false;
        }

        $this->settings->set($values, $request->user());

        $this->audit->log('settings.audio_storage_updated', null, $before, array_merge(
            collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => $values[$k]])->all(),
            ['secret_changed' => $secretChanged],
        ), $request->user());

        if (! $this->storage->configured()) {
            return redirect()->route('admin.audio-storage.index')->with('success', __('media.saved'));
        }

        // Saving is also the connection test, so the owner gets one clear answer.
        return $this->connect($request, __('media.saved').' ');
    }

    public function test(Request $request): RedirectResponse
    {
        return $this->connect($request, '');
    }

    public function recount(Request $request): RedirectResponse
    {
        abort_unless($this->storage->configured(), 404);

        try {
            $usage = $this->storage->recount();
        } catch (\Throwable $e) {
            Log::warning('R2 recount failed', ['error' => $e::class]);

            return back()->with('error', __('media.connect_failed', ['reason' => $this->reason($e)]));
        }

        return back()->with('success', __('media.recounted', [
            'files' => bn($usage['objects']),
            'size' => MediaFile::formatBytes($usage['bytes']),
        ]));
    }

    /** Delete a file no lesson uses (the dashboard's "unused files" list). */
    public function destroyFile(Request $request, MediaFile $media): RedirectResponse
    {
        if ($media->lessons()->exists()) {
            return back()->with('error', __('media.in_use'));
        }

        $name = $media->original_name;
        $size = $media->size_bytes;
        if (! $this->storage->delete($media)) {
            return back()->with('error', __('media.delete_failed'));
        }

        $this->audit->log('media.deleted', null, ['name' => $name, 'size_bytes' => $size], null, $request->user());

        return back()->with('success', __('media.deleted', ['name' => $name]));
    }

    private function connect(Request $request, string $prefix): RedirectResponse
    {
        if (! $this->storage->configured()) {
            return back()->with('error', __('media.not_configured'));
        }

        try {
            $this->storage->bucket()->probe();
        } catch (\Throwable $e) {
            Log::warning('R2 probe failed', ['error' => $e::class]);

            return redirect()->route('admin.audio-storage.index')
                ->with('error', $prefix.__('media.connect_failed', ['reason' => $this->reason($e)]));
        }

        // Let the site's pages upload from the browser. Needs an "Admin Read & Write" token; with a narrower
        // token this fails and the page shows the rule to paste in Cloudflare by hand.
        try {
            $this->storage->bucket()->allowBrowserUploads($this->origins());
            $this->settings->set(['r2_cors_ok' => true]);
        } catch (\Throwable $e) {
            Log::info('R2 CORS update refused', ['error' => $e::class]);
            if (! $this->settings->get('r2_cors_ok')) {
                return redirect()->route('admin.audio-storage.index')
                    ->with('warning', $prefix.__('media.connected_no_cors'));
            }
        }

        try {
            $this->storage->recount();
        } catch (\Throwable) {
            // The count is a nicety; the connection itself works.
        }

        $this->audit->log('settings.audio_storage_tested', null, null, ['ok' => true], $request->user());

        return redirect()->route('admin.audio-storage.index')->with('success', $prefix.__('media.connected'));
    }

    /** @return list<string> */
    private function origins(): array
    {
        $origins = [];
        foreach ([config('app.url'), request()->getSchemeAndHttpHost()] as $url) {
            $parts = parse_url((string) $url);
            if (! empty($parts['scheme']) && ! empty($parts['host'])) {
                $origins[] = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
            }
        }
        // Production answers on both the bare and the www host.
        foreach ($origins as $o) {
            if (str_starts_with($o, 'https://') && ! str_contains($o, '://www.')) {
                $origins[] = str_replace('https://', 'https://www.', $o);
            }
        }

        return array_values(array_unique($origins));
    }

    private function reason(\Throwable $e): string
    {
        $message = $e instanceof AwsException
            ? ($e->getAwsErrorMessage() ?: $e->getAwsErrorCode() ?: class_basename($e))
            : $e->getMessage();

        return mb_substr((string) $message, 0, 200);
    }
}
