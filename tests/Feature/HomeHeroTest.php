<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The homepage heading and the line under it: built-in text unless staff set their own, per language. */
class HomeHeroTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_built_in_heading_shows_until_staff_set_their_own(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee(__('public.hero_title_emphasis'))
            ->assertSee(route('quran.index'), false)
            ->assertSee(route('login'), false);

        $this->actingAs($this->makeSuperAdmin())->put(route('admin.settings.general'), [
            'hero_title_pre_bn' => 'দ্বীনের পথে ',
            'hero_title_emphasis_bn' => 'চলুন একসাথে শিখি',
            'hero_subtitle_bn' => 'আমাদের নতুন পরিচিতি লাইন',
        ])->assertRedirect();

        auth()->logout();
        $this->get(route('home'))->assertOk()
            ->assertSee('দ্বীনের পথে')
            ->assertSee('চলুন একসাথে শিখি')
            ->assertSee('আমাদের নতুন পরিচিতি লাইন')
            ->assertDontSee(__('public.hero_title_emphasis'));
    }

    public function test_the_english_interface_keeps_its_own_text(): void
    {
        $this->actingAs($this->makeSuperAdmin())->put(route('admin.settings.general'), [
            'hero_title_emphasis_bn' => 'শুধু বাংলা',
        ])->assertRedirect();

        auth()->logout();
        $this->withSession(['locale' => 'en'])->get(route('home'))->assertOk()
            ->assertSee(trans('public.hero_title_emphasis', [], 'en'))
            ->assertDontSee('শুধু বাংলা');
    }
}
