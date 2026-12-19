<?php

namespace Tests\Feature;

use App\Mail\AccountMail;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Search engines + AI search (sitemap, robots, llms.txt, structured data, verification) and the monthly report. */
class SeoAndReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sitemap_lists_every_surah_and_robots_welcomes_ai_search(): void
    {
        $xml = $this->get(route('sitemap'))->assertOk()->getContent();
        $this->assertStringContainsString(route('quran.show', 114), $xml);
        $this->assertStringContainsString(route('quran.index'), $xml);

        $robots = $this->get(route('robots'))->assertOk()->getContent();
        $this->assertStringContainsString('User-agent: OAI-SearchBot', $robots);
        $this->assertStringContainsString('User-agent: Claude-SearchBot', $robots);
        $this->assertStringContainsString('Disallow: /admin', $robots);

        $this->get(route('llms'))->assertOk()->assertSee('মাসউদ আলিমী')->assertSee(route('quran.index'));
    }

    public function test_pages_carry_share_image_structured_data_and_verification_codes(): void
    {
        app(SettingService::class)->set(['google_site_verification' => 'abc-123_XYZ']);
        $html = $this->get(route('quran.show', 36))->assertOk()->getContent();

        $this->assertStringContainsString('images/logos/emblem/og.jpg', $html); // the share image follows the chosen logo
        $this->assertStringContainsString('application/ld+json', $html);
        $this->assertStringContainsString('BreadcrumbList', $html);
        $this->assertStringContainsString('<meta name="google-site-verification" content="abc-123_XYZ">', $html);
        $this->assertStringContainsString('৮৩ আয়াত', $html);   // a surah-specific description

        // Only a bare code is accepted — never markup.
        $this->actingAs($this->makeAdmin())->put(route('admin.settings.general'), ['google_site_verification' => '"><script>'])->assertSessionHasErrors('google_site_verification');
    }

    private function publishedPost(int $n = 1): \App\Models\Post
    {
        $category = \App\Models\PostCategory::query()->firstOrCreate(['slug' => 'fatwa'], ['name' => 'ফতোয়া', 'is_active' => true]);

        return \App\Models\Post::query()->create([
            'slug' => 'seo-post-'.$n, 'title' => 'এসইও পোস্ট '.$n, 'post_category_id' => $category->id,
            'body' => '<p>বিষয়বস্তু</p>', 'author_id' => $this->makeAdmin()->id,
            'status' => \App\Models\Post::STATUS_PUBLISHED, 'published_at' => now()->subDay(),
        ]);
    }

    public function test_sign_in_pages_and_search_stay_out_of_the_index(): void
    {
        foreach ([route('login'), route('register'), route('password.request'), route('search.index').'?q=x'] as $url) {
            $this->get($url)->assertOk()->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        }
        $this->get(route('home'))->assertDontSee('noindex', false);
    }

    public function test_a_book_page_has_a_meta_description_and_posts_are_typed_as_articles(): void
    {
        $book = \App\Models\Book::factory()->create(['is_published' => true, 'details' => '<p>বইয়ের   সংক্ষিপ্ত পরিচয়</p>']);
        $this->get(route('books.show', $book))->assertOk()
            ->assertSee('<meta name="description" content="বইয়ের সংক্ষিপ্ত পরিচয়">', false)
            ->assertSee('<meta property="og:description" content="বইয়ের সংক্ষিপ্ত পরিচয়">', false);

        $post = $this->publishedPost();
        $html = $this->get(route('blog.show', $post))->assertOk()->getContent();
        $this->assertStringContainsString('<meta property="og:type" content="article">', $html);
        $this->assertStringContainsString('"@type":"Article"', $html);
        $this->assertStringContainsString('"datePublished"', $html);
    }

    public function test_blog_pages_canonicalise_to_themselves_and_search_results_are_noindex(): void
    {
        foreach (range(1, 11) as $n) {
            $this->publishedPost($n);
        }

        $this->get(route('blog.index'))->assertSee('<link rel="canonical" href="'.route('blog.index').'">', false);
        $this->get(route('blog.index', ['page' => 2]))->assertSee('<link rel="canonical" href="'.route('blog.index', ['page' => 2]).'">', false);
        $this->get(route('blog.index', ['q' => 'x']))->assertSee('noindex, nofollow', false);
    }

    public function test_robots_repeats_the_private_areas_for_ai_bots_and_the_sitemap_dates_the_index_pages(): void
    {
        $this->publishedPost();

        $robots = $this->get(route('robots'))->getContent();
        $aiGroup = substr($robots, strpos($robots, 'User-agent: OAI-SearchBot'));
        foreach (['/exams', '/results', '/profile', '/certificates'] as $path) {
            $this->assertStringContainsString('Disallow: '.$path, $aiGroup);
        }
        // noindex pages are not blocked: a robots.txt block would hide their noindex tag from crawlers.
        $this->assertStringNotContainsString('Disallow: /login', $robots);

        $this->assertMatchesRegularExpression('#<loc>'.preg_quote(route('home'), '#').'</loc><lastmod>#', $this->get(route('sitemap'))->getContent());
    }

    public function test_hardening_defaults_private_disk_not_served_and_cheap_posts_throttled(): void
    {
        $this->assertFalse((bool) config('filesystems.disks.local.serve'));
        $this->put('/storage/anything.txt', ['x' => 1])->assertNotFound();

        foreach (['locale.update', 'zakat.calculate'] as $name) {
            $this->assertContains('throttle:60,1', app('router')->getRoutes()->getByName($name)->gatherMiddleware());
        }
    }

    public function test_the_monthly_report_goes_once_to_the_staff_address(): void
    {
        Mail::fake();
        app(SettingService::class)->set(['admin_notify_emails' => 'staff@example.test']);
        $this->makeSuperAdmin();

        $this->artisan('reports:monthly', ['--month' => '2026-11'])->assertSuccessful();
        $this->artisan('reports:monthly', ['--month' => '2026-11'])->assertSuccessful();

        Mail::assertSent(AccountMail::class, 1);
        Mail::assertSent(AccountMail::class, fn ($m) => $m->hasTo('staff@example.test') && isset($m->facts['সক্রিয় শিক্ষার্থী']));
    }
}
