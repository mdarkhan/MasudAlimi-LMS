<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\Settings\MailSettings;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'mail_host' => 'mail.masudalimi.com', 'mail_port' => 465, 'mail_encryption' => 'ssl',
            'mail_username' => 'hello@masudalimi.com', 'mail_password' => 'S3cret-pass',
            'mail_from_address' => 'hello@masudalimi.com', 'mail_from_name' => 'মাসউদ আলিমী',
            'admin_notify_emails' => 'hello@masudalimi.com,  owner@example.com',
        ], $overrides);
    }

    public function test_only_the_super_admin_reaches_the_page(): void
    {
        $this->actingAs($this->makeAdmin())->get(route('admin.mail-settings.edit'))->assertForbidden();
        $this->actingAs($this->makeSuperAdmin())->get(route('admin.mail-settings.edit'))->assertOk()
            ->assertSee('hello@masudalimi.com');
    }

    public function test_the_password_is_stored_encrypted_never_shown_never_audited_and_kept_when_blank(): void
    {
        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->put(route('admin.mail-settings.update'), $this->payload())->assertSessionHas('success');

        $raw = Setting::query()->where('key', 'mail_password')->value('value');
        $this->assertNotSame('S3cret-pass', $raw);
        $this->assertStringNotContainsString('S3cret', $raw);
        $this->assertSame('S3cret-pass', app(SettingService::class)->get('mail_password'));

        $this->actingAs($super)->get(route('admin.mail-settings.edit'))->assertDontSee('S3cret-pass');
        $this->assertDatabaseMissing('audit_logs', ['after' => null, 'action' => 'settings.mail_updated']);
        $this->assertStringNotContainsString('S3cret', json_encode(AuditLog::query()->get()->toArray()));

        // Saving again with the password left blank keeps it.
        $this->actingAs($super)->put(route('admin.mail-settings.update'), $this->payload(['mail_password' => '', 'mail_port' => 587, 'mail_encryption' => 'tls']));
        app(SettingService::class)->flush();
        $this->assertSame('S3cret-pass', app(SettingService::class)->get('mail_password'));
        $this->assertSame(587, app(SettingService::class)->get('mail_port'));
    }

    public function test_a_bad_recipient_list_is_refused(): void
    {
        $this->actingAs($this->makeSuperAdmin())->put(route('admin.mail-settings.update'), $this->payload(['admin_notify_emails' => 'ok@example.com, not-an-email']))
            ->assertSessionHasErrors('admin_notify_emails');
    }

    public function test_stored_settings_drive_the_smtp_mailer_but_never_on_log_or_array(): void
    {
        app(SettingService::class)->set($this->payload());
        $mail = app(MailSettings::class);

        config(['mail.default' => 'array']);
        $mail->apply();
        $this->assertSame('array', config('mail.default'));   // tests / local copies never send

        config(['mail.default' => 'smtp']);
        $mail->apply();
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('mail.masudalimi.com', config('mail.mailers.smtp.host'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('S3cret-pass', config('mail.mailers.smtp.password'));
        $this->assertSame('hello@masudalimi.com', config('mail.from.address'));
        $this->assertSame(['hello@masudalimi.com', 'owner@example.com'], $mail->adminRecipients());
    }

    public function test_a_database_copied_under_another_key_reads_the_password_as_unset(): void
    {
        Setting::query()->create(['key' => 'mail_password', 'value' => 'eyJpdiI6ImJyb2tlbiJ9', 'type' => 'secret', 'group' => 'mail']);
        app(SettingService::class)->flush();

        $this->assertSame('', app(SettingService::class)->get('mail_password'));
    }

    public function test_the_test_button_refuses_on_a_copy_that_must_not_send(): void
    {
        config(['mail.default' => 'array']);
        $this->actingAs($this->makeSuperAdmin())->post(route('admin.mail-settings.test'), ['to' => 'x@example.com'])
            ->assertSessionHas('error', __('mail_settings.disabled_here'));
    }
}
