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
}
