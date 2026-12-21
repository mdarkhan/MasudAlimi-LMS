<?php

namespace Tests\Feature\Public;

use App\Models\Permission;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ZakatAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_zakat_page_loads_for_guests(): void
    {
        $this->get(route('zakat.index'))->assertOk()
            ->assertSee(__('zakat.disclaimer'))
            ->assertSee(__('zakat.warning_title'))
            ->assertSee(__('zakat.warning_body'))
            ->assertSee('name="debt_personal"', false)
            ->assertSee('name="shares_trading"', false)
            ->assertDontSee('name="basis"', false)
            ->assertDontSee('name="year"', false)
            ->assertDontSee('২.৫৭৭');
    }

    public function test_a_detailed_post_with_debts_is_computed_on_the_server_at_the_hijri_rate(): void
    {
        app(SettingService::class)->set(['silver_price_per_gram' => '100', 'zakat_sale_percent' => '100']);

        // 150,000 bank + 50,000 stock − 20,000 mahr = 180,000 net; always 2.5% → 4,500. An old 'year' field is ignored.
        $this->post(route('zakat.calculate'), ['bank' => '150000', 'inventory' => '50000', 'mahr' => '20000', 'year' => 'solar'])
            ->assertOk()
            ->assertViewHas('result', fn ($r) => $r['net'] === '180000.00' && $r['due'] === '4500.00' && $r['rule'] === 'cash_goods')
            ->assertSee('৪,৫০০.০০');
    }

    public function test_posting_values_returns_a_server_computed_result(): void
    {
        app(SettingService::class)->set(['silver_price_per_gram' => '100', 'zakat_sale_percent' => '100']);

        // 100,000 net, silver nisab 61,236 → due 2,500.
        $this->post(route('zakat.calculate'), ['cash' => '100000', 'basis' => 'cash_goods'])
            ->assertOk()
            ->assertSee('২,৫০০.০০');
    }

    public function test_without_an_admin_price_the_page_offers_a_price_field_and_uses_the_visitors_figure(): void
    {
        app(SettingService::class)->set(['silver_price_per_gram' => '', 'gold_price_per_gram' => '']);

        // The empty-rates page offers the visitor's own price field.
        $this->get(route('zakat.index'))->assertOk()->assertSee('name="custom_silver_rate"', false)->assertSee('name="custom_gold_rate"', false);

        // 100,000 net with the visitor's own silver price 90 → nisab 55,112.40 → due 2,500.
        $this->post(route('zakat.calculate'), ['cash' => '100000', 'basis' => 'cash_goods', 'custom_silver_rate' => '90'])
            ->assertOk()->assertSee('৫৫,১১২.৪০')->assertSee('২,৫০০.০০');

        // A gold price typed in the gold box is never used for the silver Nisab.
        $this->post(route('zakat.calculate'), ['cash' => '100000', 'basis' => 'cash_goods', 'custom_gold_rate' => '13000'])
            ->assertOk()->assertViewHas('result', fn ($r) => $r['nisab'] === null && $r['due'] === '0.00');

        // Once the admin sets a price the field is not offered any more.
        app(SettingService::class)->set(['silver_price_per_gram' => '100', 'gold_price_per_gram' => '8000']);
        $this->get(route('zakat.index'))->assertOk()->assertDontSee('name="custom_silver_rate"', false);
    }

    public function test_the_calculator_persists_nothing(): void
    {
        $this->post(route('zakat.calculate'), ['cash' => '50000', 'basis' => 'cash_goods'])->assertOk();

        $this->assertFalse(Schema::hasTable('zakat_calculations'));
    }

    public function test_admin_updates_zakat_rates_and_it_is_audited(): void
    {
        // Hand-typed prices are entered per ভরি and stored per gram.
        $this->actingAs($this->makeAdmin())->put(route('admin.zakat.prices'), [
            'metal_prices_auto' => '0',
            'gold_price_per_vori' => '209427', 'silver_price_per_vori' => '3383',
            'zakat_sale_percent' => '90',
            'currency_label' => '৳',
        ])->assertRedirect()->assertSessionHas('success');

        $s = app(SettingService::class);
        $this->assertSame('17954.9897', (string) $s->get('gold_price_per_gram'));
        $this->assertSame('90', (string) $s->get('zakat_sale_percent'));
        // …and shown back per ভরি.
        $this->actingAs($this->makeAdmin())->get(route('admin.zakat.edit'))->assertSee('value="209427"', false);
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.zakat_updated']);
    }

    public function test_admin_updates_the_about_bio_and_photo_and_it_shows_on_the_homepage(): void
    {
        Storage::fake('public');
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->put(route('admin.settings.about'), [
            'about_bio' => 'একজন শিক্ষক ও দাঈ।',
            'about_photo' => UploadedFile::fake()->image('ustaz.jpg'),
        ])->assertRedirect()->assertSessionHas('success');

        $settings = app(SettingService::class);
        // plain text typed without the editor's markup is stored as a safe paragraph
        $this->assertSame('<p>একজন শিক্ষক ও দাঈ।</p>', $settings->get('about_bio'));
        Storage::disk('public')->assertExists($settings->get('about_photo'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.about_updated']);

        $this->get(route('home'))->assertOk()->assertSee('একজন শিক্ষক ও দাঈ।');
    }

    public function test_replacing_the_about_photo_deletes_the_old_file(): void
    {
        Storage::fake('public');
        $admin = $this->makeAdmin();
        $old = UploadedFile::fake()->image('old.jpg')->store('about', 'public');
        app(SettingService::class)->set(['about_photo' => $old]);

        $this->actingAs($admin)->put(route('admin.settings.about'), [
            'about_bio' => 'বায়ো', 'about_photo' => UploadedFile::fake()->image('new.jpg'),
        ])->assertRedirect();

        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists(app(SettingService::class)->get('about_photo'));
    }

    public function test_the_about_section_is_hidden_when_no_bio_is_set(): void
    {
        $this->get(route('home'))->assertOk()->assertDontSee(__('public.about_heading'));
    }

    public function test_calendar_offset_is_bounded(): void
    {
        $admin = $this->makeAdmin();
        $base = ['calendar_latitude' => '23.8', 'calendar_longitude' => '90.4', 'calendar_timezone' => 'Asia/Dhaka'];

        $this->actingAs($admin)->put(route('admin.settings.calendar'), $base + ['hijri_offset_days' => '2'])
            ->assertSessionHasErrors('hijri_offset_days');
        $this->actingAs($admin)->put(route('admin.settings.calendar'), $base + ['hijri_offset_days' => '1'])
            ->assertSessionHasNoErrors();
    }

    public function test_settings_require_permission(): void
    {
        $this->actingAs($this->makeStudent())->get(route('admin.settings.edit'))->assertForbidden();

        $admin = $this->makeAdmin();
        $admin->roles()->first()->permissions()->detach(Permission::query()->where('name', 'settings.manage')->pluck('id'));
        $this->actingAs($admin->fresh())->get(route('admin.settings.edit'))->assertForbidden();
    }
}
