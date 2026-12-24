<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Services\Settings\SettingService;
use App\Services\Tracking\Tracking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Super admin → developer settings: pasted GTM / GA4 / Meta code, where it runs, and the site's own events. */
class DeveloperSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const GTM = "<script>/*head*/(function(w,d){d.x='https://www.googletagmanager.com/gtm.js?id='})(window,document,'GTM-ABC1234');</script>";

    private function turnOn(array $extra = []): void
    {
        app(SettingService::class)->set($extra + ['tracking_enabled' => true, 'tracking_code_head' => self::GTM,
            'tracking_code_body' => '<noscript>body-code</noscript>', 'tracking_code_footer' => '<script>/*footer-code*/</script>']);
    }

    /** @return list<array{name: string, params: array}> */
    private function events(string $html): array
    {
        $this->assertSame(1, preg_match('#id="tracking-data">(.*?)</script>#s', $html, $m), 'no tracking data on the page');

        return json_decode($m[1], true)['events'];
    }

    private function course(array $attributes = []): Course
    {
        return Course::query()->create($attributes + ['title' => 'সীরাত', 'slug' => 'সীরাত', 'is_published' => true, 'sort_order' => 1]);
    }

    public function test_only_a_super_admin_may_change_the_code_and_it_is_audited(): void
    {
        $this->actingAs($this->makeAdmin())->get(route('admin.developer.edit'))->assertForbidden();
        $this->actingAs($this->makeAdmin())->put(route('admin.developer.update'), ['tracking_code_head' => 'x'])->assertForbidden();

        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->put(route('admin.developer.update'), [
            'tracking_enabled' => '1', 'tracking_code_head' => self::GTM, 'tracking_domains' => "https://Static.Hotjar.com/\n*.hotjar.io",
        ])->assertRedirect(route('admin.developer.edit'))->assertSessionHasNoErrors();

        $settings = app(SettingService::class);
        $this->assertSame(self::GTM, $settings->get('tracking_code_head'));
        $this->assertSame("static.hotjar.com\n*.hotjar.io", $settings->get('tracking_domains'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.tracking_updated']);
        $this->actingAs($super)->get(route('admin.developer.edit'))->assertOk()->assertSee('GTM-ABC1234')->assertSee('view_item');
    }

    public function test_a_domain_cannot_smuggle_anything_into_the_policy(): void
    {
        $this->actingAs($this->makeSuperAdmin())->put(route('admin.developer.update'), ['tracking_domains' => "evil.com;script-src\n*"])
            ->assertSessionHasErrors('tracking_domains');
        $this->assertSame([], Tracking::parseDomains("* 'unsafe-eval' http://a.com data:"));
    }

    public function test_the_code_is_printed_in_its_three_places_for_visitors(): void
    {
        $this->get(route('home'))->assertDontSee('tracking-data', false);
        $this->turnOn();

        $html = $this->get(route('home'))->assertOk()->getContent();
        $this->assertLessThan(strpos($html, '</head>'), strpos($html, '/*head*/'));
        $this->assertGreaterThan(strpos($html, '<body'), strpos($html, 'body-code'));
        $this->assertGreaterThan(strpos($html, 'id="main"'), strpos($html, '/*footer-code*/'));

        app(SettingService::class)->set(['tracking_enabled' => false]);
        $this->get(route('home'))->assertDontSee('/*head*/', false)->assertDontSee('tracking-data', false);
    }

    public function test_it_never_runs_for_staff_or_on_private_pages(): void
    {
        $this->turnOn();
        $this->get(route('password.request'))->assertOk()->assertDontSee('/*head*/', false);
        $this->get(route('certificates.verify'))->assertDontSee('/*head*/', false);

        $student = $this->makeStudent();
        $this->actingAs($student)->get(route('student.dashboard'))->assertSee('/*head*/', false);
        foreach (['student.messages.index', 'student.profile.edit', 'student.amol.index'] as $route) {
            $r = $this->actingAs($student)->get(route($route))->assertOk()->assertDontSee('/*head*/', false);
            $this->assertStringNotContainsString('googletagmanager', $r->headers->get('Content-Security-Policy'));
        }

        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin)->get(route('home'))->assertDontSee('/*head*/', false);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertDontSee('/*head*/', false);
    }

    public function test_the_policy_lets_in_only_what_the_code_needs(): void
    {
        $csp = fn () => $this->get(route('home'))->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('facebook', $csp());

        $this->turnOn(['tracking_domains' => '*.hotjar.com']);
        $this->assertMatchesRegularExpression('/script-src [^;]*googletagmanager\.com[^;]*connect\.facebook\.net[^;]*https:\/\/\*\.hotjar\.com/', $csp());
        $this->assertStringContainsString("frame-ancestors 'none'", $csp());

        $this->turnOn(['tracking_code_head' => "<script>fbq('init','1');t.src='https://connect.facebook.net/en_US/fbevents.js'</script>"]);
        $this->assertMatchesRegularExpression('/script-src [^;]*connect\.facebook\.net/', $csp());
        $this->assertStringNotContainsString('googletagmanager', $csp());
    }

    public function test_page_events_carry_the_course_and_searches_leave_out_people(): void
    {
        $this->turnOn();
        $course = $this->course();
        [$event] = $this->events($this->get(route('courses.show', $course))->assertOk()->getContent());
        $this->assertSame('view_item', $event['name']);
        $this->assertSame('BDT', $event['params']['currency']);
        $this->assertSame('সীরাত', $event['params']['items'][0]['item_name']);

        $this->assertSame('সীরাত', $this->events($this->get(route('search.index', ['q' => 'সীরাত']))->getContent())[0]['params']['search_term']);
        $this->assertSame([], $this->events($this->get(route('search.index', ['q' => 'a@b.com']))->getContent()));
        $this->assertSame([], $this->events($this->get(route('search.index', ['q' => '০১৭১২-৩৪৫৬৭৮']))->getContent()));
    }

    public function test_an_event_before_a_redirect_is_sent_once_by_the_next_measured_page(): void
    {
        $this->turnOn();
        $student = $this->makeStudent(['password' => bcrypt('secret-123')]);
        $this->post(route('login.store'), ['identifier' => $student->roll, 'password' => 'secret-123'])->assertRedirect();

        $this->get(route('student.profile.edit'));   // a private page does not use it up
        $events = $this->events($this->get(route('home'))->getContent());
        $this->assertSame([['login', ['method' => 'password']]], array_map(fn ($e) => [$e['name'], $e['params']], $events));
        $this->assertSame([], $this->events($this->get(route('home'))->getContent()));
    }

    public function test_joining_a_free_course_counts_once(): void
    {
        $this->turnOn();
        $course = $this->course(['is_free' => true]);
        $this->actingAs($this->makeStudent());
        $this->post(route('student.courses.join', $course));
        $this->post(route('student.courses.join', $course));
        $names = array_column($this->events($this->get(route('home'))->getContent()), 'name');
        $this->assertSame(['join_group'], $names);
    }

    public function test_a_paid_registration_is_checkout_then_purchase_without_payment_details(): void
    {
        $this->turnOn();
        $course = $this->course(['registration' => 'open', 'fee' => 500]);
        $this->actingAs($this->makeStudent());

        $this->assertSame(['begin_checkout'], array_column($this->events($this->get(route('courses.register', $course))->getContent()), 'name'));

        $this->post(route('student.courses.register', $course), [
            'phone' => '01712345678', 'payment_method' => 'bkash', 'payer_number' => '01812345678', 'trx_id' => 'SECRETTRX9',
            'amount' => 500, 'paid_on' => now()->toDateString(), 'gender' => 'male',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $events = $this->events($this->get(route('courses.register', $course))->getContent());
        $this->assertSame(['purchase'], array_column($events, 'name'));
        $this->assertSame(500, $events[0]['params']['value']);
        $this->assertStringStartsWith('REG-', $events[0]['params']['transaction_id']);
        $this->assertDoesNotMatchRegularExpression('/SECRETTRX9|01712345678|01812345678/', json_encode($events));
    }

    public function test_the_privacy_page_tells_the_truth_in_both_states(): void
    {
        $this->get(route('privacy'))->assertSee('বিজ্ঞাপনের জন্য ব্যবহার করি না')->assertDontSee('পরিসংখ্যান ও কুকি');
        $this->turnOn();
        $this->get(route('privacy'))->assertSee('পরিসংখ্যান ও কুকি')->assertDontSee('বিজ্ঞাপনের জন্য ব্যবহার করি না');
    }
}
