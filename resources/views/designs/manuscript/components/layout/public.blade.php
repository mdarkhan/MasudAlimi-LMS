@props([
    'title' => null,
    'description' => null,
    'canonical' => null,
    'ogImage' => null,
    'noindex' => false,
    'ogType' => 'website',
])

@php
    $nav = [
        ['label' => __('nav.home'), 'href' => route('home')],
        ['label' => __('nav.courses'), 'href' => route('home').'#courses'],
        ['label' => __('nav.books'), 'href' => route('home').'#books'],
        ['label' => __('nav.quran'), 'href' => route('quran.index'), 'active' => request()->routeIs('quran.*')],
        ...(\App\Support\Features::on('hadith') ? [['label' => __('nav.hadith'), 'href' => route('hadith.index'), 'active' => request()->routeIs('hadith.*')]] : []),
        ['label' => __('nav.fatwa'), 'href' => route('blog.index'), 'active' => request()->routeIs('blog.*')],
        ['label' => __('nav.zakat'), 'href' => route('zakat.index'), 'active' => request()->routeIs('zakat.*')],
        ['label' => __('nav.ask_ustaz'), 'href' => route('ask-ustaz.show'), 'active' => request()->routeIs('ask-ustaz.*')],
        ['label' => __('nav.contact'), 'href' => route('contact.show'), 'active' => request()->routeIs('contact.*')],
    ];

    // Footer social links — only channels the admin has configured are shown
    // (Admin → Settings → General → সোসাল মিডিয়া লিংক).
    $socialSettings = app(\App\Services\Settings\SettingService::class)->group('general');
    $socialLinks = collect([
        ['icon' => 'whatsapp', 'label' => __('public.social_whatsapp'), 'url' => $socialSettings['whatsapp_url'] ?? null],
        ['icon' => 'facebook', 'label' => __('public.social_facebook_page'), 'url' => $socialSettings['facebook_page_url'] ?? null],
        ['icon' => 'facebook', 'label' => __('public.social_facebook_group'), 'url' => $socialSettings['facebook_group_url'] ?? null],
        ['icon' => 'telegram', 'label' => __('public.social_telegram_group'), 'url' => $socialSettings['telegram_url'] ?? null],
    ])->filter(fn ($link) => filled($link['url']));
@endphp

<x-layout.base :title="$title" :description="$description" :canonical="$canonical" :og-image="$ogImage" :noindex="$noindex" :og-type="$ogType">
    <div x-data="{ open: false }" @keydown.escape.window="open = false" class="min-h-screen flex flex-col">
        <header class="sticky top-0 z-30 bg-surface/85 backdrop-blur border-b border-line">
            <div class="max-w-6xl 2xl:max-w-[88rem] mx-auto px-3 sm:px-6 h-16 flex items-center justify-between gap-2 sm:gap-4">
                <x-ui.brand class="min-w-0 2xl:shrink-0" />

                {{-- Seven items don't fit beside the brand + action icons until quite
                     wide (measured overflow up to ~1100px), so the full horizontal nav
                     only appears at 2xl (eight items since the Quran link, 2026-12-07); the hamburger menu covers everything below
                     that instead of letting it wrap or overflow. --}}
                <nav class="hidden 2xl:flex items-center gap-1" aria-label="{{ __('nav.home') }}">
                    @foreach ($nav as $item)
                        <a href="{{ $item['href'] }}"
                           @class([
                               'px-3 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-colors',
                               'text-brand-strong bg-brand-tint' => $item['active'] ?? false,
                               'text-muted hover:text-brand-ink hover:bg-brand' => ! ($item['active'] ?? false),
                           ])>{{ $item['label'] }}</a>
                    @endforeach
                </nav>

                <div class="flex items-center shrink-0 gap-0.5 sm:gap-2">
                    <a href="{{ route('search.index') }}" class="p-1.5 sm:p-2 rounded-lg text-muted hover:text-brand-strong hover:bg-brand-tint" aria-label="{{ __('public.search_heading') }}">
                        <x-ui.icon name="search" class="w-5 h-5" />
                    </a>
                    <x-ui.locale-toggle />
                    <x-ui.theme-toggle />
                    @auth
                        <span class="hidden min-[420px]:inline-flex"><x-ui.button :href="auth()->user()->isAdmin() ? route('admin.dashboard') : route('student.dashboard')" size="sm">{{ __('nav.dashboard') }}</x-ui.button></span>
                    @else
                        {{-- Wrapper does the hiding: x-ui.button forces inline-flex, so `hidden` on the button itself never wins. --}}
                        <span class="hidden sm:inline-flex"><x-ui.button :href="route('login')" size="sm">{{ __('nav.login') }}</x-ui.button></span>
                    @endauth
                    <button x-ref="menuButton" @click="open = !open" :aria-expanded="open.toString()" aria-haspopup="true" class="2xl:hidden p-1.5 sm:p-2 rounded-lg text-muted hover:text-brand-strong hover:bg-brand-tint" aria-label="{{ __('nav.open_menu') }}">
                        <x-ui.icon name="menu" x-show="! open" />
                        <x-ui.icon name="close" x-show="open" x-cloak />
                    </button>
                </div>
            </div>

            {{-- Mobile/tablet menu (below xl). It DROPS OVER the page (absolute, under the header) instead of
                 sitting in the header's flow: in flow it made the sticky header taller and shoved the page the
                 reader was on downward. Tapping outside, a link, the ✕ or Escape closes it; the page never moves. --}}
            <div x-show="open" x-cloak @click="open = false"
                 x-transition:enter="transition-opacity duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                 x-transition:leave="transition-opacity duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                 class="2xl:hidden absolute inset-x-0 top-full h-dvh bg-black/40" style="display:none" aria-hidden="true"></div>
            <div x-show="open" x-cloak @click.outside="if (! $refs.menuButton.contains($event.target)) open = false"
                 x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="opacity-0 -translate-y-2" x-transition:enter-end="opacity-100 translate-y-0"
                 x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="opacity-100 translate-y-0" x-transition:leave-end="opacity-0 -translate-y-2"
                 class="2xl:hidden absolute inset-x-0 top-full border-y border-line bg-surface shadow-xl max-h-[calc(100dvh-4rem)] overflow-y-auto overscroll-contain" style="display:none">
                <nav class="max-w-6xl mx-auto px-4 py-2 space-y-1">
                    @foreach ($nav as $item)
                        <a href="{{ $item['href'] }}" @click="open = false" class="block px-3 py-2.5 rounded-lg text-sm font-medium text-ink hover:bg-ink/5">{{ $item['label'] }}</a>
                    @endforeach
                    @guest
                        <a href="{{ route('login') }}" @click="open = false" class="block px-3 py-2.5 rounded-lg text-sm font-semibold text-brand-strong bg-brand-tint">{{ __('nav.login') }}</a>
                    @endguest
                    @auth
                        {{-- The header's dashboard button is hidden on very narrow phones, so it lives here too. --}}
                        <a href="{{ auth()->user()->isAdmin() ? route('admin.dashboard') : route('student.dashboard') }}" class="block px-3 py-2.5 rounded-lg text-sm font-semibold text-brand-strong bg-brand-tint">{{ __('nav.dashboard') }}</a>
                    @endauth
                </nav>
            </div>
        </header>
        <x-ui.notice-ticker />

        <main id="main" tabindex="-1" class="flex-1">
            {{ $slot }}
        </main>

        <footer class="border-t border-line bg-surface-raised">
            <div class="max-w-6xl mx-auto px-4 sm:px-6 py-10 sm:py-12">
                {{-- Three columns on a laptop (brand · quick links in two columns · contact), two below that with the
                     brand across the top, one on a phone. Every column heading sits on the same line, with the same
                     small brand bar, so the footer reads as one tidy row instead of three ragged stacks. --}}
                <div class="grid gap-x-10 gap-y-9 sm:grid-cols-2 lg:grid-cols-[1.15fr_1.5fr_1fr]">
                    <div class="sm:col-span-2 lg:col-span-1">
                        <x-ui.brand />
                        <p class="text-sm text-muted mt-4 max-w-sm leading-relaxed">{{ __('public.hero_subtitle') }}</p>
                    </div>

                    <div>
                        <p class="footer-heading">{{ __('public.quick_links_heading') }}</p>
                        {{-- Two columns so nine links take five rows, not nine; py-1.5 keeps a finger-sized tap area. --}}
                        <nav class="grid grid-cols-2 gap-x-6 text-sm text-muted -my-1.5">
                            @foreach ($nav as $item)
                                <a href="{{ $item['href'] }}" class="group flex items-center gap-2 py-1.5 hover:text-brand-strong transition-colors w-fit">
                                    <span class="size-1 rounded-full bg-line group-hover:bg-brand transition-colors shrink-0" aria-hidden="true"></span>
                                    <span>{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        </nav>
                    </div>

                    @if ($socialLinks->isNotEmpty())
                        @php($socialTint = ['whatsapp' => '#25D366', 'facebook' => '#1877F2', 'telegram' => '#26A5E4'])
                        <div>
                            <p class="footer-heading">{{ __('public.social_heading') }}</p>
                            {{-- Equal rows: icon on a tile in its own brand colour, the label centred on the same line,
                                 and a chevron at the far end. --}}
                            <div class="flex flex-col gap-2.5 max-w-72">
                                @foreach ($socialLinks as $link)
                                    <a href="{{ $link['url'] }}" target="_blank" rel="noopener"
                                       class="press group flex items-center gap-3 h-12 rounded-(--radius-card) border border-line bg-card ps-2 pe-3.5 text-sm font-semibold text-ink hover:border-brand/40 hover:-translate-y-px hover:shadow-(--shadow-soft) transition">
                                        <span class="grid place-items-center size-8 shrink-0 rounded-lg"
                                              style="background-color: color-mix(in srgb, {{ $socialTint[$link['icon']] ?? '#1877F2' }} 14%, transparent)">
                                            <x-ui.social-icon :name="$link['icon']" class="w-[18px] h-[18px]" />
                                        </span>
                                        <span class="flex-1 min-w-0 truncate leading-none">{{ $link['label'] }}</span>
                                        <x-ui.icon name="chevron" class="w-4 h-4 text-muted group-hover:text-brand group-hover:translate-x-0.5 rtl:rotate-180 transition" />
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                <div class="mt-10 pt-6 border-t border-line text-center text-sm text-muted">
                    {{ __('ui.copyright', ['year' => date('Y')]) }} · মাসউদ আলিমী
                    · <a href="{{ route('privacy') }}" class="hover:text-brand">{{ __('privacy.footer_link') }}</a>
                    <x-layout.dev-credit class="mt-2" />
                </div>
            </div>
        </footer>
    </div>
</x-layout.base>
