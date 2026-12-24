<?php

namespace App\Support;

use App\Models\Book;
use App\Models\Course;
use App\Services\Settings\SettingService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * schema.org JSON-LD for search engines and AI search.
 *
 * Always built here, never typed inside a Blade file: Blade has its own "@context" directive, so a literal
 * '@context' key in a template is compiled into PHP code and the whole block becomes meaningless to a crawler.
 */
final class StructuredData
{
    private const SITE = 'মাসউদ আলিমী';

    /** @param array<string, mixed> $data */
    public static function script(array $data): HtmlString
    {
        $json = json_encode(['@context' => 'https://schema.org'] + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_THROW_ON_ERROR);

        return new HtmlString('<script type="application/ld+json">'.$json.'</script>');
    }

    /** On every indexable page: the organisation, the website and the ustaz, tied together by @id. */
    public static function site(): HtmlString
    {
        $settings = app(SettingService::class);
        $social = array_values(array_filter(array_map(
            fn (string $key) => $settings->get($key),
            ['facebook_page_url', 'facebook_group_url', 'telegram_url'],
        ), 'filled'));

        return self::script(['@graph' => [
            array_filter(['@type' => 'Organization', '@id' => self::id('org'), 'name' => self::SITE, 'alternateName' => 'Masud Alimi', 'url' => url('/'),
                'logo' => logo_asset('icon-512.png'), 'description' => 'কুরআন, তাফসির ও সীরাত শিক্ষার একটি নির্ভরযোগ্য মাধ্যম', 'sameAs' => $social]),
            ['@type' => 'WebSite', '@id' => self::id('site'), 'name' => self::SITE, 'alternateName' => 'Masud Alimi', 'url' => url('/'), 'inLanguage' => 'bn',
                'publisher' => ['@id' => self::id('org')],
                'potentialAction' => ['@type' => 'SearchAction', 'target' => route('search.index').'?q={search_term_string}', 'query-input' => 'required name=search_term_string']],
            self::ustaz(),
        ]]);
    }

    /**
     * The ustaz, described only by what staff wrote in Settings → "About the Ustaz" (his full name is in that text).
     *
     * @return array<string, mixed>
     */
    public static function ustaz(): array
    {
        $about = app(SettingService::class)->group('about');
        $bio = self::plain(RichText::toHtml($about['about_bio'] ?? ''), 300);

        return array_filter([
            '@type' => 'Person',
            '@id' => self::id('ustaz'),
            'name' => self::SITE,
            'alternateName' => 'Masud Alimi',
            'url' => $bio !== '' ? route('about') : url('/'),
            'description' => $bio,
            'image' => filled($about['about_photo'] ?? '') ? self::absolute(Storage::disk(config('filesystems.uploads_disk'))->url($about['about_photo'])) : null,
            'affiliation' => ['@id' => self::id('org')],
        ]);
    }

    /** @param array<string, string> $trail name => url, from the homepage's child down to this page */
    public static function breadcrumbs(array $trail): HtmlString
    {
        $items = [];
        foreach ([self::SITE => route('home')] + $trail as $name => $url) {
            $items[] = ['@type' => 'ListItem', 'position' => count($items) + 1, 'name' => (string) $name, 'item' => $url];
        }

        return self::script(['@type' => 'BreadcrumbList', 'itemListElement' => $items]);
    }

    public static function book(Book $book): HtmlString
    {
        // "A | B" = the people on the cover. Which of them translated is not recorded, so all are simply listed.
        $people = array_values(array_filter(array_map('trim', explode('|', (string) $book->author))));

        return self::script(array_filter([
            '@type' => 'Book',
            '@id' => route('books.show', $book).'#book',
            'name' => $book->title,
            'url' => route('books.show', $book),
            'inLanguage' => 'bn',
            'author' => array_map(fn (string $name) => $name === self::SITE
                ? ['@type' => 'Person', '@id' => self::id('ustaz'), 'name' => $name]
                : ['@type' => 'Person', 'name' => $name], $people),
            'publisher' => filled($book->publisher) ? ['@type' => 'Organization', 'name' => $book->publisher] : null,
            'numberOfPages' => $book->page_count,
            'image' => $book->coverUrl() ? self::absolute($book->coverUrl()) : null,
            'description' => self::plain((string) $book->details, 300),
        ]));
    }

    public static function course(Course $course, string $description): HtmlString
    {
        return self::script(array_filter([
            '@type' => 'Course',
            '@id' => route('courses.show', $course).'#course',
            'name' => $course->title,
            'description' => $description,
            'url' => route('courses.show', $course),
            'inLanguage' => 'bn',
            'image' => $course->coverUrl() ? self::absolute($course->coverUrl()) : null,
            'provider' => ['@type' => 'Organization', '@id' => self::id('org'), 'name' => self::SITE, 'url' => url('/')],
            // Only a price staff actually set: a course with neither "free" nor a fee claims nothing.
            'offers' => match (true) {
                $course->is_free || $course->fee === 0 => ['@type' => 'Offer', 'category' => 'Free', 'price' => 0, 'priceCurrency' => 'BDT'],
                $course->hasFee() => ['@type' => 'Offer', 'category' => 'Paid', 'price' => (int) $course->fee, 'priceCurrency' => 'BDT'],
                default => null,
            },
        ]));
    }

    /** One line of plain text from HTML or text, cut at a word. */
    public static function plain(string $html, int $limit = 160): string
    {
        // A block's end becomes a space, so two paragraphs never run into one word.
        $text = html_entity_decode(strip_tags((string) preg_replace('/<(?:\/(?:p|h[1-6]|li|div)|br\s*\/?)>/i', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return Str::limit($text, $limit, '…', preserveWords: true);
    }

    private static function id(string $name): string
    {
        return url('/').'#'.$name;
    }

    private static function absolute(string $url): string
    {
        return Str::startsWith($url, ['http://', 'https://']) ? $url : url($url);
    }
}
