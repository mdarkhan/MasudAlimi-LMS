@props([
    'title' => null,
    'heading' => null,
    'nav' => [],
    'context' => null,   // small label under the brand, e.g. "শিক্ষার্থী" / "অ্যাডমিন"
    'crumbs' => [],      // extra steps between the menu item and this page: [label => href|null]
    'searchRoute' => null,   // optional header search icon (admin-wide search)
    'bottomNav' => [],       // phones only: up to 5 top-level destinations in a bottom tab bar
])

@php
    $user = auth()->user();

    // "Where am I": the page title lives at the top of the CONTENT (full width, wraps, never truncated —
    // the header bar was too narrow on phones), with a trail above it: area › section › parent page.
    // Pass heading=false when the page renders its own big title (e.g. a lesson).
    $pageHeading = $heading === false ? null : ($heading ?? $title);
    $activeItem = collect($nav)->first(fn ($item) => $item['active'] ?? false);
    $trail = [];
    if ($context) {
        $trail[] = ['label' => $context, 'href' => null];
    }
    if ($activeItem && ! in_array($activeItem['group'] ?? 'main', ['main', null], true)) {
        $trail[] = ['label' => __('nav.group_'.$activeItem['group']), 'href' => null];
    }
    // A crumb that would only link back to this very page (e.g. "ড্যাশবোর্ড" on the dashboard) is noise.
    if ($activeItem && ($crumbs !== [] || $activeItem['label'] !== ($heading ?: $title))
        && rtrim((string) $activeItem['href'], '/') !== rtrim(url()->current(), '/')) {
        $trail[] = ['label' => $activeItem['label'], 'href' => $activeItem['href']];
    }
    foreach ($crumbs as $label => $href) {
        $trail[] = ['label' => $label, 'href' => $href];
    }
@endphp

<x-layout.base :title="$title" :noindex="true" area="app">
    <div x-data="{ mobileNav: false }" class="min-h-screen lg:flex">

        {{-- Sidebar (desktop) --}}
        {{-- sticky + full viewport height: the menu stays put while the page scrolls (its own list scrolls if long).
             It can collapse to an icon-only rail (html.sidebar-collapsed, remembered per browser; set before first
             paint in base.blade.php so there is no jump on page loads). --}}
        <aside class="app-sidebar hidden lg:flex lg:flex-col w-64 shrink-0 lg:sticky lg:top-0 lg:h-dvh border-r border-line/70 glass [--glass-tint:var(--surface-raised)] print:hidden transition-[width] duration-200">
            <div class="h-16 flex items-center px-5">
                <x-ui.brand :sub="false" class="nav-full" />
                <x-ui.brand :compact="true" class="nav-rail-only mx-auto" />
            </div>
            <nav data-sidebar-scroll class="flex-1 p-3 overflow-y-auto overflow-x-hidden hide-scrollbar" aria-label="{{ __('nav.main_menu') }}">
                <x-layout.sidebar-nav :nav="$nav" :context="$context" />
            </nav>
            {{-- Keep the menu where it was: every click is a full page load, so restore its scroll before paint (owner 2026-12-07). --}}
            <script>(function (n) { try { n.scrollTop = +sessionStorage.getItem('sidebar-scroll') || 0; var a = n.querySelector('[aria-current=page]'); if (a) { var r = a.getBoundingClientRect(), b = n.getBoundingClientRect(); if (r.top < b.top || r.bottom > b.bottom) a.scrollIntoView({ block: 'nearest' }); } } catch (e) {} })(document.currentScript.previousElementSibling);</script>
            <div class="p-3">
                <button type="button" onclick="window.toggleSidebar()"
                        class="sidebar-toggle w-full flex items-center gap-3 px-3.5 py-2 rounded-xl text-sm text-muted hover:text-ink hover:bg-ink/5 transition-colors"
                        aria-controls="main" aria-label="{{ __('nav.collapse_menu') }}" title="{{ __('nav.collapse_menu') }}">
                    <svg class="sidebar-toggle-icon w-5 h-5 shrink-0 transition-transform duration-200" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="16" rx="3"/><path d="M9 4v16"/><path d="m15.5 10-2 2 2 2"/>
                    </svg>
                    <span class="nav-label">{{ __('nav.collapse_menu') }}</span>
                </button>
            </div>
        </aside>

        {{-- Mobile drawer --}}
        <div x-show="mobileNav" x-cloak class="lg:hidden fixed inset-0 z-50" style="display:none">
            <div x-show="mobileNav" x-transition.opacity class="absolute inset-0 bg-black/35 backdrop-blur-[2px]" @click="mobileNav = false"></div>
            <aside x-show="mobileNav" x-transition:enter="transition ease-[cubic-bezier(.32,.72,0,1)] duration-300"
                   x-transition:enter-start="-translate-x-full" x-transition:enter-end="translate-x-0"
                   x-transition:leave="transition ease-in duration-200"
                   x-transition:leave-start="translate-x-0" x-transition:leave-end="-translate-x-full"
                   class="absolute inset-y-2 left-2 w-72 rounded-[1.75rem] glass-panel [--card:var(--surface-raised)] flex flex-col overflow-hidden">
                <div class="h-16 flex items-center justify-between px-5">
                    <x-ui.brand :sub="false" />
                    <button @click="mobileNav = false" class="press size-11 -mr-2.5 grid place-items-center" aria-label="{{ __('nav.close_menu') }}"><span class="grid place-items-center size-8 rounded-full bg-ink/[0.07] text-muted"><x-ui.icon name="close" class="w-4 h-4" stroke-width="2.2" /></span></button>
                </div>
                <nav class="flex-1 p-3 overflow-y-auto pb-10 [mask-image:linear-gradient(to_bottom,black_calc(100%-2.5rem),transparent)]" aria-label="{{ __('nav.main_menu') }}">
                    <x-layout.sidebar-nav :nav="$nav" prefix="drawer" />
                </nav>
                {{-- Language + theme live here on phones (the header hides them below sm). --}}
                <div class="sm:hidden border-t border-line/70 px-4 py-3 flex items-center justify-between gap-3">
                    <span class="text-sm font-semibold text-muted">{{ __('ui.display_settings') }}</span>
                    <div class="flex items-center gap-1">
                        <x-ui.locale-toggle />
                        <x-ui.theme-toggle class="size-11 grid place-items-center" />
                    </div>
                </div>
                <x-layout.drawer-logout />
            </aside>
        </div>

        {{-- Main column --}}
        <div class="flex-1 min-w-0 flex flex-col">
            <header class="[view-transition-name:app-header] h-16 shrink-0 sticky top-0 z-30 glass [--glass-tint:var(--surface)] border-b border-line/60 flex items-center justify-between px-4 sm:px-6 print:hidden">
                <div class="flex flex-1 items-center gap-2 min-w-0">
                    <button @click="mobileNav = true" class="press lg:hidden size-11 -ml-2.5 grid place-items-center rounded-full text-muted hover:text-ink" aria-label="{{ __('nav.open_menu') }}"><x-ui.icon name="menu" /></button>
                    {{-- phones: just the logo mark here; the page title sits in the content below --}}
                    <x-ui.brand :compact="true" class="lg:hidden" />
                    {{-- desktop: the trail to this page --}}
                    <nav class="hidden lg:flex items-center gap-1.5 min-w-0 text-sm text-muted" aria-label="{{ __('nav.you_are_here') }}">
                        @foreach ($trail as $crumb)
                            {{-- A long trail on a small laptop leaves out its area / group names (not links) and shortens the rest. --}}
                            @php $minor = ! $crumb['href'] && count($trail) > ($loop->first ? 1 : 2) ? ' max-xl:hidden' : ''; @endphp
                            @if ($crumb['href'])
                                <a href="{{ $crumb['href'] }}" title="{{ $crumb['label'] }}" @class(['max-w-56 shrink-[4] truncate px-0.5 hover:text-ink hover:underline underline-offset-4', '!shrink-0' => mb_strlen($crumb['label']) <= 16])>{{ $crumb['label'] }}</a>
                            @else
                                <span class="shrink-[4] truncate px-0.5{{ $minor }}">{{ $crumb['label'] }}</span>
                            @endif
                            <x-ui.icon name="chevron" :class="'w-3.5 h-3.5 shrink-0 opacity-60'.$minor" />
                        @endforeach
                        <span class="min-w-0 px-0.5 font-semibold text-ink truncate" aria-current="page">{{ $heading ?: $title }}</span>
                    </nav>
                </div>
                <div class="flex shrink-0 items-center gap-1 sm:gap-2">
                    @if ($searchRoute)
                        <a href="{{ $searchRoute }}" class="press size-11 grid place-items-center rounded-full text-muted hover:text-ink hover:bg-ink/5" aria-label="{{ __('ui.search') }}">
                            <x-ui.icon name="search" class="w-5 h-5" />
                        </a>
                    @endif
                    {{-- On narrow phones the header keeps only what is used every visit (menu, search, bell);
                         language, theme and logout move into the menu drawer, where they get a labelled row. --}}
                    <span class="hidden sm:flex items-center gap-1 sm:gap-2">
                        <x-ui.locale-toggle />
                        <x-ui.theme-toggle class="size-11 grid place-items-center" />
                    </span>
                    @auth
                        <x-layout.notification-bell />
                    @endauth
                    {{-- The account menu holds logout, so one stray tap cannot sign anyone out (owner 2026-12-23). --}}
                    <x-layout.account-menu :context="$context" />
                </div>
            </header>

            {{-- No `animate-rise` here (unlike guest.blade.php's one-off login card): this
                 shell re-renders fresh on EVERY sidebar click (no client-side routing), so a
                 0.4s opacity/translate entrance would replay on every navigation — reads as a
                 momentary "wrong, then corrected" flash rather than a nice touch. --}}
            <main id="main" tabindex="-1" @class(['flex-1 p-4 sm:p-6 max-w-6xl w-full mx-auto', 'pb-[calc(7rem+env(safe-area-inset-bottom))] sm:pb-[calc(7rem+env(safe-area-inset-bottom))] lg:pb-6' => ! empty($bottomNav)])>
                <x-flash />
                {{-- A page with its own big title (heading=false) still gets the trail on phones, where the header has no room for it. --}}
                @if ($pageHeading || ! empty($trail))
                    <div @class(['mb-5' => $pageHeading, 'mb-3 lg:hidden' => ! $pageHeading])>
                        @if (! empty($trail))
                            <p class="lg:hidden mb-1 flex flex-wrap items-center gap-x-1 gap-y-0.5 text-xs text-muted">
                                @foreach ($trail as $crumb)
                                    @if ($crumb['href'])
                                        <a href="{{ $crumb['href'] }}" class="tap hover:text-ink underline underline-offset-2 decoration-line">{{ $crumb['label'] }}</a>
                                    @else
                                        <span>{{ $crumb['label'] }}</span>
                                    @endif
                                    @unless ($loop->last)<x-ui.icon name="chevron" class="w-3 h-3 opacity-60" />@endunless
                                @endforeach
                            </p>
                        @endif
                        @if ($pageHeading)
                            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                                <h1 class="text-xl sm:text-2xl font-bold text-ink leading-snug text-balance">{{ $pageHeading }}</h1>
                                {{ $actions ?? '' }}
                            </div>
                        @endif
                    </div>
                @endif
                {{ $slot }}
            </main>

            {{-- Phones: the few destinations a student uses every day, one tap away in a floating dock
                 (the full list stays in the menu). Hidden on large screens, where the sidebar shows.
                 A highlight + underline marks the current tab; tapping another slides it there at once,
                 so the tap is acknowledged while the next page loads (every page is a full load). --}}
            @if (! empty($bottomNav))
                @php
                    $tabCount = count($bottomNav);
                    $activeTab = collect($bottomNav)->search(fn ($t) => $t['active'] ?? false);
                @endphp
                <nav class="lg:hidden fixed inset-x-0 bottom-0 z-40 px-3 pt-2 pb-[max(0.75rem,env(safe-area-inset-bottom))] bg-surface print:hidden"
                     aria-label="{{ __('nav.bottom_nav') }}"
                     x-data="{
                         at: {{ $activeTab === false ? -1 : $activeTab }},
                         anim: -1,
                         // Each icon plays its animation once when tapped, then rests. A tap also starts a page
                         // load, so the tapped tab is remembered and plays once more on arrival.
                         init() {
                             let pending = null;
                             try { pending = sessionStorage.getItem('dock-anim'); sessionStorage.removeItem('dock-anim'); } catch (e) {}
                             if (pending !== null && Number(pending) === this.at) this.play(this.at);
                         },
                         play(i) { this.anim = -1; requestAnimationFrame(() => { this.anim = i; }); },
                         tap(i) {
                             this.at = i;
                             this.play(i);
                             try { sessionStorage.setItem('dock-anim', i); } catch (e) {}
                         },
                     }">
                    {{-- The current tab is rendered on the server (data-on, the highlight's offset) so the first paint is
                         already final — Alpine only takes over on a tap. Nothing moves when a page arrives. --}}
                    <div class="pointer-events-auto relative mx-auto max-w-md rounded-[1.9rem] glass dock-glass text-dock-muted shadow-[inset_0_1px_0_rgb(255_255_255/0.5),0_14px_36px_-10px_rgb(0_0_0/0.3)] dark:shadow-[inset_0_1px_0_rgb(255_255_255/0.06),0_14px_36px_-10px_rgb(0_0_0/0.7)] ring-1 ring-dock-ring p-1.5 [view-transition-name:dock]">
                        {{-- the sliding highlight --}}
                        <span class="absolute top-1.5 bottom-1.5 left-1.5 rounded-[1.5rem] bg-dock-active transition-transform duration-300 ease-out [view-transition-name:dock-pill]"
                              style="width: calc((100% - 0.75rem) / {{ $tabCount }}); transform: translateX({{ max((int) $activeTab, 0) * 100 }}%)"
                              :style="{ transform: `translateX(${Math.max(at, 0) * 100}%)` }"
                              @if ($activeTab === false) hidden @endif x-bind:hidden="at < 0" aria-hidden="true">
                        </span>
                        <ul class="relative grid" style="grid-template-columns: repeat({{ $tabCount }}, minmax(0, 1fr))">
                            @foreach ($bottomNav as $i => $tab)
                                <li>
                                    <a href="{{ $tab['href'] }}" @if ($tab['active'] ?? false) aria-current="page" data-on @endif
                                       @click="tap({{ $i }})" :data-on="at === {{ $i }} ? '' : null"
                                       class="group flex flex-col items-center justify-center gap-1 min-h-15 px-1 max-[380px]:px-0 rounded-[1.5rem] text-xs font-semibold transition-colors duration-200 hover:text-dock-ink data-on:text-dock-ink [-webkit-tap-highlight-color:transparent] focus-visible:outline-2 focus-visible:outline-offset-0 focus-visible:outline-dock-glow">
                                        <span class="relative transition-transform duration-300 ease-out group-data-on:scale-105 group-data-on:[&_.ic-body]:fill-current group-data-on:[&_.ic-body]:[fill-opacity:0.2]">
                                            <span class="block" :class="anim === {{ $i }} ? 'dock-anim-{{ $tab['anim'] ?? 'pop' }}' : ''" @animationend="anim = -1">
                                                <x-ui.icon :name="$tab['icon']" class="w-[1.45rem] h-[1.45rem]" />
                                            </span>
                                            @if (! empty($tab['badge']))
                                                <span class="absolute -top-1.5 -right-2.5 min-w-5 h-5 px-1 rounded-full bg-rose-600 text-white text-xs font-bold grid place-items-center leading-none tabular-nums ring-2 ring-dock">{{ $tab['badge'] > 9 ? bn(9).'+' : bn($tab['badge']) }}</span>
                                            @endif
                                        </span>
                                        <span class="truncate max-w-full max-[380px]:tracking-tight">{{ $tab['label'] }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </nav>
            @endif
        </div>
    </div>

    {{-- Custom confirm dialog. The desktop app blocks native window.confirm() (it returns
         false without a prompt), so any form carrying a data-confirm attribute is routed
         through this modal instead of a native dialog. --}}
    <div x-data="{ open: false, message: '', form: null, action: null }"
         @app-confirm.window="message = $event.detail.message; form = $event.detail.form ?? null; action = $event.detail.action ?? null; open = true"
         x-show="open" x-cloak
         x-transition.opacity
         class="fixed inset-0 z-[70] grid place-items-center bg-black/35 backdrop-blur-[2px] p-4"
         @keydown.escape.window="open = false">
        {{-- iOS alert: a centred glass card, the message, then two equal buttons separated by hairlines. --}}
        <div class="glass-panel w-full max-w-[19rem] rounded-[1.75rem] overflow-hidden text-center" @click.outside="open = false"
             x-show="open" x-transition:enter="menu-enter" x-transition:enter-start="menu-from" x-transition:enter-end="menu-to" style="--menu-origin:center">
            <p class="px-5 pt-5 pb-4 text-ink leading-relaxed" x-text="message"></p>
            <div class="grid grid-cols-2 border-t border-line/80">
                <button type="button" class="press py-3 text-sm font-semibold text-muted hover:bg-ink/5" @click="open = false">{{ __('ui.cancel') }}</button>
                <button type="button" class="press py-3 text-sm font-bold text-brand border-s border-line/80 hover:bg-brand/10" @click="open = false; action ? action() : (form && form.submit())">{{ __('ui.confirm') }}</button>
            </div>
        </div>
    </div>

    <script>
        // Collapse / expand the desktop sidebar to an icon rail; remembered per browser.
        (function () {
            const sync = function () {
                const collapsed = document.documentElement.classList.contains('sidebar-collapsed');
                const label = collapsed ? @js(__('nav.expand_menu')) : @js(__('nav.collapse_menu'));
                document.querySelectorAll('.sidebar-toggle').forEach(b => {
                    b.title = label; b.setAttribute('aria-label', label); b.setAttribute('aria-expanded', String(! collapsed));
                    b.querySelector('.nav-label').textContent = label;
                });
            };
            window.toggleSidebar = function () {
                const collapsed = document.documentElement.classList.toggle('sidebar-collapsed');
                try { localStorage.setItem('sidebar', collapsed ? 'collapsed' : 'open'); } catch (e) {}
                sync();
            };
            sync();
        })();
        // Keyboard: "[" toggles the sidebar (ignored while typing).
        document.addEventListener('keydown', function (e) {
            if (e.key !== '[' || e.ctrlKey || e.metaKey || e.altKey) return;
            const t = e.target;
            if (t && (t.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName))) return;
            window.toggleSidebar();
        });

        // Send any form with a data-confirm attribute through the custom modal. form.submit()
        // in the modal bypasses this listener (it doesn't fire the submit event), so there's
        // no loop.
        document.addEventListener('submit', function (event) {
            const form = event.target;
            if (form instanceof HTMLFormElement && form.dataset.confirm) {
                event.preventDefault();
                window.dispatchEvent(new CustomEvent('app-confirm', { detail: { message: form.dataset.confirm, form } }));
            }
        }, true);
    </script>
</x-layout.base>
