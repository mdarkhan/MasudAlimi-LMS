<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A person's name follows the interface language when an English name is on file. */
class BilingualNamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_display_name_follows_the_locale_and_falls_back_to_bengali(): void
    {
        $both = new User(['name' => 'মোঃ হাসান', 'name_en' => 'Md Hasan', 'guardian_name' => 'করিম', 'guardian_name_en' => 'Karim']);
        $bnOnly = new User(['name' => 'আব্দুল্লাহ']);

        app()->setLocale('bn');
        $this->assertSame('মোঃ হাসান', $both->display_name);
        $this->assertSame('করিম', $both->guardian_display_name);

        app()->setLocale('en');
        $this->assertSame('Md Hasan', $both->display_name);
        $this->assertSame('Karim', $both->guardian_display_name);
        $this->assertSame('আব্দুল্লাহ', $bnOnly->display_name);
    }

    public function test_the_student_dashboard_greets_in_the_chosen_language(): void
    {
        $s = $this->makeStudent(['name' => 'মোঃ হাসান', 'name_en' => 'Md Hasan', 'locale' => 'en']);
        $this->actingAs($s)->get(route('student.dashboard'))->assertOk()->assertSee('Md Hasan');

        $s->forceFill(['locale' => 'bn'])->save();
        $this->actingAs($s->fresh())->get(route('student.dashboard'))->assertOk()->assertSee('মোঃ হাসান');
    }
}
