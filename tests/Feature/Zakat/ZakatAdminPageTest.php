<?php

namespace Tests\Feature\Zakat;

use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Admin → যাকাত (owner 2026-12-20): one page for prices, the printed statement's options and the Zakat day. */
class ZakatAdminPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_zakat_page_has_prices_print_options_and_the_zakat_day_and_the_settings_page_no_longer_does(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.zakat.edit'))->assertOk()
            ->assertSee(__('zakat.admin_prices'))
            ->assertSee(__('zakat.admin_print'))
            ->assertSee(__('zakat.admin_print_sign'))
            ->assertSee(__('zakat.admin_day'))
            ->assertSee(route('admin.zakat.sync'), false);
        // The sidebar links to it.
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertSee(route('admin.zakat.edit'), false);
        // Zakat moved out of the general settings page.
        $this->actingAs($admin)->get(route('admin.settings.edit'))->assertOk()->assertDontSee(route('admin.zakat.prices'), false);

        $this->actingAs($this->makeStudent())->get(route('admin.zakat.edit'))->assertForbidden();
    }

    public function test_print_options_are_saved_audited_and_shape_the_public_page(): void
    {
        // Defaults: the name field and the signature box are on, with the suggested wording.
        $this->get(route('zakat.index'))->assertOk()
            ->assertSee(__('zakat.print_name_ph'))
            ->assertSee('class="zp-sign"', false)
            ->assertSee(__('zakat.p_sign'));

        $this->actingAs($this->makeAdmin())->put(route('admin.zakat.print'), [
            'zakat_print_name' => '1', 'zakat_print_sign' => '1',
            'zakat_sign_title' => 'যাচাইকারী', 'zakat_sign_label' => 'আলেমের স্বাক্ষর',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.zakat_print_updated']);
        auth()->logout();

        $this->get(route('zakat.index'))->assertSee('আলেমের স্বাক্ষর')->assertSee('যাচাইকারী')->assertDontSee(__('zakat.p_sign'));

        // Both off: no name field, no signature box, and the payable box spans the row.
        $this->actingAs($this->makeAdmin())->put(route('admin.zakat.print'), [
            'zakat_print_name' => '0', 'zakat_print_sign' => '0', 'zakat_sign_title' => '', 'zakat_sign_label' => '',
        ])->assertRedirect();
        auth()->logout();
        $this->assertFalse((bool) app(SettingService::class)->get('zakat_print_sign'));

        $this->get(route('zakat.index'))->assertOk()
            ->assertDontSee(__('zakat.print_name_ph'))
            ->assertDontSee('class="zp-sign"', false)
            ->assertDontSee('আলেমের স্বাক্ষর')
            ->assertSee('zp-due zp-wide', false);
    }

    public function test_the_privacy_line_is_gone_from_the_print(): void
    {
        $this->get(route('zakat.index'))->assertOk()->assertDontSee('zp-private', false)
            // The Zakat day picked on the page is printed in the "Zakat year" cell.
            ->assertSee(__('zakat.p_zakat_day'))
            ->assertSee("dispatchEvent(new CustomEvent('zakat-day'", false);
    }

    public function test_the_zakat_day_picker_opens_on_the_hijri_calendar(): void
    {
        app(SettingService::class)->set(['hijri_offset_days' => -1]);

        $this->get(route('zakat.index'))->assertOk()
            ->assertSee('data-calendar="hijri"', false)
            ->assertSee('data-hijri-offset="-1"', false)
            ->assertSee('রবিউল আউয়াল', false);
    }

    public function test_the_signature_image_and_date_seal_print_and_the_signature_can_be_replaced_and_reset(): void
    {
        Storage::fake(config('filesystems.uploads_disk'));
        $base = ['zakat_print_name' => '1', 'zakat_print_sign' => '1', 'zakat_sign_image_on' => '1', 'zakat_sign_seal' => '1'];

        // Default: the bundled signature and the seal (dated by the browser at print time).
        $this->get(route('zakat.index'))->assertOk()
            ->assertSee('images/zakat/signature-default.png', false)
            ->assertSee('x-text="sealDay()"', false)
            ->assertSee(__('zakat.seal_bottom'));

        // An upload replaces it.
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->put(route('admin.zakat.print'), $base + [
            'sign_image' => UploadedFile::fake()->image('sign.png', 600, 240),
        ])->assertSessionHasNoErrors();
        $path = app(SettingService::class)->get('zakat_sign_image');
        $this->assertStringStartsWith('zakat/', $path);
        Storage::disk(config('filesystems.uploads_disk'))->assertExists($path);
        $this->get(route('zakat.index'))->assertSee($path, false)->assertDontSee('signature-default.png', false);

        // Not an image → refused.
        $this->actingAs($admin)->put(route('admin.zakat.print'), $base + [
            'sign_image' => UploadedFile::fake()->create('sign.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('sign_image');

        // Reset: back to the default, the upload is deleted.
        $this->actingAs($admin)->put(route('admin.zakat.print'), $base + ['sign_image_reset' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('', app(SettingService::class)->get('zakat_sign_image'));
        Storage::disk(config('filesystems.uploads_disk'))->assertMissing($path);

        // Both can be switched off: the box stays blank for a hand signature.
        $this->actingAs($admin)->put(route('admin.zakat.print'), ['zakat_print_sign' => '1', 'zakat_sign_image_on' => '0', 'zakat_sign_seal' => '0']);
        $this->get(route('zakat.index'))->assertOk()->assertSee('class="zp-sign"', false)
            ->assertDontSee('signature-default.png', false)->assertDontSee('x-text="sealDay()"', false);
    }
}
