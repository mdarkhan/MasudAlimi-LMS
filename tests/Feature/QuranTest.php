<?php

namespace Tests\Feature;

use App\Support\QuranMeta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The Quran pages are a shell: the browser streams text and audio from Al Quran Cloud; the server stores nothing. */
class QuranTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_surah_list_and_a_surah_open_for_anyone(): void
    {
        Http::preventStrayRequests();   // the server itself never calls the API

        $this->get(route('quran.index'))->assertOk()
            ->assertSee(__('quran.title'))
            ->assertSee('quranIndex', false)
            ->assertSee("font-family: 'Amiri Quran'", false)
            ->assertDontSee('fonts.googleapis.com', false);   // the font is our own file

        $this->get(route('quran.show', 36))->assertOk()
            ->assertSee(QuranMeta::bnName(36))
            ->assertSee('quranReader', false)
            ->assertSee(__('quran.tajweed_rules'))
            ->assertSee(__('quran.tj_q'));
    }

    public function test_only_the_114_surahs_exist(): void
    {
        $this->get('/quran/0')->assertNotFound();
        $this->get('/quran/115')->assertNotFound();
        $this->get('/quran/abc')->assertNotFound();
        $this->assertCount(114, QuranMeta::BN_NAMES);
    }

    public function test_a_verse_has_a_short_link_that_opens_its_surah(): void
    {
        $this->assertSame(url('/quran/2/282'), route('quran.verse', [2, 282]));
        $this->get('/quran/2/282')->assertOk()->assertViewHas('startAyah', 282)
            ->assertSee('<link rel="canonical" href="'.route('quran.show', 2).'"', false);
        $this->get('/quran/2/287')->assertNotFound();   // al-Baqara has 286 verses
        $this->get('/quran/1/0')->assertNotFound();
    }

    public function test_the_public_menu_links_to_it(): void
    {
        $this->get(route('home'))->assertOk()->assertSee(route('quran.index'), false)->assertSee(__('nav.quran'));
    }

    public function test_the_super_admin_picks_the_quran_heading_colour(): void
    {
        $this->get(route('quran.show', 1))->assertSee('quran-accent-gold_dark', false);   // default

        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->put(route('admin.appearance.update'), [
            'ui_design' => 'glass', 'ui_palette' => 'malachite', 'ui_palette_public' => 'malachite', 'quran_accent' => 'green',
        ])->assertRedirect();

        $this->get(route('quran.index'))->assertSee('quran-accent-green', false);
        $this->actingAs($super)->put(route('admin.appearance.update'), [
            'ui_design' => 'glass', 'ui_palette' => 'malachite', 'ui_palette_public' => 'malachite', 'quran_accent' => 'neon',
        ])->assertSessionHasErrors('quran_accent');
    }

    public function test_the_super_admin_picks_the_verse_marker_design(): void
    {
        $this->get(route('quran.show', 1))->assertViewHas('mark', 'classic');

        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->get(route('admin.appearance.edit'))->assertOk()
            ->assertSee('id="am-medallion"', false)->assertSee('am-cloud', false);
        $this->actingAs($super)->put(route('admin.appearance.update'), [
            'ui_design' => 'glass', 'ui_palette' => 'malachite', 'ui_palette_public' => 'malachite', 'quran_ayah_mark' => 'medallion',
        ])->assertRedirect();

        $this->get(route('quran.show', 1))->assertViewHas('mark', 'medallion')->assertSee('id="am-medallion"', false);
        $this->actingAs($super)->put(route('admin.appearance.update'), [
            'ui_design' => 'glass', 'ui_palette' => 'malachite', 'ui_palette_public' => 'malachite', 'quran_ayah_mark' => 'star',
        ])->assertSessionHasErrors('quran_ayah_mark');
    }

    public function test_the_reader_offers_three_scripts_and_the_verse_medallion(): void
    {
        $this->get(route('quran.show', 2))->assertOk()
            ->assertSee(__('quran.script_uthmani'))
            ->assertSee(__('quran.script_indopak'))
            ->assertSee(__('quran.script_tajweed'))
            ->assertSee('quranReader', false)
            ->assertSee(__('quran.show_meaning'));
    }
}
