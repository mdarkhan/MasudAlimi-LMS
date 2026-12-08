<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Backup\BackupService;
use App\Services\Settings\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Super admin → ব্যাকআপ: the daily database backups in R2. */
class BackupController extends Controller
{
    public function __construct(private readonly BackupService $backups) {}

    public function index(SettingService $settings): View
    {
        $list = [];
        $listError = null;
        if ($this->backups->available()) {
            try {
                $list = $this->backups->list();
            } catch (\Throwable $e) {
                $listError = class_basename($e);
            }
        }

        return view('admin.backups', [
            'available' => $this->backups->available(),
            'list' => $list,
            'listError' => $listError,
            'lastAt' => $settings->get('backup_last_at') ?: null,
            'lastError' => $settings->get('backup_last_error') ?: null,
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $result = $this->backups->run($error);
        $audit->log('backup.created', null, after: ['ok' => $result !== null, 'size' => $result['size'] ?? null]);

        return back()->with($result ? 'success' : 'error', $result ? __('backups.done') : __('backups.failed', ['error' => $error]));
    }

    public function download(Request $request, AuditLogger $audit): BinaryFileResponse
    {
        $key = (string) $request->query('key');
        abort_unless(str_starts_with($key, BackupService::PREFIX) && ! str_contains($key, '..'), 404);
        $audit->log('backup.downloaded', null, after: ['key' => $key]);

        $path = $this->backups->decryptToFile($key);
        // the downloaded copy drops the random tail: db-2026-12-08-033000.sql.gz
        $name = preg_replace('/-[a-z0-9]{20}(?=\.sql\.gz$)/', '', str_replace('.enc', '', basename($key)));

        return response()->download($path, $name, ['Content-Type' => 'application/gzip'])->deleteFileAfterSend();
    }
}
