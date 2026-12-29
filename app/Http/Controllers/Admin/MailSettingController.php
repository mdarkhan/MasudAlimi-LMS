<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AccountMail;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\MailSettings;
use App\Services\Settings\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

/**
 * Super admin → Email setup: the SMTP server the site sends from, the sender name/address, and
 * where staff notices go. The password is write-only: never sent back to the browser, kept when
 * the field is left blank, stored encrypted (SettingService 'secret'), never in the audit log.
 */
class MailSettingController extends Controller
{
    private const KEYS = ['mail_host', 'mail_port', 'mail_encryption', 'mail_username', 'mail_from_address', 'mail_from_name', 'admin_notify_emails'];

    public function __construct(
        private readonly SettingService $settings,
        private readonly MailSettings $mail,
        private readonly AuditLogger $audit,
    ) {}

    public function edit(): View
    {
        return view('admin.mail-settings', [
            'values' => collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => $this->settings->get($k)])->all(),
            'hasPassword' => filled($this->settings->get('mail_password')),
            'sendingDisabled' => $this->mail->sendingDisabled(),
            'configured' => $this->mail->configured(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mail_host' => ['nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'mail_port' => ['required', 'integer', 'between:1,65535'],
            'mail_encryption' => ['required', 'in:ssl,tls,none'],
            'mail_username' => ['nullable', 'string', 'max:190'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_from_address' => ['nullable', 'email:rfc', 'max:190'],
            'mail_from_name' => ['nullable', 'string', 'max:100'],
            'admin_notify_emails' => ['nullable', 'string', 'max:1000', function ($attribute, $value, $fail) {
                $parts = array_filter(preg_split('/[\s,;]+/', (string) $value) ?: []);
                if (count($parts) !== count(MailSettings::parseList((string) $value))) {
                    $fail(__('mail_settings.bad_list'));
                }
            }],
        ]);

        $values = collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => $data[$k] ?? ''])->all();
        $values['admin_notify_emails'] = implode(', ', MailSettings::parseList((string) $values['admin_notify_emails']));

        $passwordChanged = filled($data['mail_password'] ?? null);
        if ($passwordChanged) {
            $values['mail_password'] = $data['mail_password'];
        }
        if ($request->boolean('clear_password')) {
            $values['mail_password'] = '';
            $passwordChanged = true;
        }

        $before = collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => $this->settings->get($k)])->all();
        $this->settings->set($values, $request->user());

        // Values only — the password is reported as "changed", never as text.
        $this->audit->log('settings.mail_updated', null, $before, array_merge(
            collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => $values[$k]])->all(),
            ['password_changed' => $passwordChanged],
        ), $request->user());

        return redirect()->route('admin.mail-settings.edit')->with('success', __('mail_settings.saved'));
    }

    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'email:rfc', 'max:190']]);

        if ($this->mail->sendingDisabled()) {
            return back()->with('error', __('mail_settings.disabled_here'));
        }
        if (! $this->mail->configured()) {
            return back()->with('error', __('mail_settings.not_configured'));
        }

        // Use the values just saved, not whatever this request booted with.
        $this->mail->apply();
        app('mail.manager')->purge('smtp');

        try {
            Mail::to($data['to'])->send(new AccountMail(
                mailSubject: 'পরীক্ষামূলক ইমেইল · মাসউদ আলিমী',
                headline: 'ইমেইল সেটআপ কাজ করছে',
                recipientName: null,
                lines: ['এই ইমেইলটি সুপার অ্যাডমিনের "ইমেইল সেটআপ" পেজ থেকে পরীক্ষার জন্য পাঠানো হয়েছে। এটি পেয়ে থাকলে সাইট থেকে শিক্ষার্থীদের কাছে মেইল যাবে।'],
                facts: ['প্রেরক' => (string) config('mail.from.address'), 'সার্ভার' => (string) config('mail.mailers.smtp.host')],
                lookKey: 'report',
            ));
        } catch (\Throwable $e) {
            Log::warning('Test mail failed', ['error' => $e::class]);

            // The transport's own message names the problem (auth failed, connection refused);
            // it never contains the password.
            return back()->with('error', __('mail_settings.test_failed', ['reason' => mb_substr($e->getMessage(), 0, 300)]));
        }

        $this->audit->log('settings.mail_tested', null, null, ['to' => $data['to']], $request->user());

        return back()->with('success', __('mail_settings.test_sent', ['to' => $data['to']]));
    }
}
