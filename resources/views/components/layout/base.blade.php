@props([
    'title' => null,
    'description' => null,   // meta description + OG description
    'canonical' => null,     // canonical + OG url
    'ogImage' => null,       // absolute image URL for OG
    'noindex' => false,      // protected areas set this true
    'ogType' => 'website',   // 'article' for posts
    'area' => 'public',      // colour palette area: 'app' (logged-in panels) or 'public' (see Appearance)
])

@php
    $fullTitle = $title ? $title.' — মাসউদ আলিমী' : 'মাসউদ আলিমী';
    // Super admin → Appearance. app.css keys the materials and brand colours off these two attributes.
    $look = app(\App\Services\Settings\Appearance::class);
    // Super admin → ডেভেলপার সেটিংস: pasted GTM / GA4 / Meta code. Never for staff or on private pages (Tracking::active).
    $tracking = app(\App\Services\Tracking\Tracking::class);
    $track = $tracking->active();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth" data-design="{{ $look->design() }}" data-palette="{{ $look->palette($area) }}" data-area="{{ $area }}" data-logo-icon="{{ logo_asset('icon-192.png') }}" data-logo-svg="{{ $look->logoIsSvg() ? 1 : 0 }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if ($track){!! $tracking->code('head') !!}@endif

    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $fullTitle }}</title>
    {{-- Browser-tab icon = the super admin's logo choice (Appearance::LOGOS). --}}
    @if ($look->logoIsSvg())
        <link rel="icon" href="{{ logo_asset('favicon.svg') }}" type="image/svg+xml">
    @endif
    <link rel="icon" href="{{ logo_asset('favicon-32.png') }}" type="image/png" sizes="32x32">
    <link rel="icon" href="{{ logo_asset('favicon-64.png') }}" type="image/png" sizes="64x64">
    @php $pwaOn = \App\Support\Features::on('pwa'); $pushOn = \App\Support\Features::on('push'); @endphp
    @if ($pwaOn)
        {{-- Installable as a phone app (owner 2026-12-08): the logo as the home-screen icon. --}}
        <link rel="manifest" href="{{ route('manifest') }}">
        <link rel="apple-touch-icon" href="{{ logo_asset('apple-touch-icon.png') }}">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="মাসউদ আলিমী">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
    @endif
    <meta name="theme-color" content="#0F6B4F">
    @if ($pwaOn || $pushOn)
        <meta name="pwa" content="{{ json_encode(['sw' => asset('sw.js'), 'pwa' => $pwaOn, 'push' => $pushOn && auth()->check(), 'subscribe' => $pushOn ? route('push.subscribe') : null, 'unsubscribe' => $pushOn ? route('push.unsubscribe') : null]) }}">
    @endif

    @if ($description)<meta name="description" content="{{ $description }}">@endif
    @if ($canonical)<link rel="canonical" href="{{ $canonical }}">@endif
    @if ($noindex)<meta name="robots" content="noindex, nofollow">@endif

    {{-- Open Graph — lets shared links render a title/description card. --}}
    <meta property="og:site_name" content="মাসউদ আলিমী">
    <meta property="og:type" content="{{ $ogType }}">
    <meta property="og:title" content="{{ $title ?: 'মাসউদ আলিমী' }}">
    @if ($description)<meta property="og:description" content="{{ $description }}">@endif
    @if ($canonical)<meta property="og:url" content="{{ $canonical }}">@endif
    @php $shareImage = $ogImage ?: logo_asset('og.jpg'); @endphp
    <meta property="og:image" content="{{ $shareImage }}">
    @unless ($ogImage)<meta property="og:image:width" content="1200"><meta property="og:image:height" content="630">@endunless
    <meta property="og:locale" content="{{ app()->getLocale() === 'en' ? 'en_US' : 'bn_BD' }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $title ?: 'মাসউদ আলিমী' }}">
    @if ($description)<meta name="twitter:description" content="{{ $description }}">@endif
    <meta name="twitter:image" content="{{ $shareImage }}">
    @php $seo = app(\App\Services\Settings\SettingService::class); @endphp
    @if (filled($seo->get('google_site_verification')))<meta name="google-site-verification" content="{{ $seo->get('google_site_verification') }}">@endif
    @if (filled($seo->get('bing_site_verification')))<meta name="msvalidate.01" content="{{ $seo->get('bing_site_verification') }}">@endif
    @unless ($noindex)
        {{-- Structured data for search engines and AI search: who this site is, and its site search. --}}
        <script type="application/ld+json">{!! json_encode([
            '@context' => 'https://schema.org',
            '@graph' => [
                ['@type' => 'Organization', '@id' => url('/').'#org', 'name' => 'মাসউদ আলিমী', 'alternateName' => 'Masud Alimi', 'url' => url('/'), 'logo' => logo_asset('icon-512.png'),
                 'description' => 'কুরআন, তাফসির ও সীরাত শিক্ষার একটি নির্ভরযোগ্য মাধ্যম', 'inLanguage' => 'bn'],
                ['@type' => 'WebSite', '@id' => url('/').'#site', 'name' => 'মাসউদ আলিমী', 'url' => url('/'), 'inLanguage' => 'bn', 'publisher' => ['@id' => url('/').'#org'],
                 'potentialAction' => ['@type' => 'SearchAction', 'target' => route('search.index').'?q={search_term_string}', 'query-input' => 'required name=search_term_string']],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endunless

    {{-- Warms up the connection to Google Drive ahead of a lesson's embedded audio
         player (resources/views/student/courses/show.blade.php) — the DNS lookup +
         TLS handshake is a meaningful chunk of that iframe's slow-feeling first load,
         and this is cheap even on pages with no Drive embed (the browser just closes
         an idle connection after a few seconds). --}}
    <link rel="preconnect" href="https://drive.google.com">
    <link rel="preconnect" href="https://docs.google.com">

    {{-- Pre-paint theme to avoid a flash of the wrong palette. --}}
    <script>
        (function () {
            var t = localStorage.getItem('theme')
                || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            if (t === 'dark') document.documentElement.classList.add('dark');
            // Collapsed desktop sidebar (icon rail), applied before first paint so pages never jump.
            try { if (localStorage.getItem('sidebar') === 'collapsed') document.documentElement.classList.add('sidebar-collapsed'); } catch (e) {}

            // Welcome entrance: right after signing in (or finishing sign-up) the first panel page lets its
            // content rise into place ONCE. app.js leaves the flag on submit; any other page just clears it, so
            // ordinary navigation never replays an entrance (see the note above <main> in layout/app).
            try {
                if (sessionStorage.getItem('mal-enter')) {
                    sessionStorage.removeItem('mal-enter');
                    if (document.documentElement.dataset.area === 'app') document.documentElement.classList.add('enter-anim');
                }
            } catch (e) {}

            // Scroll-reveal sections ([data-reveal]) are only hidden while this class is on. If app.js never
            // marks itself ready (failed/blocked/very slow), the class is dropped and everything shows — a
            // decorative effect must never be able to leave real content invisible.
            var root = document.documentElement;
            root.classList.add('js-reveal');
            window.addEventListener('load', function () {
                setTimeout(function () { if (! root.classList.contains('reveal-ready')) root.classList.remove('js-reveal'); }, 1500);
            });
        })();
    </script>

    {{-- Kalpurush is base64-inlined into app.css itself (see vite.config.js), not a
         self-hosted font emitted via laravel-vite-plugin's fonts feature, so there is
         no separate Vite::fonts() call needed here — plain @vite() is enough. --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- The browser decodes the inlined font only when text first needs it, so the first paint was laid out with another
         font and then jumped. Asking for it here, before the body is read, has it ready in time. --}}
    <script>try { document.fonts.load('1em kalpurush', 'ক'); } catch (e) {}</script>
    @stack('head')

    {{-- The [data-reveal] scroll-reveal (app.css/app.js) starts sections hidden and
         waits for JS to reveal them — with JS entirely off, nothing would ever run the
         IntersectionObserver fallback either, so force them visible here instead. --}}
    <noscript><style>[data-reveal] { opacity: 1 !important; transform: none !important; }</style></noscript>
</head>
<body class="min-h-screen antialiased">
    @if ($track){!! $tracking->code('body') !!}@endif

    {{-- Keyboard users can jump past the header and sidebar straight to the page (first Tab stop). --}}
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:start-3 focus:z-[200] focus:rounded-xl focus:bg-brand focus:px-4 focus:py-2.5 focus:text-sm focus:font-semibold focus:text-brand-ink focus:shadow-lg">{{ __('ui.skip_to_content') }}</a>
    {{ $slot }}
    @if ($track)
        {!! $tracking->code('footer') !!}
        {{-- Which tools are on, and this page's events: sent by resources/js/track.js. --}}
        <script type="application/json" id="tracking-data">{!! json_encode($tracking->payload(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @endif
</body>
</html>
