<?php

namespace Tests\Feature\Public;

use App\Models\Course;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Owner 2026-12-23: a short introduction under a course's title, and logout inside a menu. */
class LayoutFixesTest extends TestCase
{
    use RefreshDatabase;

    private function heroText(string $html): string
    {
        preg_match('/<p class="[^"]*line-clamp-3">(.*?)<\/p>/su', $html, $m);

        return $m[1] ?? '';
    }

    public function test_a_long_description_is_cut_under_the_title_but_stays_readable_in_full_below(): void
    {
        $long = implode(' ', array_map(fn ($i) => 'শব্দ'.$i, range(1, 40)));
        $course = Course::factory()->create(['is_published' => true, 'description' => $long]);
        $course->forceFill(['registration' => 'none'])->save();

        $html = $this->get(route('courses.show', $course))->assertOk()->getContent();

        $this->assertStringContainsString('শব্দ20…', $this->heroText($html));
        $this->assertStringNotContainsString('শব্দ21', $this->heroText($html));
        $this->assertStringContainsString('reg-details', $html);
        $this->assertStringContainsString('শব্দ40', substr($html, strpos($html, 'reg-details')));
    }

    public function test_a_short_description_is_shown_whole_and_only_once(): void
    {
        $course = Course::factory()->create(['is_published' => true, 'description' => 'ছোট বিবরণ']);

        $html = $this->get(route('courses.show', $course))->assertOk()->getContent();

        $this->assertSame('ছোট বিবরণ', $this->heroText($html));
        $this->assertStringNotContainsString('reg-details', $html);
    }

    public function test_the_header_shows_the_main_links_and_keeps_the_others_under_more_in_both_designs(): void
    {
        foreach (['glass', 'manuscript'] as $design) {
            app(SettingService::class)->set(['ui_design' => $design]);
            $html = $this->get(route('zakat.index'))->assertOk()->getContent();
            [$bar, $more] = explode('id="more-menu"', $html, 2);
            $more = substr($more, 0, strpos($more, '</nav>'));

            $this->assertStringContainsString('hidden lg:flex', $bar);
            foreach (['quran.index', 'hadith.index'] as $route) {
                $this->assertStringContainsString('href="'.route($route).'"', $bar);
                $this->assertStringNotContainsString('href="'.route($route).'"', $more);
            }
            foreach (['blog.index', 'zakat.index', 'ask-ustaz.show', 'contact.show'] as $route) {
                $this->assertStringContainsString('href="'.route($route).'"', $more);
            }
            $this->assertStringContainsString('aria-current="page"', $more);
        }
    }

    public function test_the_articles_link_joins_the_bar_only_once_an_article_is_public(): void
    {
        $post = \App\Models\Post::query()->create([
            'title' => 'একটি লেখা', 'slug' => 'ekti-lekha', 'body' => '<p>লেখা</p>', 'author_id' => $this->makeAdmin()->id,
            'post_category_id' => \App\Models\PostCategory::query()->firstOrCreate(['slug' => 'fatwa'], ['name' => 'ফতোয়া', 'is_active' => true])->id,
            'status' => \App\Models\Post::STATUS_PUBLISHED, 'published_at' => now()->addDay(),
        ]);
        foreach (['glass', 'manuscript'] as $design) {
            app(SettingService::class)->set(['ui_design' => $design]);
            // [in the bar, under "More"]
            $places = function (): array {
                $nav = explode('</nav>', explode('<nav class="hidden lg:flex', $this->get(route('zakat.index'))->assertOk()->getContent(), 2)[1], 2)[0];

                return array_map(fn (string $part) => str_contains($part, 'href="'.route('blog.index').'"'), explode('id="more-menu"', $nav, 2));
            };

            $post->forceFill(['published_at' => now()->addDay()])->save();
            $this->assertSame([false, true], $places(), $design);
            $post->forceFill(['published_at' => now()->subHour()])->save();
            $this->assertSame([true, false], $places(), $design);
        }
    }

    public function test_logout_is_inside_the_account_menu_and_the_phone_menu_in_both_designs(): void
    {
        foreach (['glass', 'manuscript'] as $design) {
            app(SettingService::class)->set(['ui_design' => $design]);
            foreach ([[$this->makeStudent(), 'student.dashboard'], [$this->makeAdmin(), 'admin.dashboard']] as [$user, $route]) {
                $html = $this->actingAs($user)->get(route($route))->assertOk()->getContent();
                $this->assertStringContainsString('id="account-menu"', $html);
                $this->assertSame(2, substr_count($html, 'action="'.route('logout').'"'));
            }
        }
    }
}
