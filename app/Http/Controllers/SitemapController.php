<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Support\StructuredData;
use Illuminate\Http\Response;

/**
 * Dynamic sitemap of public pages + published posts, and a robots.txt that keeps the
 * authenticated areas (/admin, /dashboard, /exams, /results, /practice) out of search
 * indexes (brief §11). No external SEO service.
 */
class SitemapController extends Controller
{
    public function sitemap(): Response
    {
        // Index pages change when a post is published; the rest are evergreen, so no <lastmod> is claimed for them.
        $latestPost = Post::query()->public()->max('updated_at');
        $postsLastmod = $latestPost ? \Illuminate\Support\Carbon::parse($latestPost)->toAtomString() : null;

        $urls = [
            ['loc' => route('home'), 'lastmod' => $postsLastmod, 'priority' => '1.0'],
            ['loc' => route('blog.index'), 'lastmod' => $postsLastmod, 'priority' => '0.8'],
            ['loc' => route('zakat.index'), 'priority' => '0.7'],
            ['loc' => route('ask-ustaz.show'), 'priority' => '0.6'],
            ['loc' => route('contact.show'), 'priority' => '0.4'],
            ['loc' => route('privacy'), 'priority' => '0.3'],
            // Al-Quran: the surah list and all 114 surahs (owner 2026-12-08 — the reader is the site's biggest public section).
            ['loc' => route('quran.index'), 'priority' => '0.9'],
        ];
        if (filled(app(\App\Services\Settings\SettingService::class)->get('about_bio'))) {
            $urls[] = ['loc' => route('about'), 'priority' => '0.8'];
        }
        // খেলাঘর: the hub and the games a guest can play — not one that only shows a sign-in card.
        if (\App\Support\Features::on('games')) {
            $urls[] = ['loc' => route('games.index'), 'priority' => '0.5'];
            foreach ($this->guestGames() as $game) {
                $urls[] = ['loc' => route('games.show', $game), 'priority' => '0.4'];
            }
        }
        foreach (range(1, \App\Support\QuranMeta::SURAHS) as $n) {
            $urls[] = ['loc' => route('quran.show', $n), 'priority' => '0.7'];
        }
        // Hadith (owner 2026-12-08): the collections, each book and every chapter — only while the feature is on.
        if (\App\Support\Features::on('hadith')) {
            $urls[] = ['loc' => route('hadith.index'), 'priority' => '0.8'];
            foreach (\App\Support\HadithMeta::SECTIONS as $book => $chapters) {
                $urls[] = ['loc' => route('hadith.book', $book), 'priority' => '0.7'];
                foreach (array_keys($chapters) as $chapter) {
                    $urls[] = ['loc' => route('hadith.chapter', [$book, $chapter]), 'priority' => '0.5'];
                }
            }
        }
        // Public course pages and their free classes (owner 2026-12-19) — never a class that needs an account.
        foreach (\App\Models\Course::query()->where('is_published', true)->orderBy('sort_order')->get() as $course) {
            $urls[] = ['loc' => route('courses.show', $course), 'lastmod' => $course->updated_at?->toAtomString(), 'priority' => '0.7'];
            $free = $course->freeLessonIds();
            foreach ($course->publishedLessons()->whereIn('id', $free) as $lesson) {
                $urls[] = ['loc' => route('courses.lesson', [$course, $lesson]), 'lastmod' => $lesson->updated_at?->toAtomString(), 'priority' => '0.5'];
            }
        }
        foreach (\App\Models\Book::query()->published()->orderBy('sort_order')->get(['slug', 'updated_at']) as $book) {
            $urls[] = ['loc' => route('books.show', $book), 'lastmod' => $book->updated_at?->toAtomString(), 'priority' => '0.6'];
        }

        foreach (Post::query()->public()->latest('published_at')->get(['slug', 'updated_at']) as $post) {
            $urls[] = [
                'loc' => route('blog.show', $post),
                'lastmod' => $post->updated_at?->toAtomString(),
                'priority' => '0.6',
            ];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $url) {
            $xml .= '  <url><loc>'.e($url['loc']).'</loc>';
            if (! empty($url['lastmod'])) {
                $xml .= '<lastmod>'.e($url['lastmod']).'</lastmod>';
            }
            $xml .= '<priority>'.$url['priority'].'</priority></url>'."\n";
        }
        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    /** @return list<string> */
    private function guestGames(): array
    {
        $registry = app(\App\Services\Games\GameRegistry::class);

        return array_values(array_filter($registry->keys(), fn (string $key) => $registry->get($key)->guestsMayPlay()));
    }

    /**
     * llms.txt (llmstxt.org): a short plain guide for AI assistants (ChatGPT, Claude, Gemini, Perplexity) — what the
     * site is and where its public sections are, so they can describe and link it correctly.
     */
    public function llms(): Response
    {
        $books = \App\Models\Book::query()->published()->orderBy('sort_order')->get();
        $posts = Post::query()->public()->latest('published_at')->limit(50)->get();
        $faqs = \App\Models\Faq::query()->forPublic()->get();
        $courses = \App\Models\Course::query()->where('is_published', true)->orderBy('sort_order')->get();
        $about = \App\Support\RichText::toHtml(app(\App\Services\Settings\SettingService::class)->get('about_bio'));
        $lines = [
            '# মাসউদ আলিমী (Masud Alimi)',
            '',
            '> কুরআন, তাফসির ও সীরাত শিক্ষার একটি নির্ভরযোগ্য মাধ্যম — a Bengali Islamic learning site: courses and exams for enrolled students, an Al-Quran reader with Bengali translation and recitation, a Zakat calculator with daily gold/silver prices, and questions to the ustaz.',
            '',
            'Language: Bengali (bn), with an English interface option. All religious content is in Bengali.',
            '',
            '## Public sections',
            '- [Home]('.route('home').'): about the ustaz, notices, latest activity',
            ...($about !== '' ? ['- [About the ustaz]('.route('about').'): '.\App\Support\StructuredData::plain($about, 200)] : []),
            '- [Al-Quran]('.route('quran.index').'): all 114 surahs — Arabic (Uthmani, IndoPak, Tajweed colours), Bengali translations (Muhiuddin Khan, Zohurul Hoque), English (Sahih International), verse-by-verse audio. One page per surah: '.route('quran.show', 1).' … '.route('quran.show', 114),
            ...(\App\Support\Features::on('hadith') ? ['- [Hadith]('.route('hadith.index').'): eight collections (Sahih al-Bukhari, Sahih Muslim, Abu Dawud, Tirmidhi, Nasa\'i, Ibn Majah, Muwatta Malik, Forty Hadith of an-Nawawi) — Arabic text with Bengali translation and grades, chapter by chapter. Example: '.route('hadith.chapter', ['bukhari', 1])] : []),
            '- [Zakat calculator]('.route('zakat.index').'): Nisab by gold or silver using the day’s BAJUS (Bangladesh Jewellers Association) price; standard 2.5% rule',
            '- [Ask the ustaz]('.route('ask-ustaz.show').'): send a question by email (nothing is published or stored)',
            '- [Articles]('.route('blog.index').'): articles and fatwas',
            ...(\App\Support\Features::on('games') ? ['- [Games]('.route('games.index').'): small daily learning games, such as recognising a surah from its verse'] : []),
            '- [Verify a certificate]('.route('certificates.verify').'): check a course certificate by its code',
            '- [Contact]('.route('contact.show').')',
        ];
        if ($courses->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '## Courses';
            foreach ($courses as $course) {
                $lines[] = '- ['.$course->title.']('.route('courses.show', $course).'): '.$course->seoDescription();
            }
        }
        if ($books->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '## Books';
            foreach ($books as $b) {
                $lines[] = '- ['.$b->title.']('.route('books.show', $b).'): '.$b->seoDescription();
            }
        }
        if ($posts->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '## Articles and fatwas';
            foreach ($posts as $p) {
                $lines[] = '- ['.StructuredData::plain((string) $p->title, 200).']('.route('blog.show', $p).'): '.StructuredData::plain((string) $p->metaDescription(), 200);
            }
        }
        if ($faqs->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '## Common questions';
            foreach ($faqs as $f) {
                $lines[] = '- '.StructuredData::plain(e($f->question), 300).' — '.StructuredData::plain(e($f->answer), 600);
            }
        }
        $lines[] = '';
        $lines[] = '## Not public';
        $lines[] = '- Student and admin areas (dashboard, exams, results, messages) require a login and must not be indexed.';

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Disallow: /admin',
            'Disallow: /dashboard',
            'Disallow: /exams',
            'Disallow: /exam-attempts',
            'Disallow: /results',
            'Disallow: /practice',
            'Disallow: /practice-attempts',
            'Disallow: /leaderboards',
            'Disallow: /points',
            'Disallow: /profile',
            'Disallow: /certificates',
            'Disallow: /review',
            // Login, sign-up, search and feedback-form pages are NOT listed here on purpose: a robots.txt block
            // would stop crawlers from ever reading their <meta name="robots" content="noindex">.
            'Allow: /',
            '',
            // AI SEARCH assistants (they answer questions and link to the page) — explicitly welcome (owner 2026-12-08).
            // Training crawlers are a separate choice, made in Cloudflare (AI Crawl Control), not here.
            '# AI search / answer engines: allowed (they cite and link back)',
            'User-agent: OAI-SearchBot',
            'User-agent: ChatGPT-User',
            'User-agent: Claude-SearchBot',
            'User-agent: Claude-User',
            'User-agent: PerplexityBot',
            'User-agent: Perplexity-User',
            'Allow: /',
            // A named group replaces the `*` group for these bots, so the private areas are repeated here.
            'Disallow: /admin',
            'Disallow: /dashboard',
            'Disallow: /exams',
            'Disallow: /exam-attempts',
            'Disallow: /results',
            'Disallow: /practice',
            'Disallow: /practice-attempts',
            'Disallow: /leaderboards',
            'Disallow: /points',
            'Disallow: /profile',
            'Disallow: /certificates',
            'Disallow: /review',
            '',
            // Gemini answers may use the site (owner 2026-12-28). Cloudflare's managed part above still says "Disallow: /" for
            // this name and cannot be changed for one bot; a crawler joins both groups and, between equally long rules,
            // follows Allow. The other training crawlers stay refused by Cloudflare.
            'User-agent: Google-Extended',
            'Allow: /',
            'Disallow: /admin',
            'Disallow: /dashboard',
            'Disallow: /exams',
            'Disallow: /exam-attempts',
            'Disallow: /results',
            'Disallow: /practice',
            'Disallow: /practice-attempts',
            'Disallow: /leaderboards',
            'Disallow: /points',
            'Disallow: /profile',
            'Disallow: /certificates',
            'Disallow: /review',
            '',
            'Sitemap: '.route('sitemap'),
        ];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain']);
    }
}
