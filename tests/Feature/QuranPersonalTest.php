<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Signed-in readers' Quran bookmarks and hifz progress. */
class QuranPersonalTest extends TestCase
{
    use RefreshDatabase;

    public function test_bookmarks_toggle_and_hifz_is_clamped_to_the_surah(): void
    {
        $s = $this->makeStudent();

        $this->actingAs($s)->postJson(route('quran.bookmark'), ['surah' => 36, 'ayah' => 12])->assertJson(['bookmarked' => true]);
        $this->actingAs($s)->postJson(route('quran.bookmark'), ['surah' => 36, 'ayah' => 12])->assertJson(['bookmarked' => false]);
        $this->actingAs($s)->postJson(route('quran.bookmark'), ['surah' => 36, 'ayah' => 12])->assertJson(['bookmarked' => true]);
        $this->actingAs($s)->postJson(route('quran.bookmark'), ['surah' => 1, 'ayah' => 8])->assertStatus(422);   // Al-Fatiha has 7

        $this->actingAs($s)->postJson(route('quran.hifz'), ['surah' => 112, 'memorized' => 99])->assertJson(['memorized' => 4]);
        $this->actingAs($s)->get(route('quran.mine'))->assertOk()->assertSee('৩৬:১২')->assertSee('৪/৪');
        $this->actingAs($s)->get(route('quran.show', 36))->assertOk()->assertSee('\\u0022bookmarks\\u0022:[12]', false);

        $this->actingAs($s)->postJson(route('quran.hifz'), ['surah' => 112, 'memorized' => 0]);
        $this->assertSame(0, DB::table('quran_hifz')->count());
    }

    public function test_guests_get_no_personal_tools(): void
    {
        $this->get(route('quran.show', 36))->assertOk()->assertSee('\\u0022me\\u0022:null', false);
        $this->postJson(route('quran.bookmark'), ['surah' => 36, 'ayah' => 1])->assertUnauthorized();
    }
}
