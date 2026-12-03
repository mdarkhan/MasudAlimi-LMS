<?php

namespace App\Services\Settings;

/**
 * Outgoing-mail configuration kept in settings (super admin → Email setup) and the staff notice
 * recipients. The SMTP values only take effect when the environment did NOT pick the log/array
 * mailer: a laptop copy of live (MAIL_MAILER=log, see scripts/import-live-dump.sh) and the test
 * suite must never send real mail, even though the copied settings hold real credentials.
 */
class MailSettings
{
    public function __construct(private readonly SettingService $settings) {}

    public function configured(): bool
    {
        // A username without its password cannot log in (the defaults carry the mailbox name only).
        return filled($this->settings->get('mail_host')) && filled($this->settings->get('mail_from_address'))
            && (blank($this->settings->get('mail_username')) || filled($this->settings->get('mail_password')));
    }

    /** True when the environment forbids real sending (log/array mailer). */
    public function sendingDisabled(): bool
    {
        return in_array(config('mail.default'), ['log', 'array'], true);
    }

    /** Point Laravel's smtp mailer at the stored values. Safe to call on every boot. */
    public function apply(): void
    {
        if ($this->sendingDisabled() || ! $this->configured()) {
            return;
        }

        $encryption = (string) $this->settings->get('mail_encryption');

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.host' => (string) $this->settings->get('mail_host'),
            'mail.mailers.smtp.port' => (int) $this->settings->get('mail_port'),
            'mail.mailers.smtp.username' => (string) $this->settings->get('mail_username') ?: null,
            'mail.mailers.smtp.password' => (string) $this->settings->get('mail_password') ?: null,
            'mail.from.address' => (string) $this->settings->get('mail_from_address'),
            'mail.from.name' => (string) $this->settings->get('mail_from_name') ?: 'মাসউদ আলিমী',
        ]);
    }

    /** @return list<string> valid addresses staff notices go to */
    public function adminRecipients(): array
    {
        return self::parseList((string) $this->settings->get('admin_notify_emails'));
    }

    /** @return list<string> */
    public static function parseList(string $raw): array
    {
        return collect(preg_split('/[\s,;]+/', $raw) ?: [])
            ->map(fn ($e) => mb_strtolower(trim($e)))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()->values()->all();
    }
}
