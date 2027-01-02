<?php

namespace App\Services\Tracking;

use App\Models\Book;
use App\Models\Course;
use App\Services\Settings\SettingService;
use Illuminate\Http\Request;

/**
 * Analytics and marketing tags (owner 2026-12-24): super admin → ডেভেলপার সেটিংস holds the code pasted into every page's
 * <head>, right after <body> and before </body> (GTM, GA4, Meta Pixel or anything else), and this class decides WHERE it
 * may run and collects the site's own events for it.
 *
 * Pasted code is someone else's script running with the visitor's session, so it is never printed for staff (an admin
 * session must not be reachable from it, and staff visits would spoil the figures) nor on PRIVATE_ROUTES.
 *
 * Events use GA4's recommended names; resources/js/track.js sends them to GTM's dataLayer, gtag or the Meta Pixel.
 * Never put a name, roll, email, phone, transaction id, score, answer, message or Zakat amount in an event.
 */
class Tracking
{
    /** Pages where outside scripts never run: secrets in the address or on screen, a running exam, private worship and letters. */
    public const PRIVATE_ROUTES = [
        'admin.*', 'password.*', 'two-factor.*', 'register.verify', 'cron.run',
        'student.attempts.show', 'student.practice.show',
        'student.messages.*', 'student.profile.*', 'student.email.*', 'student.amol.*', 'student.presence.*',
        'student.certificates.show', 'certificates.*',
        'feedback.*', 'student.feedback.show',
    ];

    private const SESSION = 'tracking.events';

    private const MAX_QUEUED = 10;

    /** Hosts each known tool needs, per CSP directive. Images may already come from any https address. */
    private const HOSTS = [
        'google' => [
            'script-src' => ['https://*.googletagmanager.com', 'https://*.google-analytics.com', 'https://www.googleadservices.com', 'https://googleads.g.doubleclick.net', 'https://www.google.com', 'https://pagead2.googlesyndication.com'],
            'connect-src' => ['https://*.googletagmanager.com', 'https://*.google-analytics.com', 'https://*.analytics.google.com', 'https://*.g.doubleclick.net', 'https://www.google.com', 'https://www.google.com.bd', 'https://google.com', 'https://pagead2.googlesyndication.com', 'https://www.googleadservices.com'],
            'frame-src' => ['https://www.googletagmanager.com', 'https://td.doubleclick.net', 'https://bid.g.doubleclick.net'],
            // Tag Manager's preview mode draws its own badge.
            'style-src' => ['https://www.googletagmanager.com'],
        ],
        'meta' => [
            'script-src' => ['https://connect.facebook.net'],
            'connect-src' => ['https://*.facebook.com', 'https://*.facebook.net'],
            'frame-src' => ['https://www.facebook.com'],
            'form-action' => ['https://www.facebook.com'],   // the Pixel posts long events through a hidden form
        ],
        'clarity' => [
            'script-src' => ['https://*.clarity.ms'],
            'connect-src' => ['https://*.clarity.ms', 'https://c.bing.com'],
        ],
        'tiktok' => [
            'script-src' => ['https://analytics.tiktok.com'],
            'connect-src' => ['https://analytics.tiktok.com'],
        ],
    ];

    /** @var list<array{name: string, params: array<string, mixed>, id: string}> events of the page being built */
    private array $page = [];

    public function __construct(private readonly SettingService $settings) {}

    /** Switched on, with some code to run. Copies of the live database on a laptop must not send visits to the real accounts. */
    public function configured(): bool
    {
        return (bool) $this->settings->get('tracking_enabled') && ! $this->disabledHere() && trim($this->allCode()) !== '';
    }

    public function disabledHere(): bool
    {
        return app()->environment('local') && ! config('services.tracking.local');
    }

    /** May the pasted code run on this page, for this visitor? Without a session we cannot tell who is looking: no. */
    public function active(?Request $request = null): bool
    {
        $request ??= request();
        try {
            return $this->configured()
                && $request->hasSession()
                && ! $request->routeIs(...self::PRIVATE_ROUTES)
                && ! $this->isStaff($request);
        } catch (\Throwable) {
            return false;   // never let analytics break a page (error pages, database down)
        }
    }

    public function code(string $place): string
    {
        return (string) $this->settings->get('tracking_code_'.$place, '');
    }

    /** @return array{gtm: bool, ga4: bool, meta: bool} which known tools the pasted code loads itself */
    public function detected(?string $code = null): array
    {
        $code ??= $this->allCode();

        return [
            'gtm' => (bool) preg_match('/\bGTM-[A-Z0-9]{4,}\b/', $code),
            'ga4' => str_contains($code, 'googletagmanager.com/gtag/js'),
            'meta' => str_contains($code, 'connect.facebook.net') || (bool) preg_match('/\bfbq\s*\(/', $code),
        ];
    }

    /** An event of the page being shown now (looking at a course, a search). */
    public function now(string $name, array $params = []): void
    {
        if ($this->active()) {
            $this->page[] = $this->event($name, $params);
        }
    }

    /** A search on the site. A term that looks like an email address or a phone number is a person, not a search. */
    public function search(string $term): void
    {
        if (! str_contains($term, '@') && ! preg_match('/(?:[0-9০-৯][\s-]?){6,}/u', $term)) {
            $this->now('search', ['search_term' => $term]);
        }
    }

    /** Something that just happened in a request that ends in a redirect: sent by the next page that may be measured. */
    public function later(string $name, array $params = []): void
    {
        $request = request();
        if (! $this->configured() || ! $request->hasSession() || $this->isStaff($request)) {
            return;
        }
        $queue = (array) $request->session()->get(self::SESSION, []);
        $queue[] = $this->event($name, $params);
        $request->session()->put(self::SESSION, array_slice($queue, -self::MAX_QUEUED));
    }

    /** What track.js needs: which tools to call and the events to send. Empties the queue. Call only when active(). */
    public function payload(): array
    {
        $queued = (array) request()->session()->pull(self::SESSION, []);

        return [
            'to' => $this->detected(),
            'user_type' => request()->user() ? 'student' : 'guest',
            'events' => array_values([...$queued, ...array_splice($this->page, 0)]),
        ];
    }

    /**
     * Extra Content-Security-Policy sources for a page the code runs on. Tag Manager may load any tool, so with it
     * every known one is allowed; anything else = the hosts named in the code itself + the "extra domains" setting.
     *
     * @return array<string, list<string>> directive => sources
     */
    public function cspSources(): array
    {
        $code = $this->allCode();
        $found = $this->detected($code);
        $sources = [];
        foreach (self::HOSTS as $tool => $directives) {
            $used = $found['gtm'] || match ($tool) {
                'google' => $found['ga4'] || (bool) preg_match('/google(tagmanager|adservices|syndication|-analytics)\.com/', $code),
                'meta' => $found['meta'],
                'clarity' => str_contains($code, 'clarity.ms'),
                'tiktok' => str_contains($code, 'analytics.tiktok.com'),
            };
            if ($used) {
                $sources = array_merge_recursive($sources, $directives);
            }
        }

        preg_match_all('#(?:https?:)?//((?:[a-z0-9-]+\.)+[a-z]{2,})(?=[/"\'?:\s]|$)#i', $code, $m);
        $own = array_merge(
            array_map(fn (string $host) => 'https://'.strtolower($host), $m[1]),
            self::parseDomains((string) $this->settings->get('tracking_domains', '')),
        );
        foreach (['script-src', 'connect-src', 'frame-src', 'style-src'] as $directive) {
            $sources[$directive] = array_merge($sources[$directive] ?? [], $own);
        }

        return array_map(fn (array $list) => array_values(array_unique($list)), $sources);
    }

    /** "example.com, https://*.tool.io" → CSP sources. Anything that is not a plain host is dropped (validated on save). */
    public static function parseDomains(string $text): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if (preg_match('#^(?:https://)?((?:\*\.)?(?:[a-z0-9-]+\.)+[a-z]{2,})/?$#i', $part, $m)) {
                $out[] = 'https://'.strtolower($m[1]);
            }
        }

        return array_values(array_unique($out));
    }

    /** A course as GA4's ecommerce parameters. */
    public static function course(Course $course, ?int $value = null): array
    {
        $price = $course->hasFee() ? (int) $course->fee : 0;

        return [
            'currency' => 'BDT',
            'value' => $value ?? $price,
            'items' => [['item_id' => $course->slug, 'item_name' => $course->title, 'item_category' => 'course', 'price' => $value ?? $price, 'quantity' => 1]],
        ];
    }

    public static function book(Book $book): array
    {
        return ['items' => [['item_id' => $book->slug, 'item_name' => $book->title, 'item_category' => 'book', 'quantity' => 1]]];
    }

    private function allCode(): string
    {
        return $this->code('head')."\n".$this->code('body')."\n".$this->code('footer');
    }

    private function isStaff(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && (! $user->isStudent() || $user->isAdmin() || \App\Services\Students\StudentActing::active());
    }

    private function event(string $name, array $params): array
    {
        // GA4 cuts parameter values at 100 characters.
        array_walk_recursive($params, function (&$v) {
            $v = is_string($v) ? mb_substr($v, 0, 100) : $v;
        });

        // The id lets the browser send an event once, even if the page is shown again from its cache.
        return ['name' => $name, 'params' => $params, 'id' => bin2hex(random_bytes(8))];
    }
}
