<?php

namespace Tests\Feature\Zakat;

use App\Services\Settings\SettingService;
use App\Services\Zakat\ZakatCalculatorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ZakatCalculatorServiceTest extends TestCase
{
    use RefreshDatabase;

    private ZakatCalculatorService $zakat;
    private SettingService $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->zakat = app(ZakatCalculatorService::class);
        $this->settings = app(SettingService::class);
        // Clean, known rates at the full market price (100%): silver nisab = 612.36 × 100 = 61,236; gold = 87.48 × 8000 = 699,840.
        $this->settings->set([
            'silver_price_per_gram' => '100',
            'gold_price_per_gram' => '8000',
            'zakat_sale_percent' => '100',
        ]);
    }

    public function test_below_nisab_owes_nothing_but_still_shows_the_maths(): void
    {
        $r = $this->zakat->calculate(['cash' => '50000']);

        $this->assertSame('50000.00', $r['net']);
        $this->assertSame('61236.00', $r['nisab']);
        $this->assertFalse($r['nisab_reached']);
        $this->assertSame('0.00', $r['due']);
    }

    public function test_exactly_at_nisab_qualifies(): void
    {
        $r = $this->zakat->calculate(['cash' => '61236']);

        $this->assertTrue($r['nisab_reached']);
        $this->assertSame('1530.90', $r['due']);   // 61236 × 2.5%
    }

    public function test_above_nisab_owes_two_and_a_half_percent(): void
    {
        $this->assertSame('2500.00', $this->zakat->calculate(['cash' => '100000'])['due']);
    }

    public function test_every_asset_line_counts_and_every_debt_line_is_subtracted(): void
    {
        $assets = array_fill_keys(ZakatCalculatorService::assetKeys(), '10000');     // 20 lines
        $debts = array_fill_keys(ZakatCalculatorService::LIABILITY_KEYS, '5000');     // 7 lines
        $r = $this->zakat->calculate($assets, $debts);

        $this->assertSame('200000.00', $r['gross']);
        $this->assertSame('35000.00', $r['deductible']);
        $this->assertSame('165000.00', $r['net']);
        $this->assertSame('4125.00', $r['due']);
    }

    public function test_debts_never_push_net_below_zero(): void
    {
        $r = $this->zakat->calculate(['cash' => '10000'], ['debt_personal' => '99999']);

        $this->assertSame('10000.00', $r['deductible']);   // capped at gross
        $this->assertSame('0.00', $r['net']);
        $this->assertSame('0.00', $r['due']);
    }

    public function test_the_case_matching_the_assets_is_used_when_none_is_chosen(): void
    {
        // Case 1 — 6 ভরি of gold only (< 7.5 ভরি): not due, even though it is far above the silver Nisab.
        $gold = $this->zakat->calculate(['gold_value' => '559872']);   // 6 × 11.664 g × 8000
        $this->assertSame(['gold', 'gold_only'], [$gold['basis'], $gold['rule']]);
        $this->assertSame('699840.00', $gold['nisab']);
        $this->assertFalse($gold['nisab_reached']);

        // Case 3 — the same gold plus a little cash: silver Nisab → due.
        $mixed = $this->zakat->calculate(['gold_value' => '559872', 'cash' => '1000']);
        $this->assertSame(['silver', 'metal_mixed'], [$mixed['basis'], $mixed['rule']]);
        $this->assertTrue($mixed['nisab_reached']);

        // Case 3 too — some gold and some silver, nothing else.
        $both = $this->zakat->calculate(['gold_value' => '100', 'silver_value' => '100']);
        $this->assertSame(['silver', 'metal_mixed'], [$both['basis'], $both['rule']]);

        // Case 2 — silver only.
        $silver = $this->zakat->calculate(['silver_value' => '70000']);
        $this->assertSame(['silver', 'silver_only'], [$silver['basis'], $silver['rule']]);
        $this->assertTrue($silver['nisab_reached']);

        // Case 4 — cash and trade goods only (and the empty form).
        $cash = $this->zakat->calculate(['cash' => '1', 'inventory' => '1']);
        $this->assertSame(['silver', 'cash_goods'], [$cash['basis'], $cash['rule']]);
        $this->assertSame('cash_goods', $this->zakat->calculate([])['rule']);
    }

    public function test_the_case_always_follows_the_assets_and_cannot_be_picked(): void
    {
        // Gold alone: case 1 (gold Nisab) even when a different case is posted — the choice is ignored.
        $this->post(route('zakat.calculate'), ['gold_value' => '559872', 'basis' => 'silver_only'])
            ->assertOk()->assertSee(__('zakat.rule_gold_only'))->assertViewHas('result', fn ($r) => $r['rule'] === 'gold_only');
        $this->post(route('zakat.calculate'), ['cash' => '1', 'basis' => 'whatever'])->assertOk()->assertSessionHasNoErrors();

        // The four cases are shown, but there is nothing to choose: no radio buttons, no `basis` field.
        $page = $this->get(route('zakat.index'))->assertOk()->assertDontSee('চান্দ্র')->assertDontSee('স্বয়ংক্রিয় (সম্পদ অনুযায়ী)')->assertDontSee('নম্বর অপশন');
        $page->assertDontSee('name="basis"', false);
        foreach (ZakatCalculatorService::NISAB_OPTIONS as $opt) {
            $page->assertSee(__('zakat.opt_'.$opt.'_desc'));
        }
    }

    public function test_the_rate_is_always_the_hijri_two_and_a_half_percent(): void
    {
        $r = $this->zakat->calculate(['cash' => '100000']);

        $this->assertSame('0.025', $r['rate']);
        $this->assertSame('2500.00', $r['due']);
        $this->assertArrayNotHasKey('year', $r);
    }

    public function test_the_nisab_is_valued_at_the_selling_price(): void
    {
        // 83% of the market rate: silver 100/g → 83/g → 612.36 × 83 = 50,825.88.
        $this->settings->set(['zakat_sale_percent' => '83']);
        $this->assertSame('0.830000', $this->zakat->saleFactor());
        $this->assertSame('50825.88', $this->zakat->calculate(['cash' => '55000'])['nisab']);
        $this->assertTrue($this->zakat->calculate(['cash' => '55000'])['nisab_reached']);

        // An out-of-range percentage never shrinks the Nisab to nothing — it falls back to the full price.
        $this->settings->set(['zakat_sale_percent' => '0']);
        $this->assertSame('1.000000', $this->zakat->saleFactor());
    }

    public function test_money_is_decimal_safe(): void
    {
        // 0.10 + 0.20 must be exactly 0.30, not 0.30000000000000004.
        $this->assertSame('0.30', $this->zakat->calculate(['cash' => '0.10', 'bank' => '0.20'])['gross']);
    }

    public function test_missing_or_zero_metal_rate_fails_safe(): void
    {
        $this->settings->set(['silver_price_per_gram' => '0']);
        $r = $this->zakat->calculate(['cash' => '100000']);

        $this->assertTrue($r['rates_missing']);
        $this->assertNull($r['nisab']);
        $this->assertFalse($r['nisab_reached']);
        $this->assertSame('0.00', $r['due']);
    }

    public function test_negative_and_garbage_inputs_are_normalised_to_zero(): void
    {
        $r = $this->zakat->calculate(['cash' => '-500', 'bank' => 'abc', 'other' => '1,000'], ['mahr' => '-9']);

        // -500 and "abc" → 0; "1,000" → 1000; debt -9 → 0.
        $this->assertSame('1000.00', $r['gross']);
        $this->assertSame('0.00', $r['deductible']);
    }

    public function test_vori_conversions_use_the_documented_constant(): void
    {
        $this->assertSame('11.6640', $this->zakat->voriToGrams('1'));
        $this->assertSame(209427, ZakatCalculatorService::perVori('17955'));         // BAJUS 22K gold per ভরি
        $this->assertSame('17954.9897', ZakatCalculatorService::perGramFromVori('209427'));
        $this->assertNull(ZakatCalculatorService::perGramFromVori(''));
    }

    public function test_a_visitors_own_price_is_used_only_when_the_site_has_none(): void
    {
        // Site price present: it wins, the visitor's figure is ignored.
        $withSite = $this->zakat->calculate(['cash' => '70000'], [], ['silver' => '1']);
        $this->assertSame('61236.00', $withSite['nisab']);

        // Site left the silver price empty: without a visitor price the calculator fails safe…
        $this->settings->set(['silver_price_per_gram' => '']);
        $none = $this->zakat->calculate(['cash' => '70000']);
        $this->assertTrue($none['rates_missing']);
        $this->assertSame('0.00', $none['due']);

        // …and with one it computes (612.36 g × 90 = 55,112.40; 70,000 is above it; 2.5% = 1,750).
        $own = $this->zakat->calculate(['cash' => '70000'], [], ['silver' => '90']);
        $this->assertSame('55112.40', $own['nisab']);
        $this->assertSame('1750.00', $own['due']);

        // A gold price never becomes the silver Nisab; garbage never invents a threshold.
        $this->assertTrue($this->zakat->calculate(['cash' => '70000'], [], ['gold' => '13000'])['rates_missing']);
        foreach (['0', '-5', 'abc', ''] as $bad) {
            $this->assertTrue($this->zakat->calculate(['cash' => '70000'], [], ['silver' => $bad])['rates_missing'], "price '$bad'");
        }
    }

    public function test_the_page_carries_the_printable_a4_statement_in_both_languages(): void
    {
        $this->get(route('zakat.index'))->assertOk()
            ->assertSee('id="zakat-sheet"', false)
            ->assertSee('@page { size: A4 portrait', false)
            ->assertSee(__('zakat.p_title'))
            ->assertSee('মাসউদ আলিমী')
            ->assertSee('printSheet()', false);

        $this->withSession(['locale' => 'en'])->get(route('zakat.index'))->assertOk()->assertSee('Zakat Statement');
    }

    public function test_advance_zakat_comes_off_the_zakat_not_the_wealth(): void
    {
        // 100,000 net → 2,500 Zakat; 1,000 paid in advance → 1,500 still due. Net and Nisab are untouched.
        $r = $this->zakat->calculate(['cash' => '100000'], [], [], '1000');
        $this->assertSame('100000.00', $r['net']);
        $this->assertSame('2500.00', $r['zakat']);
        $this->assertSame('1000.00', $r['advance']);
        $this->assertSame('0.00', $r['advance_left']);
        $this->assertSame('1500.00', $r['due']);

        // More than this year's Zakat: nothing due, the rest carries to next year.
        $over = $this->zakat->calculate(['cash' => '100000'], [], [], '4000');
        $this->assertSame('2500.00', $over['advance']);
        $this->assertSame('1500.00', $over['advance_left']);
        $this->assertSame('0.00', $over['due']);

        // Below the Nisab: no Zakat, so the whole advance carries forward.
        $below = $this->zakat->calculate(['cash' => '50000'], [], [], '700');
        $this->assertSame('0.00', $below['due']);
        $this->assertSame('700.00', $below['advance_left']);

        // Garbage never corrupts the maths.
        $this->assertSame('2500.00', $this->zakat->calculate(['cash' => '100000'], [], [], '-50')['due']);
    }

    public function test_the_form_posts_the_advance_and_shows_the_adjusted_amount(): void
    {
        $this->post(route('zakat.calculate'), ['cash' => '100000', 'advance_paid' => '1000'])->assertOk()
            ->assertSee(__('zakat.advance_paid'))->assertSee(__('zakat.zakat_amount'))->assertSee('১,৫০০.০০');
        $this->post(route('zakat.calculate'), ['cash' => '100000', 'advance_paid' => '-1'])->assertSessionHasErrors('advance_paid');
    }
}
