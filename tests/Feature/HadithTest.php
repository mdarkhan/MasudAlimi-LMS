<?php

namespace Tests\Feature;

use App\Services\Settings\SettingService;
use App\Support\HadithMeta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The hadith pages are a shell: the browser fetches every hadith from jsDelivr; the server stores and calls nothing. */
class HadithTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_collections_a_book_and_a_chapter_open_for_anyone(): void
    {
        Http::preventStrayRequests();   // the server itself never calls the hadith API

        $this->get(route('hadith.index'))->assertOk()
            ->assertSee(__('hadith.title'))
            ->assertSee('সহীহ বুখারী')
            ->assertSee('চল্লিশ হাদীস')
            ->assertSee(route('hadith.book', 'tirmidhi'), false)
            ->assertSee(__('hadith.source'));

        $this->get(route('hadith.book', 'bukhari'))->assertOk()
            ->assertSee('hadithBook', false)
            ->assertSee('ওহীর সূচনা')
            ->assertSee(route('hadith.chapter', ['bukhari', 97]), false)
            ->assertSee(__('hadith.search'));

        $this->get(route('hadith.chapter', ['bukhari', 2]))->assertOk()
            ->assertSee('hadithChapter', false)
            ->assertSee('ঈমান')
            ->assertSee('fawazahmed0', false)
            ->assertSee("font-family: 'Amiri'", false)
            ->assertDontSee('fonts.googleapis.com', false)   // the font is our own file
            ->assertSee(route('hadith.chapter', ['bukhari', 3]), false);   // next chapter
    }

    public function test_only_known_books_and_chapters_exist(): void
    {
        $this->get('/hadith/qudsi')->assertNotFound();          // no Bengali edition
        $this->get('/hadith/bukhari/98')->assertNotFound();
        $this->get('/hadith/muslim/0')->assertOk();              // Muslim's introduction is chapter 0
        $this->get('/hadith/nawawi/2')->assertNotFound();
        $this->get('/hadith/bukhari/abc')->assertNotFound();
        $this->assertCount(8, HadithMeta::BOOKS);
        $this->assertSame(42, HadithMeta::count('nawawi'));
    }

    public function test_every_book_has_bengali_chapter_titles(): void
    {
        $problems = [];
        foreach (HadithMeta::SECTIONS as $book => $chapters) {
            if (! isset(HadithMeta::BOOKS[$book])) {
                $problems[] = "$book: unknown book";
            }
            foreach ($chapters as $n => [$bn, $en, $count]) {
                if (! preg_match('/[\x{0980}-\x{09FF}]/u', $bn) || $en === '' || $count < 1) {
                    $problems[] = "$book/$n";
                }
            }
        }
        $this->assertSame([], $problems);
    }

    public function test_the_english_interface_keeps_the_hadith_content(): void
    {
        $this->withSession(['locale' => 'en'])->get(route('hadith.book', 'muslim'))->assertOk()
            ->assertSee('Sahih Muslim')
            ->assertSee('Chapters');
    }

    public function test_the_menu_sitemap_and_llms_list_it(): void
    {
        $this->get(route('home'))->assertSee(route('hadith.index'), false)->assertSee(__('nav.hadith'));

        $xml = $this->get(route('sitemap'))->assertOk()->getContent();
        $this->assertStringContainsString(route('hadith.index'), $xml);
        $this->assertStringContainsString(route('hadith.book', 'ibnmajah'), $xml);
        $this->assertStringContainsString(route('hadith.chapter', ['malik', 61]).'<', $xml);

        $this->get(route('llms'))->assertOk()->assertSee(route('hadith.index'), false);
    }

    public function test_switching_it_off_hides_the_pages_menu_and_sitemap(): void
    {
        app(SettingService::class)->set(['feature_hadith' => false]);

        $this->get(route('hadith.index'))->assertNotFound();
        $this->get('/hadith/bukhari')->assertNotFound();
        $this->get('/hadith/bukhari/1')->assertNotFound();
        $this->get(route('home'))->assertDontSee(route('hadith.index'), false);
        $this->assertStringNotContainsString('/hadith', $this->get(route('sitemap'))->getContent());
        $this->assertStringNotContainsString('/hadith', $this->get(route('llms'))->getContent());
    }

    public function test_the_content_security_policy_already_allows_the_source(): void
    {
        $csp = $this->get(route('hadith.chapter', ['bukhari', 1]))->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression('/connect-src[^;]*https:\/\/cdn\.jsdelivr\.net/', $csp);
        // the fallback when jsDelivr refuses a file (its 150 MB repository limit)
        $this->assertMatchesRegularExpression('/connect-src[^;]*https:\/\/raw\.githubusercontent\.com/', $csp);
        $this->assertMatchesRegularExpression('/style-src[^;]*https:\/\/fonts\.googleapis\.com/', $csp);
        $this->assertMatchesRegularExpression('/font-src[^;]*https:\/\/fonts\.gstatic\.com/', $csp);
    }

    public function test_bukhari_and_muslim_carry_a_collection_sahih_tag_but_not_muslims_introduction(): void
    {
        $tag = 'সংকলনের সব হাদীস সহীহ';
        $this->get(route('hadith.chapter', ['bukhari', 1]))->assertOk()->assertSee($tag);
        $this->get(route('hadith.chapter', ['muslim', 1]))->assertOk()->assertSee($tag);
        $this->get(route('hadith.chapter', ['muslim', 0]))->assertOk()->assertDontSee($tag);
        $this->get(route('hadith.chapter', ['abudawud', 1]))->assertOk()->assertDontSee($tag);   // graded per hadith instead
    }

    public function test_the_super_admin_chooses_the_dome_badge_and_every_hadith_page_follows(): void
    {
        $this->get(route('hadith.index'))->assertOk()->assertSee('hd-classic', false)->assertDontSee('hd-nabawi', false);

        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->get(route('admin.appearance.edit'))->assertOk()
            ->assertSee('id="hd-preview-classic"', false)->assertSee('id="hd-preview-nabawi"', false);
        $this->actingAs($super)->put(route('admin.appearance.update'), [
            'ui_design' => 'glass', 'ui_palette' => 'malachite', 'ui_palette_public' => 'malachite', 'hadith_dome' => 'nabawi',
        ])->assertRedirect();

        foreach ([route('hadith.index'), route('hadith.book', 'bukhari'), route('hadith.chapter', ['bukhari', 1])] as $url) {
            $this->get($url)->assertOk()->assertSee('hd-nabawi', false)->assertSee('id="hd-dome"', false);
        }

        $this->actingAs($super)->put(route('admin.appearance.update'), [
            'ui_design' => 'glass', 'ui_palette' => 'malachite', 'ui_palette_public' => 'malachite', 'hadith_dome' => 'onion',
        ])->assertSessionHasErrors('hadith_dome');
    }

    public function test_the_header_uses_the_night_artwork_on_every_hadith_list_page(): void
    {
        $this->assertFileExists(public_path('images/hadith/masjid-nabawi-night.webp'));
        $this->get(route('hadith.index'))->assertOk()->assertSee('images/hadith/masjid-nabawi-night.webp', false);
        $this->get(route('hadith.book', 'muslim'))->assertOk()->assertSee('images/hadith/masjid-nabawi-night.webp', false);
    }
}
