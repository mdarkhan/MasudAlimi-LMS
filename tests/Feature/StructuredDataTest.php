<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Course;
use App\Models\Lesson;
use App\Services\Settings\SettingService;
use App\Support\QuranMeta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** What a crawler that runs no JavaScript gets: valid JSON-LD, real links, useful titles and descriptions. */
class StructuredDataTest extends TestCase
{
    use RefreshDatabase;

    /** Every JSON-LD block of a page, decoded. Fails on broken JSON or a missing @context. @return list<array<string, mixed>> */
    private function jsonLd(string $url): array
    {
        $html = $this->get($url)->assertOk()->getContent();
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $this->assertNotEmpty($m[1], $url);

        return array_map(function (string $json) use ($url) {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('https://schema.org', $data['@context'] ?? null, $url);

            return $data;
        }, $m[1]);
    }

    /** @param list<array<string, mixed>> $blocks @return array<string, mixed> */
    private function ofType(array $blocks, string $type): array
    {
        return collect($blocks)->firstWhere('@type', $type) ?? $this->fail("No {$type} block");
    }

    private function course(array $with = []): Course
    {
        return Course::query()->create($with + ['slug' => 'seo-course', 'title' => 'সীরাত', 'sort_order' => 1, 'is_published' => true, 'free_lessons' => 1]);
    }

    public function test_no_blade_file_spells_the_schema_context_itself(): void
    {
        // Blade compiles a bare @context as its own directive, which silently broke every schema block once.
        foreach (\Illuminate\Support\Facades\File::allFiles(resource_path('views')) as $file) {
            $this->assertStringNotContainsString("'@context'", $file->getContents(), $file->getRelativePathname());
        }
    }

    public function test_every_kind_of_public_page_has_valid_structured_data(): void
    {
        foreach ([route('home'), route('zakat.index'), route('quran.index'), route('quran.show', 36), route('hadith.index'), route('hadith.chapter', ['bukhari', 1])] as $url) {
            $graph = collect($this->jsonLd($url)[0]['@graph'] ?? collect($this->jsonLd($url))->firstWhere('@graph')['@graph']);
            $this->assertEqualsCanonicalizing(['Organization', 'WebSite', 'Person'], $graph->pluck('@type')->all(), $url);
        }

        $trail = $this->ofType($this->jsonLd(route('hadith.chapter', ['bukhari', 1])), 'BreadcrumbList');
        $this->assertSame([1, 2, 3, 4], array_column($trail['itemListElement'], 'position'));
        foreach (['quran.index', 'hadith.index', 'zakat.index', 'blog.index'] as $name) {
            $this->assertCount(2, $this->ofType($this->jsonLd(route($name)), 'BreadcrumbList')['itemListElement'], $name);
        }
    }

    public function test_books_and_courses_describe_themselves(): void
    {
        $book = Book::factory()->create(['is_published' => true, 'author' => 'লেখক এক | মাসউদ আলিমী', 'page_count' => 120]);
        $data = $this->ofType($this->jsonLd(route('books.show', $book)), 'Book');
        $this->assertSame(['লেখক এক', 'মাসউদ আলিমী'], array_column($data['author'], 'name'));
        $this->assertSame(120, $data['numberOfPages']);

        $course = $this->course();
        $data = $this->ofType($this->jsonLd(route('courses.show', $course)), 'Course');
        $this->assertNotSame('', $data['description']);
        $this->assertArrayNotHasKey('offers', $data);   // nothing set, nothing claimed

        $course->update(['is_free' => true]);
        $this->assertSame('Free', $this->ofType($this->jsonLd(route('courses.show', $course)), 'Course')['offers']['category']);
    }

    public function test_the_surah_list_and_heading_are_in_the_page_without_javascript(): void
    {
        $this->assertCount(QuranMeta::SURAHS, QuranMeta::surahs());
        foreach (QuranMeta::surahs() as $i => $s) {
            $this->assertSame([$i + 1, QuranMeta::AYAHS[$i + 1]], [$s['n'], $s['ayahs']]);
        }

        $html = $this->get(route('quran.index'))->assertOk()->getContent();
        foreach (range(1, QuranMeta::SURAHS) as $n) {
            $this->assertStringContainsString('href="'.route('quran.show', $n).'"', $html);
        }

        $this->get(route('quran.show', 36))
            ->assertSee('<title>সূরা ইয়াসীন: আরবি, বাংলা অর্থ ও তিলাওয়াত — মাসউদ আলিমী</title>', false)
            ->assertSee(QuranMeta::surahs()[35]['ar']);
    }

    public function test_a_course_without_a_description_still_gets_one_and_a_written_one_wins(): void
    {
        $course = $this->course();
        $lesson = Lesson::query()->create(['course_id' => $course->id, 'slug' => 'seo-lesson', 'title' => 'প্রথম পাঠ', 'sort_order' => 1, 'is_published' => true, 'description' => 'ভূমিকা']);

        $this->assertSame('সীরাত — মাসউদ আলিমীর কোর্স। মোট ১টি ক্লাস। প্রথম ১টি ক্লাস সবার জন্য খোলা।', $course->seoDescription());
        $this->get(route('courses.lesson', [$course, $lesson]))->assertOk()
            ->assertSee('<meta name="description" content="সীরাত কোর্সের ১ নম্বর ক্লাস: প্রথম পাঠ।', false);

        $course->description = str_repeat('নবীজির জীবনী ধারাবাহিকভাবে। ', 10);
        $this->assertStringStartsWith('নবীজির জীবনী', $course->seoDescription());
        $this->assertLessThanOrEqual(161, mb_strlen($course->seoDescription()));
    }

    public function test_the_about_page_exists_only_with_a_bio_and_identifies_the_ustaz(): void
    {
        $this->get(route('about'))->assertNotFound();
        $this->get(route('home'))->assertDontSee(route('about'), false);
        $this->assertStringNotContainsString(route('about'), $this->get(route('sitemap'))->getContent());

        app(SettingService::class)->set(['about_bio' => '<p>প্রথম অংশ</p><p>দ্বিতীয় অংশ</p>']);

        $this->get(route('about'))->assertOk()->assertSee('<p>প্রথম অংশ</p>', false)
            ->assertSee('<meta name="description" content="প্রথম অংশ দ্বিতীয় অংশ">', false);
        $person = collect(collect($this->jsonLd(route('about')))->firstWhere('@graph')['@graph'])->firstWhere('@type', 'Person');
        $this->assertSame(route('about'), $person['url']);
        $this->assertSame('প্রথম অংশ দ্বিতীয় অংশ', $person['description']);

        foreach (['home', 'sitemap', 'llms'] as $name) {
            $this->assertStringContainsString(route('about'), $this->get(route($name))->getContent(), $name);
        }
    }

    public function test_the_sitemap_and_llms_txt_list_courses_and_only_the_games_a_guest_can_play(): void
    {
        $course = $this->course();
        $xml = $this->get(route('sitemap'))->getContent();
        $this->assertStringContainsString('<loc>'.route('games.index').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.route('games.show', 'ayah').'</loc>', $xml);
        $this->assertStringNotContainsString(route('games.show', 'daily_five'), $xml);

        $this->get(route('llms'))->assertSee('## Courses')->assertSee(route('courses.show', $course))->assertSee(route('games.index'));
    }

    public function test_index_php_is_sent_to_the_one_real_address(): void
    {
        foreach (['/index.php' => '/', '/index.php/quran' => '/quran', '/index.php?page=2' => '/?page=2', '/index.php//evil.test/x' => '/evil.test/x'] as $from => $to) {
            $this->get($from)->assertStatus(301)->assertHeader('Location', url('/').'/'.ltrim($to, '/'));
        }
        $this->get('/index.phpx')->assertNotFound();
    }

    public function test_book_titles_stay_short_and_name_the_ustaz_once(): void
    {
        $title = fn (array $with) => (new Book($with))->seoTitle();
        $this->assertSame('ছোট বই — লেখক এক, মাসউদ আলিমী', $title(['title' => 'ছোট বই', 'author' => 'লেখক এক | মাসউদ আলিমী']));
        $this->assertSame('ছোট বই — মাসউদ আলিমী', $title(['title' => 'ছোট বই', 'author' => str_repeat('দীর্ঘ নাম ', 6).'| মাসউদ আলিমী']));
        $this->assertSame(str_repeat('ক', 60), $title(['title' => str_repeat('ক', 60), 'author' => 'লেখক এক']));

        $book = Book::factory()->create(['is_published' => true, 'title' => 'ছোট বই', 'author' => 'মাসউদ আলিমী', 'publisher' => 'সীরাত পাবলিকেশন', 'page_count' => 144, 'details' => null]);
        $this->get(route('books.show', $book))->assertSee('<title>ছোট বই — মাসউদ আলিমী</title>', false)
            ->assertSee('প্রকাশনী: সীরাত পাবলিকেশন। পৃষ্ঠা সংখ্যা: ১৪৪।">', false);
    }

    public function test_a_course_with_registration_gives_its_dates_and_fee(): void
    {
        $this->travelTo('2026-12-27 10:00');
        $course = $this->course(['registration' => Course::REGISTRATION_OPEN, 'fee' => 700, 'class_starts_on' => '2027-01-02', 'class_ends_on' => '2027-01-30',
            'class_schedule' => 'প্রতি শনিবার', 'attendance_choice' => true, 'registration_closes_at' => '2026-12-28 23:59']);
        foreach (['ক্লাস শুরু', 'প্রতি শনিবার।', 'ফি ৭০০ টাকা।'] as $fact) {
            $this->assertStringContainsString($fact, $course->seoDescription());
        }

        $data = $this->ofType($this->jsonLd(route('courses.show', $course)), 'Course');
        $this->assertSame(['2027-01-02', '2027-01-30', ['Onsite', 'Online']], [$data['hasCourseInstance']['startDate'], $data['hasCourseInstance']['endDate'], $data['hasCourseInstance']['courseMode']]);
        $this->assertSame('https://schema.org/InStock', $data['offers']['availability']);

        $this->travelTo('2026-12-29 10:00');
        $this->assertArrayNotHasKey('availability', $this->ofType($this->jsonLd(route('courses.show', $course)), 'Course')['offers']);
    }

    public function test_free_classes_the_zakat_calculator_the_about_page_and_the_faq_describe_themselves(): void
    {
        $course = $this->course();
        $lesson = Lesson::query()->create(['course_id' => $course->id, 'slug' => 'seo-lesson', 'title' => 'প্রথম পাঠ', 'sort_order' => 1, 'is_published' => true, 'duration_minutes' => 90, 'media_provider' => 'google_drive', 'media_file_id' => 'abc123']);
        $data = $this->ofType($this->jsonLd(route('courses.lesson', [$course, $lesson])), 'LearningResource');
        $this->assertSame(['PT90M', 'সীরাত'], [$data['timeRequired'], $data['isPartOf']['name']]);

        // Only a page with a Google Drive player connects to Google Drive.
        $this->get(route('courses.lesson', [$course, $lesson]))->assertSee('rel="preconnect" href="https://drive.google.com"', false);
        $this->get(route('home'))->assertDontSee('drive.google.com', false);

        $this->assertSame(0, $this->ofType($this->jsonLd(route('zakat.index')), 'WebApplication')['offers']['price']);

        app(SettingService::class)->set(['about_bio' => '<p>পরিচিতি</p>']);
        $this->assertStringEndsWith('#ustaz', $this->ofType($this->jsonLd(route('about')), 'ProfilePage')['mainEntity']['@id']);

        $this->assertNull(collect($this->jsonLd(route('home')))->firstWhere('@type', 'FAQPage'));
        \App\Models\Faq::query()->create(['question' => 'কোর্স কি ফ্রি?', 'answer' => 'কিছু কোর্স ফ্রি।', 'audience' => 'public', 'is_published' => true]);
        \App\Models\Faq::query()->create(['question' => 'খসড়া প্রশ্ন', 'answer' => 'গোপন', 'audience' => 'public', 'is_published' => false]);
        \App\Models\Faq::query()->create(['question' => 'শিক্ষার্থীর প্রশ্ন', 'answer' => 'ভেতরের', 'audience' => 'students', 'is_published' => true]);
        $faq = $this->ofType($this->jsonLd(route('home')), 'FAQPage')['mainEntity'];
        $this->assertSame(['কোর্স কি ফ্রি?'], array_column($faq, 'name'));
        $this->get(route('llms'))->assertSee('কোর্স কি ফ্রি? — কিছু কোর্স ফ্রি।')->assertDontSee('খসড়া প্রশ্ন')->assertDontSee('শিক্ষার্থীর প্রশ্ন');
    }

    public function test_robots_txt_lets_gemini_in_but_not_into_the_private_areas_and_names_no_other_training_bot(): void
    {
        $txt = $this->get('/robots.txt')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#User-agent: Google-Extended\nAllow: /\nDisallow: /admin\n#', $txt);
        foreach (['GPTBot', 'ClaudeBot', 'CCBot', 'Applebot-Extended'] as $bot) {
            $this->assertStringNotContainsString($bot, $txt);
        }
    }
}
