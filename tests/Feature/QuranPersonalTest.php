<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Signed-in readers' Quran bookmarks and hifz progress. */
class QuranPersonalTest extends TestCase
{
    use RefreshDatabase;

    public function test_bookmarks_toggle(): void
    {
        $s = $this->makeStudent();

        $this->actingAs($s)->postJson(route('quran.bookmark'), ['surah' => 36, 'ayah' => 12])->assertJson(['bookmarked' => true]);
        $this->actingAs($s)->postJson(route('quran.bookmark'), ['surah' => 36, 'ayah' => 12])->assertJson(['bookmarked' => false]);
        $this->actingAs($s)->postJson(route('quran.bookmark'), ['surah' => 36, 'ayah' => 12])->assertJson(['bookmarked' => true]);
        $this->actingAs($s)->postJson(route('quran.bookmark'), ['surah' => 1, 'ayah' => 8])->assertStatus(422);   // Al-Fatiha has 7

        $this->actingAs($s)->get(route('quran.show', 36))->assertOk()->assertSee('\\u0022bookmarks\\u0022:[12]', false);
        $this->actingAs($s)->get(route('quran.mine'))->assertOk()->assertSee('৩৬:১২');
    }

    public function test_each_verse_is_memorised_on_its_own(): void
    {
        $s = $this->makeStudent();

        // Only verse 3 — verses 1 and 2 stay unmarked (owner 2026-12-11)
        $this->actingAs($s)->postJson(route('quran.hifz'), ['surah' => 112, 'ayah' => 3])->assertJson(['memorized' => true]);
        $this->assertSame([3], DB::table('quran_hifz_ayahs')->where('user_id', $s->id)->pluck('ayah')->all());
        $this->actingAs($s)->get(route('quran.show', 112))->assertOk()->assertSee('\\u0022memorized\\u0022:[3]', false);
        $this->actingAs($s)->get(route('quran.mine'))->assertOk()->assertSee('১/৪');

        // Tapping it again removes the mark
        $this->actingAs($s)->postJson(route('quran.hifz'), ['surah' => 112, 'ayah' => 3])->assertJson(['memorized' => false]);
        $this->assertSame(0, DB::table('quran_hifz_ayahs')->count());

        // Verse numbers are checked against the surah
        $this->actingAs($s)->postJson(route('quran.hifz'), ['surah' => 112, 'ayah' => 5])->assertStatus(422);

        // Whole surah at once, then cleared
        $this->actingAs($s)->postJson(route('quran.hifz.surah'), ['surah' => 112, 'all' => true])->assertJson(['ayahs' => [1, 2, 3, 4]]);
        $this->actingAs($s)->get(route('quran.mine'))->assertOk()->assertSee('৪/৪');
        $this->actingAs($s)->postJson(route('quran.hifz.surah'), ['surah' => 112, 'all' => false])->assertJson(['ayahs' => []]);
        $this->assertSame(0, DB::table('quran_hifz_ayahs')->count());
    }

    public function test_old_up_to_n_progress_becomes_verses_one_to_n(): void
    {
        $s = $this->makeStudent();
        $migration = require database_path('migrations/2026_12_11_000100_quran_hifz_per_ayah.php');
        $migration->down();   // back to the old "up to N" table
        DB::table('quran_hifz')->insert(['user_id' => $s->id, 'surah' => 1, 'memorized' => 5, 'updated_at' => now()]);

        $migration->up();

        $this->assertSame([1, 2, 3, 4, 5], DB::table('quran_hifz_ayahs')->where('user_id', $s->id)->where('surah', 1)->orderBy('ayah')->pluck('ayah')->map(fn ($a) => (int) $a)->all());
    }

    public function test_guests_get_no_personal_tools(): void
    {
        $this->get(route('quran.show', 36))->assertOk()->assertSee('\\u0022me\\u0022:null', false);
        $this->postJson(route('quran.bookmark'), ['surah' => 36, 'ayah' => 1])->assertUnauthorized();
        $this->postJson(route('quran.hifz.surah'), ['surah' => 1, 'memorised' => true])->assertUnauthorized();
        $this->assertSame(0, DB::table('quran_hifz_ayahs')->count());
    }

    public function test_every_personal_route_is_hidden_when_the_feature_is_off(): void
    {
        $s = $this->makeStudent();
        app(\App\Services\Settings\SettingService::class)->set(['feature_quran_bookmarks' => false]);

        $this->actingAs($s)->postJson(route('quran.bookmark'), ['surah' => 36, 'ayah' => 1])->assertNotFound();
        $this->actingAs($s)->postJson(route('quran.hifz'), ['surah' => 1, 'ayah' => 1])->assertNotFound();
        $this->actingAs($s)->postJson(route('quran.hifz.surah'), ['surah' => 1, 'memorised' => true])->assertNotFound();
        $this->assertSame(0, DB::table('quran_hifz_ayahs')->count());
    }
}
