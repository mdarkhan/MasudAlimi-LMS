<?php

namespace Tests\Feature;

use App\Models\Book;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Page-speed details: the hero pattern is preloaded, and pictures are resized through Cloudflare only when switched on. */
class PageSpeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_homepage_preloads_its_hero_pattern_for_phones_and_larger_screens(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('rel="preload" as="image" href="'.asset('images/home/girih-pattern-sm.webp').'" media="(max-width: 640px)" fetchpriority="high"', false)
            ->assertSee('rel="preload" as="image" href="'.asset('images/home/girih-pattern.webp').'" media="(min-width: 641px)" fetchpriority="high"', false);
        $this->assertFileExists(public_path('images/home/girih-pattern-sm.webp'));
    }

    public function test_cdn_image_leaves_urls_alone_when_switched_off(): void
    {
        config(['media.cdn_resize' => false]);

        $this->assertSame('/storage/books/a.png', cdn_image('/storage/books/a.png', 320));
        $this->assertNull(cdn_srcset('/storage/books/a.png', [160, 320]));
        $this->assertNull(cdn_image(null, 320));
    }

    public function test_cdn_image_resizes_only_this_sites_own_files(): void
    {
        config(['media.cdn_resize' => true, 'app.url' => 'https://masudalimi.com']);

        $this->assertSame('/cdn-cgi/image/width=320,quality=80,fit=scale-down,format=auto/storage/books/a.png',
            cdn_image('https://masudalimi.com/storage/books/a.png', 320));
        $this->assertSame('/cdn-cgi/image/width=160,quality=80,fit=scale-down,format=auto/images/x.webp',
            cdn_image('/images/x.webp', 160));
        $this->assertSame('https://cdn.example.org/a.png', cdn_image('https://cdn.example.org/a.png', 320));
        $this->assertSame('/cdn-cgi/image/width=160,quality=80,fit=scale-down,format=auto/storage/a.png 160w, /cdn-cgi/image/width=320,quality=80,fit=scale-down,format=auto/storage/a.png 320w',
            cdn_srcset('/storage/a.png', [160, 320]));
    }

    public function test_a_book_cover_gets_resized_copies_and_keeps_the_original_to_fall_back_on(): void
    {
        config(['media.cdn_resize' => true]);
        $book = Book::factory()->create(['cover_path' => 'books/cover.png', 'is_published' => true]);
        $original = $book->coverUrl();

        $html = (string) $this->blade('<x-book.cover :book="$book" />', ['book' => $book]);

        $this->assertStringContainsString('srcset="'.cdn_image($original, 160).' 160w', $html);
        $this->assertStringContainsString('data-original="'.$original.'"', $html);
        $this->assertStringContainsString('src="'.cdn_image($original, 320).'"', $html);

        config(['media.cdn_resize' => false]);
        $plain = (string) $this->blade('<x-book.cover :book="$book" />', ['book' => $book]);
        $this->assertStringContainsString('src="'.$original.'"', $plain);
        $this->assertStringNotContainsString('srcset="', $plain);
    }

    public function test_pages_send_link_headers_for_their_css_and_js(): void
    {
        $this->get(route('home'))->assertOk()->assertHeader('Link');
    }

    public function test_every_arabic_font_file_the_pages_name_exists_on_this_site(): void
    {
        foreach ([route('quran.index'), route('quran.show', 2), route('quran.show', 1), route('hadith.index')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            preg_match_all('~fonts/arabic/[\w.-]+\.woff2~', $html, $files);

            $this->assertNotEmpty($files[0]);
            foreach (array_unique($files[0]) as $file) {
                $this->assertFileExists(public_path($file));
            }
        }
    }

    public function test_phones_get_a_lighter_header_picture_and_larger_screens_the_original(): void
    {
        config(['media.cdn_resize' => true]);
        $original = asset('images/quran/quran-rehal.webp');

        $this->get(route('quran.index'))->assertOk()
            ->assertSee('<source media="(max-width: 1023px)" srcset="'.cdn_image($original, 640, 60).'">', false)
            ->assertSee('<img src="'.$original.'"', false);

        config(['media.cdn_resize' => false]);
        $this->get(route('quran.index'))->assertOk()->assertDontSee('<source media="(max-width: 1023px)"', false);
    }

    public function test_a_long_surah_is_drawn_in_blocks_not_all_at_once(): void
    {
        $this->get(route('quran.show', 2))->assertOk()->assertSee('x-for="b in blocks"', false);
    }
}
