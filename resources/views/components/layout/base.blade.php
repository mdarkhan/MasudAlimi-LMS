@props([
    'title' => null,
    'description' => null,   // meta description + OG description
    'canonical' => null,     // canonical + OG url
    'ogImage' => null,       // absolute image URL for OG
    'noindex' => false,      // protected areas set this true
    'area' => 'public',      // colour palette area: 'app' (logged-in panels) or 'public' (see Appearance)
])

@php
    $fullTitle = $title ? $title.' — মাসউদ আলিমী' : 'মাসউদ আলিমী';
    // Super admin → Appearance. app.css keys the materials and brand colours off these two attributes.
    $look = app(\App\Services\Settings\Appearance::class);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth" data-design="{{ $look->design() }}" data-palette="{{ $look->palette($area) }}" data-area="{{ $area }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $fullTitle }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

    @if ($description)<meta name="description" content="{{ $description }}">@endif
    @if ($canonical)<link rel="canonical" href="{{ $canonical }}">@endif
    @if ($noindex)<meta name="robots" content="noindex, nofollow">@endif

    {{-- Open Graph — lets shared links render a title/description card. --}}
    <meta property="og:site_name" content="মাসউদ আলিমী">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $title ?: 'মাসউদ আলিমী' }}">
    @if ($description)<meta property="og:description" content="{{ $description }}">@endif
    @if ($canonical)<meta property="og:url" content="{{ $canonical }}">@endif
    @if ($ogImage)<meta property="og:image" content="{{ $ogImage }}">@endif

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
    @stack('head')

    {{-- The [data-reveal] scroll-reveal (app.css/app.js) starts sections hidden and
         waits for JS to reveal them — with JS entirely off, nothing would ever run the
         IntersectionObserver fallback either, so force them visible here instead. --}}
    <noscript><style>[data-reveal] { opacity: 1 !important; transform: none !important; }</style></noscript>
</head>
<body class="min-h-screen antialiased">
    {{-- Keyboard users can jump past the header and sidebar straight to the page (first Tab stop). --}}
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:start-3 focus:z-[200] focus:rounded-xl focus:bg-brand focus:px-4 focus:py-2.5 focus:text-sm focus:font-semibold focus:text-brand-ink focus:shadow-lg">{{ __('ui.skip_to_content') }}</a>
    {{ $slot }}
</body>
</html>
