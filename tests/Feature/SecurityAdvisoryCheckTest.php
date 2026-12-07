<?php

namespace Tests\Feature;

use App\Mail\AccountMail;
use App\Services\Security\AdvisoryCheckService;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The daily security check: reports NEW advisories that hit an installed version, once, and never on a fetch failure. */
class SecurityAdvisoryCheckTest extends TestCase
{
    use RefreshDatabase;

    private function fakeAdvisories(string $range, string $id = 'PKSA-test-0001', string $severity = 'high'): void
    {
        Http::fake([AdvisoryCheckService::ENDPOINT => Http::response(['advisories' => [
            'laravel/framework' => [[
                'advisoryId' => $id, 'packageName' => 'laravel/framework', 'title' => 'Test advisory',
                'link' => 'https://github.com/advisories/GHSA-test', 'cve' => 'CVE-0000-0000',
                'affectedVersions' => $range, 'severity' => $severity,
            ]],
        ]])]);
    }

    public function test_an_advisory_for_the_installed_version_alerts_super_admins_once(): void
    {
        Mail::fake();
        app(SettingService::class)->set(['admin_notify_emails' => 'staff@example.test']);
        $super = $this->makeSuperAdmin();
        $admin = $this->makeAdmin();
        $this->fakeAdvisories('>=1.0.0,<999.0.0');

        $this->artisan('security:check-advisories')->assertSuccessful();

        $this->assertSame(1, DB::table('security_advisory_alerts')->count());
        $this->assertSame(1, DB::table('app_notifications')->where('user_id', $super->id)->where('type', 'security_alert')->count());
        $this->assertSame(0, DB::table('app_notifications')->where('user_id', $admin->id)->count());
        Mail::assertSent(AccountMail::class, fn ($m) => $m->hasTo('staff@example.test'));

        // Same advisory tomorrow: nothing new is sent.
        $this->artisan('security:check-advisories')->assertSuccessful();
        $this->assertSame(1, DB::table('app_notifications')->where('user_id', $super->id)->count());
        Mail::assertSentCount(1);
    }

    public function test_an_advisory_for_other_versions_is_ignored(): void
    {
        Mail::fake();
        $this->makeSuperAdmin();
        $this->fakeAdvisories('<1.0.0');

        $this->assertSame(0, app(AdvisoryCheckService::class)->run()['affecting']);
        $this->assertSame(0, DB::table('security_advisory_alerts')->count());
        Mail::assertNothingSent();
    }

    public function test_an_unreachable_advisory_list_changes_nothing(): void
    {
        Mail::fake();
        $this->makeSuperAdmin();
        Http::fake([AdvisoryCheckService::ENDPOINT => Http::response('down', 503)]);

        $this->assertNull(app(AdvisoryCheckService::class)->run());
        $this->artisan('security:check-advisories')->assertSuccessful();
        $this->assertSame(0, DB::table('app_notifications')->count());
    }

    public function test_only_production_packages_from_the_lock_file_are_checked(): void
    {
        $installed = app(AdvisoryCheckService::class)->installedPackages();

        $this->assertArrayHasKey('laravel/framework', $installed);
        $this->assertArrayNotHasKey('phpunit/phpunit', $installed);
    }
}
