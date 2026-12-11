<?php

namespace Tests\Feature;

use App\Mail\AccountMail;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Search engines + AI search (sitemap, robots, llms.txt, structured data, verification) and the monthly report. */
class SeoAndReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sitemap_lists_every_surah_and_robots_welcomes_ai_search(): void
    {
        $xml = $this->get(route('sitemap'))->assertOk()->getContent();
        $this->assertStringContainsString(route('quran.show', 114), $xml);
        $this->assertStringContainsString(route('quran.index'), $xml);

        $robots = $this->get(route('robots'))->assertOk()->getContent();
        $this->assertStringContainsString('User-agent: OAI-SearchBot', $robots);
        $this->assertStringContainsString('User-agent: Claude-SearchBot', $robots);
        $this->assertStringContainsString('Disallow: /admin', $robots);

        $this->get(route('llms'))->assertOk()->assertSee('মাসউদ আলিমী')->assertSee(route('quran.index'));
    }

    public function test_pages_carry_share_image_structured_data_and_verification_codes(): void
    {
        app(SettingService::class)->set(['google_site_verification' => 'abc-123_XYZ']);
        $html = $this->get(route('quran.show', 36))->assertOk()->getContent();

        $this->assertStringContainsString('images/logos/emblem/og.jpg', $html); // the share image follows the chosen logo
        $this->assertStringContainsString('application/ld+json', $html);
        $this->assertStringContainsString('BreadcrumbList', $html);
        $this->assertStringContainsString('<meta name="google-site-verification" content="abc-123_XYZ">', $html);
        $this->assertStringContainsString('৮৩ আয়াত', $html);   // a surah-specific description

        // Only a bare code is accepted — never markup.
        $this->actingAs($this->makeAdmin())->put(route('admin.settings.general'), ['google_site_verification' => '"><script>'])->assertSessionHasErrors('google_site_verification');
    }

    public function test_the_monthly_report_goes_once_to_the_staff_address(): void
    {
        Mail::fake();
        app(SettingService::class)->set(['admin_notify_emails' => 'staff@example.test']);
        $this->makeSuperAdmin();

        $this->artisan('reports:monthly', ['--month' => '2026-11'])->assertSuccessful();
        $this->artisan('reports:monthly', ['--month' => '2026-11'])->assertSuccessful();

        Mail::assertSent(AccountMail::class, 1);
        Mail::assertSent(AccountMail::class, fn ($m) => $m->hasTo('staff@example.test') && isset($m->facts['সক্রিয় শিক্ষার্থী']));
    }
}
