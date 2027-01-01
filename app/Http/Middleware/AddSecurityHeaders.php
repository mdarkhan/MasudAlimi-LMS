<?php

namespace App\Http\Middleware;

use App\Services\Settings\SettingService;
use App\Services\Tracking\Tracking;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every response (owner 2026-12-08: one copy of each header, plus a Content-Security-Policy).
 *
 * Basic headers — sent by the app ONLY when the web server does not already add them:
 * - X-Frame-Options, X-Content-Type-Options (nosniff), Referrer-Policy, Strict-Transport-Security (HTTPS only).
 *   The production container (serversideup nginx image on FlyNode) adds all four itself to every PHP response, so
 *   sending them again produced every header twice — and two DIFFERENT X-Frame-Options values (DENY + SAMEORIGIN).
 *   Detected by that image's config folder; override with SECURITY_HEADERS_BY_SERVER=true|false.
 *
 * Content-Security-Policy — always sent by the app (no server adds one):
 * - Scripts only from this site. 'unsafe-inline' + 'unsafe-eval' stay because Alpine evaluates its x-* expressions
 *   and the pages use small inline scripts and onchange="…" handlers; what the policy adds is that NO script, style,
 *   font, frame or connection from any other host loads unless it is listed below — an injected <script src=evil>
 *   is refused, the page cannot be framed (frame-ancestors 'none', which also overrides the server's SAMEORIGIN),
 *   <base> cannot be hijacked, forms can only post back to this site, and plugins (<object>) are off.
 * - Allowed outside hosts, each for a feature: Google Fonts (Quran pages), Al Quran Cloud + jsDelivr (Quran text),
 *   Cloudflare R2 (lesson audio upload), Google Drive + YouTube (lesson embeds). Images and audio may come from any
 *   https address (book covers, reciters' audio, lesson audio links).
 * - Tracking code pasted by the super admin adds its hosts only where it runs (Tracking::active / cspSources) — never in the
 *   admin panel, a running exam or any other private page.
 * - Skipped while the Vite dev server runs (local `npm run dev` only).
 */
class AddSecurityHeaders
{
    private static ?bool $serverAddsBasics = null;

    public function __construct(private readonly SettingService $settings, private readonly Tracking $tracking) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! self::serverAddsBasicHeaders()) {
            $response->headers->set('X-Frame-Options', 'DENY');
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
            if ($request->secure()) {
                $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
            }
        }

        // The microphone is for one page only: where the ustaz broadcasts a live audio class.
        $microphone = $request->routeIs('admin.live-classes.studio') ? '(self)' : '()';
        $response->headers->set('Permissions-Policy', 'camera=(), microphone='.$microphone.', geolocation=(), payment=(), usb=()');

        if (! Vite::isRunningHot()) {
            $response->headers->set('Content-Security-Policy', $this->policy($request));
        }

        return $response;
    }

    public static function serverAddsBasicHeaders(): bool
    {
        $configured = config('app.security_headers_by_server');
        if ($configured !== null && $configured !== '') {
            return filter_var($configured, FILTER_VALIDATE_BOOLEAN);
        }

        return self::$serverAddsBasics ??= is_dir('/etc/nginx/site-opts.d');
    }

    private function policy(Request $request): string
    {
        $r2 = ['https://*.r2.cloudflarestorage.com'];
        $public = parse_url((string) $this->settings->get('r2_public_url'), PHP_URL_HOST);
        if (is_string($public) && $public !== '') {
            $r2[] = 'https://'.$public;
        }

        $policy = [
            'default-src' => ["'self'"],
            // Cloudflare Web Analytics (owner 2026-12-11): Cloudflare injects its beacon into every page; it loads from
            // static.cloudflareinsights.com and reports to cloudflareinsights.com. The only outside script host, except
            // on pages where the super admin's tracking code runs (below).
            'script-src' => ["'self'", "'unsafe-inline'", "'unsafe-eval'", 'https://static.cloudflareinsights.com', 'https://www.youtube.com'],
            'style-src' => ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com'],
            'font-src' => ["'self'", 'data:', 'https://fonts.gstatic.com'],
            'img-src' => ["'self'", 'data:', 'blob:', 'https:'],
            'media-src' => ["'self'", 'data:', 'blob:', 'https:'],
            'connect-src' => ["'self'", 'https://api.alquran.cloud', 'https://api.quran.com', 'https://cdn.jsdelivr.net', 'https://raw.githubusercontent.com', 'https://cloudflareinsights.com', ...$r2],
            'frame-src' => ['https://drive.google.com', 'https://docs.google.com', 'https://www.youtube-nocookie.com', 'https://www.youtube.com'],
            'worker-src' => ["'self'", 'blob:'],
            'manifest-src' => ["'self'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'none'"],
        ];

        // Super admin → ডেভেলপার সেটিংস: hosts for GTM / GA4 / Meta …, only on the pages where that code is printed.
        if ($this->tracking->active($request)) {
            foreach ($this->tracking->cspSources() as $directive => $sources) {
                $policy[$directive] = array_merge($policy[$directive], $sources);
            }
        }

        $directives = array_map(fn (string $name, array $sources) => $name.' '.implode(' ', $sources), array_keys($policy), $policy);
        if ($request->secure()) {
            $directives[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $directives);
    }
}
