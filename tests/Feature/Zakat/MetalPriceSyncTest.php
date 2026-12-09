<?php

namespace Tests\Feature\Zakat;

use App\Services\Settings\SettingService;
use App\Services\Zakat\MetalPriceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Daily gold/silver prices from BAJUS: parsed, sanity-checked, applied to the Nisab, never trusted blindly. */
class MetalPriceSyncTest extends TestCase
{
    use RefreshDatabase;

    private function page(int $gold22 = 17955, int $silver22 = 290): string
    {
        return '<html><body><h2>Gold And Silver Rate</h2><table>'
            ."<tr><td>22 KARAT Gold</td><td>CADMIUM (HALLMARKED GOLD)</td><td>".number_format($gold22).' BDT/GRAM</td></tr>'
            .'<tr><td>21 KARAT Gold</td><td>CADMIUM (HALLMARKED GOLD)</td><td>17,145 BDT/GRAM</td></tr>'
            .'<tr><td>18 KARAT Gold</td><td>CADMIUM (HALLMARKED GOLD)</td><td>14,730 BDT/GRAM</td></tr>'
            .'<tr><td>TRADITIONAL Gold</td><td>12,005 BDT/GRAM</td></tr>'
            ."<tr><td>22 KARAT Silver</td><td>CADMIUM (HALLMARKED)</td><td>{$silver22} BDT/GRAM</td></tr>"
            .'<tr><td>21 KARAT Silver</td><td>CADMIUM (HALLMARKED)</td><td>275 BDT/GRAM</td></tr>'
            .'<tr><td>18 KARAT Silver</td><td>CADMIUM (HALLMARKED)</td><td>240 BDT/GRAM</td></tr>'
            .'<tr><td>TRADITIONAL Silver</td><td>180 BDT/GRAM</td></tr></table></body></html>';
    }

    public function test_a_good_read_sets_the_nisab_prices_from_the_chosen_karat(): void
    {
        Http::fake([MetalPriceService::SOURCE_URL => Http::response($this->page())]);

        $this->artisan('zakat:sync-metal-prices')->assertSuccessful();

        $s = app(SettingService::class);
        $this->assertSame('17955', $s->get('gold_price_per_gram'));
        $this->assertSame('290', $s->get('silver_price_per_gram'));
        $this->assertSame('180', app(MetalPriceService::class)->table()['silver']['traditional']);

        // Staff switch the silver Nisab to the traditional price → applied at once from the saved table.
        $this->actingAs($this->makeAdmin())->put(route('admin.settings.zakat'), [
            'metal_prices_auto' => '1', 'nisab_gold_karat' => '22k', 'nisab_silver_karat' => 'traditional',
            'gold_price_per_vori' => '1', 'silver_price_per_vori' => '1',   // ignored while automatic
            'nisab_basis' => 'silver', 'currency_label' => '৳',
        ])->assertRedirect();
        $this->assertSame('180', app(SettingService::class)->get('silver_price_per_gram'));
        $this->assertSame('17955', app(SettingService::class)->get('gold_price_per_gram'));

        // The public page shows today's prices per ভরি: market 17,955 × 11.664 = 2,09,427; selling (83%) = 1,73,825.
        $this->get(route('zakat.index'))->assertOk()->assertSee(__('zakat.today_prices'))->assertSee('২,০৯,৪২৭')->assertSee('১,৭৩,৮২৫');
        // Staff see per-ভরি prices too.
        $this->actingAs($this->makeAdmin())->get(route('admin.settings.edit'))->assertSee('২,০৯,৪২৭');
    }

    public function test_a_changed_page_or_a_wild_jump_keeps_the_previous_prices(): void
    {
        Http::fake([MetalPriceService::SOURCE_URL => Http::sequence()
            ->push($this->page())
            ->push('<html>maintenance</html>')
            ->push($this->page(gold22: 45000))]);
        $svc = app(MetalPriceService::class);

        $this->assertNotNull($svc->sync());
        $this->assertNull($svc->sync($reason));
        $this->assertSame('parse', $reason);
        $this->assertNull($svc->sync($reason));
        $this->assertSame('jump', $reason);
        $this->assertSame('17955', app(SettingService::class)->get('gold_price_per_gram'));
    }

    public function test_hand_typed_prices_are_left_alone_when_automatic_is_off(): void
    {
        Http::fake();
        app(SettingService::class)->set(['metal_prices_auto' => false, 'gold_price_per_gram' => '9000']);

        $this->assertNull(app(MetalPriceService::class)->sync($reason));
        $this->assertSame('off', $reason);
        Http::assertNothingSent();
        $this->assertSame('9000', app(SettingService::class)->get('gold_price_per_gram'));
    }

    public function test_super_admins_get_one_bell_when_prices_cannot_be_read_for_two_days(): void
    {
        $super = $this->makeSuperAdmin();
        Http::fake([MetalPriceService::SOURCE_URL => Http::response('down', 503)]);

        app(MetalPriceService::class)->sync();
        app(MetalPriceService::class)->sync();

        $this->assertSame(1, DB::table('app_notifications')->where('user_id', $super->id)->where('type', 'metal_price_alert')->count());
    }

    public function test_staff_can_fetch_prices_now(): void
    {
        Http::fake([MetalPriceService::SOURCE_URL => Http::response($this->page())]);

        $this->actingAs($this->makeAdmin())->post(route('admin.settings.zakat.sync'))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('17955', app(SettingService::class)->get('gold_price_per_gram'));
        $this->actingAs($this->makeStudent())->post(route('admin.settings.zakat.sync'))->assertForbidden();
    }

    public function test_the_schedule_reads_once_per_slot_and_retries_a_failed_read_after_an_hour(): void
    {
        Http::fake([MetalPriceService::SOURCE_URL => Http::sequence()
            ->push('down', 503)
            ->push('down', 503)   // the client retries once
            ->push($this->page())
            ->push($this->page())]);
        $svc = app(MetalPriceService::class);

        // 18:05 Dhaka, never read: due. The read fails…
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-08 18:05', 'Asia/Dhaka'));
        $this->assertNull($svc->syncIfDue($reason));
        $this->assertSame('fetch', $reason);

        // …30 minutes later it waits (no hammering)…
        $this->travel(30)->minutes();
        $this->assertNull($svc->syncIfDue($reason));
        $this->assertSame('not_due', $reason);

        // …an hour after the failure it tries again and succeeds.
        $this->travel(30)->minutes();
        $this->assertNotNull($svc->syncIfDue($reason));
        $this->assertSame('17955', app(SettingService::class)->get('gold_price_per_gram'));

        // The rest of the evening and the night: nothing to do. 10:00 next morning: a fresh read.
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-09 09:30', 'Asia/Dhaka'));
        $this->assertNull($svc->syncIfDue($reason));
        $this->assertSame('not_due', $reason);
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-09 10:00', 'Asia/Dhaka'));
        $this->assertNotNull($svc->syncIfDue());
        Http::assertSentCount(4);

        // The command takes the same path, and --force reads regardless.
        $this->artisan('zakat:sync-metal-prices')->expectsOutputToContain('up to date')->assertSuccessful();
    }
    public function test_a_deploy_never_wipes_the_prices_and_an_emptied_price_is_restored_without_a_read(): void
    {
        Http::fake([MetalPriceService::SOURCE_URL => Http::response($this->page())]);
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-09 10:05', 'Asia/Dhaka'));
        $svc = app(MetalPriceService::class);
        $settings = app(SettingService::class);
        $this->assertNotNull($svc->syncIfDue());
        $settings->set(['site_title' => 'Staff title']);

        // The post-deploy seed runs again: stored values stay.
        $this->seed(\Database\Seeders\SettingsSeeder::class);
        $settings->flush();
        $this->assertSame('17955', $settings->get('gold_price_per_gram'));
        $this->assertSame('Staff title', $settings->get('site_title'));

        // If the Nisab prices are emptied anyway, the next scheduled tick restores them from the stored table.
        $settings->set(['gold_price_per_gram' => null, 'silver_price_per_gram' => null]);
        $this->travel(30)->minutes();
        $this->assertNull($svc->syncIfDue($reason));
        $this->assertSame('not_due', $reason);
        $this->assertSame('17955', $settings->get('gold_price_per_gram'));
        $this->assertNotNull($settings->get('silver_price_per_gram'));
        Http::assertSentCount(1);
    }
}
