<?php

namespace Tests\Feature\Admin;

use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Settings → Email card reports SMTP set on the super admin "Email setup" page as configured. */
class SettingsMailStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_smtp_entered_on_email_setup_counts_as_configured(): void
    {
        $super = $this->makeSuperAdmin();

        $this->actingAs($super)->get(route('admin.settings.edit'))->assertOk()
            ->assertViewHas('mail', fn ($m) => $m['configured'] === false)
            ->assertSee(route('admin.mail-settings.edit'), false);

        app(SettingService::class)->set([
            'mail_host' => 'smtp.example.test',
            'mail_from_address' => 'noreply@example.test',
            'mail_username' => '',
        ], $super);

        $this->actingAs($super)->get(route('admin.settings.edit'))->assertOk()
            ->assertViewHas('mail', fn ($m) => $m['configured'] === true && $m['from'] === true);
    }

    public function test_a_plain_admin_does_not_get_the_super_admin_link(): void
    {
        $this->actingAs($this->makeAdmin())->get(route('admin.settings.edit'))->assertOk()
            ->assertDontSee(route('admin.mail-settings.edit'), false);
    }
}
