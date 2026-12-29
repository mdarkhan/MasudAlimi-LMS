@php
    $bnName = $names[$surah];
    $en = app()->getLocale() === 'en';
    $meta = \App\Support\QuranMeta::surahs()[$surah - 1];
    $cfg = [
        'surah' => $surah,
        'names' => $names,
        'meanings' => $meanings,
        'url' => route('quran.show', '__N__'),
        'startAyah' => $startAyah ?? null,
        't' => trans('quran'),
        'mark' => $mark,
        'usageUrl' => route('quran.usage'),
        // Signed-in readers: their bookmarks in this surah and how many verses they have memorised.
        'me' => auth()->check() && \App\Support\Features::on('quran_bookmarks') ? [
            'bookmarks' => app(\App\Services\Quran\QuranPersonalService::class)->bookmarkedAyahs(auth()->user(), $surah),
            'memorized' => app(\App\Services\Quran\QuranPersonalService::class)->memorizedAyahs(auth()->user(), $surah),
            'total' => \App\Support\QuranMeta::AYAHS[$surah],
            'bookmarkUrl' => route('quran.bookmark'),
            'hifzUrl' => route('quran.hifz'),
            'hifzSurahUrl' => route('quran.hifz.surah'),
            'mineUrl' => route('quran.mine'),
        ] : null,
        // Word by word (owner 2026-12-25): our server's route only while the Quran Foundation keys are set; otherwise the
        // browser asks the old api.quran.com itself.
        'words' => \App\Support\Features::on('quran_words') ? [
            'url' => app(\App\Services\Quran\QuranWordsService::class)->configured() ? route('quran.words', '__N__') : null,
        ] : null,
    ];
    $playSvg = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5.14v13.72a1 1 0 0 0 1.5.86l11-6.86a1 1 0 0 0 0-1.72l-11-6.86A1 1 0 0 0 8 5.14Z"/></svg>';
    $pauseSvg = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="6" y="4.5" width="4.2" height="15" rx="1.3"/><rect x="13.8" y="4.5" width="4.2" height="15" rx="1.3"/></svg>';
@endphp
@include('quran._font', ['preload' => array_merge(['amiri-quran-v19-arabic', 'amiri-quran-v19-latin', 'quran-digits-v1'], in_array($surah, [1, 9], true) ? [] : ['quran-bismillah-v1'])])

@php
    $seoDescription = __('quran.seo_description', ['name' => $bnName, 'meaning' => $meanings[$surah] ?? '', 'n' => bn(\App\Support\QuranMeta::AYAHS[$surah]), 'no' => bn($surah)]);
@endphp
@push('head')
    {!! \App\Support\StructuredData::breadcrumbs(['আল-কুরআন' => route('quran.index'), 'সূরা '.$bnName => route('quran.show', $surah)]) !!}
    {{-- The verses are the page's main content but come from Al Quran Cloud: ask for them (this reader's own editions,
         same URL as load() in quran.js) while the page is still being read, not after the script has started. --}}
    <script>
        (function () {
            try {
                var p = JSON.parse(localStorage.getItem('quran:prefs') || '{}');
                var l = document.createElement('link');
                l.rel = 'preload'; l.as = 'fetch'; l.crossOrigin = 'anonymous';
                l.href = 'https://api.alquran.cloud/v1/surah/{{ $surah }}/editions/' + ['quran-tajweed'].concat(p.translations || ['bn.bengali'], p.reciter || 'ar.alafasy').join(',');
                document.head.appendChild(l);
            } catch (e) {}
        })();
    </script>
@endpush
<x-layout.public :title="__('quran.seo_title', ['name' => $bnName])" :description="$seoDescription" :canonical="route('quran.show', $surah)" :wide="true">
<div x-data="quranReader(@js($cfg))" class="quran-reader quran-accent-{{ $accent }}" :class="playerShown && 'has-player'"
     @keydown.escape.window="listOpen = false; settingsOpen = false; legendOpen = false">
    @include('quran._symbols')
    @include('quran._marks')

    {{-- ── Toolbar: surah, juz/page, view, tajweed legend, settings ─────────────────────────────── --}}
    <div class="sticky top-16 z-20 glass [--glass-tint:var(--surface)] border-b border-line/60">
        <div class="max-w-7xl mx-auto h-14 px-3 sm:px-6 flex items-center gap-2">
            <button type="button" @click="listOpen = true" class="press lg:hidden grid place-items-center size-9 rounded-full hover:bg-ink/5 text-ink" aria-label="{{ __('quran.surah_list') }}">
                <x-ui.icon name="menu" class="w-5 h-5" />
            </button>
            <div class="min-w-0">
                <p class="font-bold text-ink leading-tight truncate"><span x-text="bnNum(n)">{{ bn($surah) }}</span>. {{ app()->getLocale() === 'en' ? '' : $bnName }}<span x-show="@js(app()->getLocale() === 'en')" x-text="surah?.en"></span></p>
                <p class="text-xs text-muted tabular-nums" x-show="visible.juz" x-cloak
                   x-text="@js(__('quran.juz')).replace(':n', bnNum(visible.juz)) + ' · ' + @js(__('quran.page')).replace(':n', bnNum(visible.page))"></p>
            </div>
            <span class="flex-1"></span>

            <div class="hidden sm:block">@include('quran._mode_toggle')</div>

            {{-- Word by word on/off (owner 2026-12-25) --}}
            <button type="button" x-show="wordsOn" x-cloak @click="setWbw(!prefs.wbw)" :aria-pressed="prefs.wbw"
                    class="press inline-flex items-center gap-1.5 rounded-full border px-3 h-9 text-sm font-semibold transition"
                    :class="prefs.wbw ? 'border-brand bg-brand-tint text-brand' : 'border-line bg-card text-ink hover:border-brand/40'"
                    title="{{ __('quran.wbw') }}">
                <span class="quran-ar text-base leading-none" lang="ar" aria-hidden="true">كَلِمَة</span>
                <span class="hidden md:inline">{{ __('quran.wbw_short') }}</span><span class="sr-only md:hidden">{{ __('quran.wbw') }}</span>
            </button>

            {{-- Tajweed colour legend --}}
            <div class="relative" @click.outside="legendOpen = false">
                <button type="button" @click="legendOpen = !legendOpen" :aria-expanded="legendOpen" aria-label="{{ __('quran.tajweed_rules') }}"
                        class="press inline-flex items-center gap-1.5 rounded-full border border-line bg-card px-3 h-9 text-sm font-semibold text-ink hover:border-brand/40">
                    <span class="flex -space-x-1" aria-hidden="true"><span class="size-2.5 rounded-full tj-dot-g"></span><span class="size-2.5 rounded-full tj-dot-q"></span><span class="size-2.5 rounded-full tj-dot-n"></span></span>
                    <span class="hidden md:inline">{{ __('quran.tajweed_rules') }}</span>
                    <x-ui.icon name="chevron-down" class="w-3.5 h-3.5 text-muted transition" ::class="legendOpen && 'rotate-180'" />
                </button>
                <div x-show="legendOpen" x-cloak x-transition:enter="menu-enter" x-transition:enter-start="menu-from" x-transition:enter-end="menu-to"
                     x-transition:leave="menu-leave" x-transition:leave-start="menu-to" x-transition:leave-end="menu-from"
                     class="menu-panel glass-panel absolute end-0 mt-2 w-[19rem] max-w-[calc(100vw-1.5rem)] p-3! z-30">
                    <p class="text-sm font-bold text-ink px-1">{{ __('quran.tajweed_rules') }}</p>
                    <p class="text-xs text-muted px-1 mb-2">{{ __('quran.tajweed_hint') }}</p>
                    <ul class="grid gap-0.5">
                        @foreach (['n', 'p', 'o', 'm', 'q', 'g', 'f', 'c', 'i', 'a', 'u', 'w', 'd', 'h'] as $code)
                            <li class="flex items-center gap-2.5 rounded-lg px-1.5 py-1 text-[13px] text-ink"><span class="size-3 rounded-full shrink-0 tj-dot-{{ $code }}"></span>{{ __('quran.tj_'.$code) }}</li>
                        @endforeach
                    </ul>
                    <label class="mt-2 flex items-center justify-between gap-2 rounded-lg bg-surface-raised px-2.5 py-2 text-[13px] font-semibold text-ink cursor-pointer">
                        {{ __('quran.show_tajweed') }}
                        <input type="checkbox" x-model="tajweedOn" class="size-4 accent-[var(--brand)]">
                    </label>
                </div>
            </div>

            <button type="button" @click="settingsOpen = true" class="press grid place-items-center size-9 rounded-full hover:bg-ink/5 text-ink" aria-label="{{ __('quran.settings') }}">
                <x-ui.icon name="settings" class="w-5 h-5" />
            </button>
        </div>
    </div>

    <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:grid lg:grid-cols-[17rem_1fr] lg:gap-8">

        {{-- ── Surah list (desktop sidebar; a drawer on phones) ────────────────────────────────────── --}}
        <div x-show="listOpen" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-black/40 lg:hidden" @click="listOpen = false"></div>
        <aside class="quran-list" :class="listOpen && 'is-open'" aria-label="{{ __('quran.surah_list') }}">
            <div class="flex items-center gap-2 p-3 pb-2">
                <div class="segmented flex-1" role="tablist" aria-label="{{ __('quran.surah_list') }}">
                    <button type="button" role="tab" class="segmented-item flex-1" :aria-current="listTab === 'surah'" :aria-selected="listTab === 'surah'" @click="listTab = 'surah'">{{ __('quran.tab_surah') }}</button>
                    <button type="button" role="tab" class="segmented-item flex-1" :aria-current="listTab === 'verse'" :aria-selected="listTab === 'verse'" @click="listTab = 'verse'; pickSurah = n; $nextTick(() => scrollListToCurrent())">{{ __('quran.tab_verse') }}</button>
                    <button type="button" role="tab" class="segmented-item flex-1" :aria-current="listTab === 'juz'" :aria-selected="listTab === 'juz'" @click="listTab = 'juz'; $nextTick(() => scrollListToCurrent())">{{ __('quran.tab_juz') }}</button>
                    <button type="button" role="tab" class="segmented-item flex-1" :aria-current="listTab === 'page'" :aria-selected="listTab === 'page'" @click="listTab = 'page'; $nextTick(() => scrollListToCurrent())">{{ __('quran.tab_page') }}</button>
                </div>
                <button type="button" @click="listOpen = false" class="lg:hidden press grid place-items-center size-9 rounded-full hover:bg-ink/5" aria-label="{{ __('quran.close') }}"><x-ui.icon name="close" class="w-5 h-5" /></button>
            </div>
            <div class="px-3 pb-2" x-show="listTab === 'page'" x-cloak>
                <input x-model="pageQ" type="search" inputmode="numeric" placeholder="{{ __('quran.page_search') }}" aria-label="{{ __('quran.page_search') }}"
                       class="w-full rounded-xl bg-surface-raised border border-line px-3 py-2 text-base sm:text-sm outline-none focus:border-brand">
            </div>
            <div class="flex gap-2 px-3 pb-2" x-show="listTab === 'surah' || listTab === 'verse'">
                <div class="relative flex-1 min-w-0">
                    <x-ui.icon name="search" class="w-4 h-4 absolute start-3 top-1/2 -translate-y-1/2 text-muted" />
                    <input x-model="q" type="search" placeholder="{{ __('quran.search') }}" aria-label="{{ __('quran.search') }}"
                           class="w-full rounded-xl bg-surface-raised border border-line ps-9 pe-3 py-2 text-base sm:text-sm outline-none focus:border-brand">
                </div>
                <input x-show="listTab === 'verse'" x-model="verseQ" type="search" inputmode="numeric" placeholder="{{ __('quran.verse_search') }}" aria-label="{{ __('quran.verse_search') }}"
                       class="w-24 shrink-0 rounded-xl bg-surface-raised border border-line px-3 py-2 text-base sm:text-sm outline-none focus:border-brand">
            </div>

            {{-- Surahs --}}
            <nav x-show="listTab === 'surah'" class="flex-1 overflow-y-auto px-2 pb-3 overscroll-contain">
                <template x-for="s in (listDrawn ? filteredSurahs() : [])" :key="s.n">
                    <a :href="url(s.n)" :data-current-surah="s.n === n ? '' : null"
                       class="flex items-center gap-3 rounded-xl px-2.5 py-2 text-sm transition"
                       :class="s.n === n ? 'bg-brand-tint text-brand font-bold' : 'text-ink hover:bg-ink/5'">
                        <span class="w-7 text-center text-xs tabular-nums" :class="s.n === n ? '' : 'text-muted'" x-text="bnNum(s.n)"></span>
                        <span class="flex-1 min-w-0 truncate" x-text="surahName(s)"></span>
                        <span class="quran-ar text-base leading-none" lang="ar" dir="rtl" x-text="s.ar.replace('سُورَةُ ', '')"></span>
                    </a>
                </template>
                <template x-if="surahs.length === 0">
                    <div class="space-y-2 p-1">@for ($i = 0; $i < 12; $i++)<div class="h-8 rounded-lg bg-line/40 animate-pulse"></div>@endfor</div>
                </template>
            </nav>

            {{-- Verse: pick a surah on the left, a verse on the right --}}
            <div x-show="listTab === 'verse'" x-cloak class="flex-1 min-h-0 grid grid-cols-[1fr_4.5rem] gap-1 px-2 pb-3">
                <nav class="overflow-y-auto overscroll-contain pe-1">
                    <template x-for="s in (listTab === 'verse' ? filteredSurahs() : [])" :key="s.n">
                        <button type="button" @click="pickSurah = s.n; verseQ = ''" :data-current-surah="listTab === 'verse' && s.n === pickSurah ? '' : null"
                                class="w-full flex items-center gap-2 rounded-xl px-2 py-2 text-sm text-start transition"
                                :class="s.n === pickSurah ? 'bg-brand-tint text-brand font-bold' : 'text-ink hover:bg-ink/5'">
                            <span class="w-6 text-center text-xs tabular-nums" :class="s.n === pickSurah ? '' : 'text-muted'" x-text="bnNum(s.n)"></span>
                            <span class="flex-1 min-w-0 truncate" x-text="surahName(s)"></span>
                        </button>
                    </template>
                </nav>
                <nav class="overflow-y-auto overscroll-contain border-s border-line ps-1" aria-label="{{ __('quran.tab_verse') }}">
                    <template x-for="v in (listTab === 'verse' ? verseList() : [])" :key="pickSurah + ':' + v">
                        <button type="button" @click="goTo(pickSurah, v)"
                                class="w-full rounded-xl py-2 text-sm text-center tabular-nums text-ink hover:bg-ink/5 transition" x-text="bnNum(v)"></button>
                    </template>
                </nav>
            </div>

            {{-- Mushaf pages (604): where each one starts; the page being read is highlighted --}}
            <nav x-show="listTab === 'page'" x-cloak class="flex-1 overflow-y-auto px-2 pb-3 overscroll-contain" aria-label="{{ __('quran.tab_page') }}">
                <template x-for="p in (listTab === 'page' ? pageList() : [])" :key="p.n">
                    <button type="button" @click="goTo(p.surah, p.ayah)" :data-current-surah="listTab === 'page' && visible.page === p.n ? '' : null"
                            class="w-full flex items-center gap-3 rounded-xl px-2.5 py-2 text-sm text-start transition"
                            :class="visible.page === p.n ? 'bg-brand-tint text-brand font-bold' : 'text-ink hover:bg-ink/5'">
                        <span class="w-9 text-center text-xs tabular-nums" :class="visible.page === p.n ? '' : 'text-muted'" x-text="bnNum(p.n)"></span>
                        <span class="flex-1 min-w-0 truncate" x-text="@js(__('quran.page')).replace(':n', bnNum(p.n))"></span>
                        <span class="text-xs text-muted truncate max-w-[8.5rem]" x-text="surahs[p.surah - 1] ? surahName(surahs[p.surah - 1]) + ' ' + bnNum(p.surah) + ':' + bnNum(p.ayah) : ''"></span>
                    </button>
                </template>
            </nav>

            {{-- Juz --}}
            <nav x-show="listTab === 'juz'" x-cloak class="flex-1 overflow-y-auto px-2 pb-3 overscroll-contain">
                <template x-for="(j, i) in (listTab === 'juz' ? juzs : [])" :key="i">
                    <button type="button" @click="goTo(j.surah, j.ayah)" :data-current-surah="listTab === 'juz' && visible.juz === i + 1 ? '' : null"
                            class="w-full flex items-center gap-3 rounded-xl px-2.5 py-2 text-sm text-start transition"
                            :class="visible.juz === i + 1 ? 'bg-brand-tint text-brand font-bold' : 'text-ink hover:bg-ink/5'">
                        <span class="w-7 text-center text-xs tabular-nums" :class="visible.juz === i + 1 ? '' : 'text-muted'" x-text="bnNum(i + 1)"></span>
                        <span class="flex-1 min-w-0 truncate" x-text="@js(__('quran.juz')).replace(':n', bnNum(i + 1))"></span>
                        <span class="text-xs text-muted truncate max-w-[8rem]" x-text="surahs[j.surah - 1] ? surahName(surahs[j.surah - 1]) + ' ' + bnNum(j.ayah) : ''"></span>
                    </button>
                </template>
            </nav>
        </aside>

        {{-- ── The surah ────────────────────────────────────────────────────────────────────────────── --}}
        <div class="min-w-0 py-6">
            {{-- phone: view switch --}}
            <div class="sm:hidden mb-4">@include('quran._mode_toggle', ['wide' => true])</div>

            {{-- Header --}}
            <header class="quran-head">
                <div class="quran-hero-pattern absolute inset-0 opacity-50" aria-hidden="true"></div>
                <div class="relative">
                    <p class="quran-ar quran-gold text-4xl sm:text-5xl text-brand leading-[1.9] pb-3" lang="ar" dir="rtl" x-text="surah.ar">{{ $meta['ar'] }}</p>
                    <h1 class="text-xl sm:text-2xl font-black text-ink">
                        {{ __('quran.surah_n', ['n' => $en ? $meta['en'] : $bnName]) }}
                    </h1>
                    <p class="mt-1 text-sm text-muted flex flex-wrap items-center justify-center gap-x-1.5 min-h-5">
                        <span>{{ $en ? $meta['meaning'] : $meanings[$surah] }}</span>·
                        <svg class="size-4" aria-hidden="true"><use href="{{ $meta['type'] === 'Meccan' ? '#ic-kaaba' : '#ic-madina' }}"/></svg>
                        <span>{{ $meta['type'] === 'Meccan' ? __('quran.meccan') : __('quran.medinan') }}</span> ·
                        <span>{{ __('quran.ayahs', ['n' => bn($meta['ayahs'])]) }}</span>
                    </p>
                    {{-- Hifz (owner 2026-12-11): progress, whole-surah mark, "only memorised" and revision mode --}}
                    <template x-if="me">
                        <div class="quran-hifz-bar">
                            <a :href="me.mineUrl" class="flex items-center gap-2 text-xs text-muted hover:text-brand" :title="@js(__('quran.my_quran'))">
                                <span class="shrink-0" x-text="@js(__('quran.hifz_short', ['n' => '__N__', 't' => '__T__'])).replace('__N__', bnNum(hifz.size)).replace('__T__', bnNum(me.total))"></span>
                                <span class="h-1.5 flex-1 rounded-full bg-line/70 overflow-hidden"><span class="block h-full rounded-full bg-emerald-500 transition-all" :style="'width:' + hifzPercent + '%'"></span></span>
                            </a>
                            <div class="mt-2.5 flex flex-wrap items-center justify-center gap-2">
                                <button type="button" @click="wholeSurah(!allMemorized)" class="quran-chip" :class="allMemorized && 'is-on'" :aria-pressed="allMemorized">
                                    <x-ui.icon name="check" class="w-3.5 h-3.5" />
                                    <span x-text="allMemorized ? @js(__('quran.hifz_clear_all')) : @js(__('quran.hifz_whole_surah'))"></span>
                                </button>
                                <button type="button" x-show="hifz.size" x-cloak @click="setOnlyHifz(!onlyHifz)" class="quran-chip" :class="onlyHifz && 'is-on'" :aria-pressed="onlyHifz">
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M3 5h18M6 12h12M10 19h4"/></svg>
                                    {{ __('quran.hifz_only') }}
                                </button>
                                <button type="button" x-show="hifz.size" x-cloak @click="setRevise(!revise)" class="quran-chip" :class="revise && 'is-on'" :aria-pressed="revise">
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><path d="m3 3 18 18"/></svg>
                                    {{ __('quran.hifz_revise') }}
                                </button>
                            </div>
                            <p x-show="revise" x-cloak class="mt-2 text-xs text-muted">{{ __('quran.hifz_revise_hint') }}</p>
                        </div>
                    </template>
                    <button type="button" @click="current === null ? playAt(0) : toggle()" :disabled="loading || failed"
                            class="press mt-4 inline-flex items-center gap-2 rounded-full bg-brand text-brand-ink px-5 py-2.5 text-sm font-bold shadow-sm disabled:opacity-50">
                        <span class="size-4" x-show="!playing">{!! $playSvg !!}</span>
                        <span class="size-4" x-show="playing" x-cloak>{!! $pauseSvg !!}</span>
                        <span x-text="playing ? @js(__('quran.pause')) : @js(__('quran.play_surah'))"></span>
                    </button>
                </div>
            </header>

            {{-- Bismillah (not before 1 and 9): the calligraphic ﷽ sign between gold ornaments, its meaning underneath --}}
            <div x-show="showBismillah && !loading && !failed" x-cloak class="quran-bismillah">
                <div class="qb-row">
                    <svg class="qb-orn" viewBox="0 0 140 24" aria-hidden="true">
                        <path class="ams" stroke-width="1.4" stroke-linecap="round" d="M2 12H104"/>
                        <path class="ams" stroke-width="1" stroke-linecap="round" d="M30 16.5H100M58 7.5H100"/>
                        <path class="amg" d="M106 12 115 5 124 12 115 19Z"/>
                        <path class="amf" d="M110.5 12 115 8.6 119.5 12 115 15.4Z"/>
                        <circle class="amg" cx="131" cy="12" r="2.6"/>
                        <circle class="amg" cx="137.4" cy="12" r="1.5"/>
                    </svg>
                    <p class="qb-text quran-gold-soft" lang="ar" dir="rtl" :style="`font-size:${Math.round(arabicPx * 1.9)}px`" aria-label="بِسْمِ ٱللَّهِ ٱلرَّحْمَـٰنِ ٱلرَّحِيمِ">&#xFDFD;</p>
                    <svg class="qb-orn qb-flip" viewBox="0 0 140 24" aria-hidden="true">
                        <path class="ams" stroke-width="1.4" stroke-linecap="round" d="M2 12H104"/>
                        <path class="ams" stroke-width="1" stroke-linecap="round" d="M30 16.5H100M58 7.5H100"/>
                        <path class="amg" d="M106 12 115 5 124 12 115 19Z"/>
                        <path class="amf" d="M110.5 12 115 8.6 119.5 12 115 15.4Z"/>
                        <circle class="amg" cx="131" cy="12" r="2.6"/>
                        <circle class="amg" cx="137.4" cy="12" r="1.5"/>
                    </svg>
                </div>
                <p class="qb-tr">{{ __('quran.bismillah_meaning') }}</p>
            </div>

            {{-- Loading / failure --}}
            <div x-show="loading" class="space-y-4 mt-6" aria-live="polite">
                <p class="sr-only">{{ __('quran.loading') }}</p>
                @for ($i = 0; $i < 4; $i++)
                    <div class="border-b border-line/70 pb-6 space-y-3">
                        <div class="h-10 rounded-lg bg-line/40 animate-pulse ms-auto w-4/5"></div>
                        <div class="h-4 rounded bg-line/40 animate-pulse w-3/5"></div>
                    </div>
                @endfor
            </div>
            <div x-show="failed" x-cloak class="text-center py-14">
                <p class="text-muted">{{ __('quran.failed') }}</p>
                <button type="button" @click="load()" class="mt-3 press rounded-full bg-brand text-brand-ink px-5 py-2 text-sm font-bold">{{ __('quran.retry') }}</button>
            </div>

            {{-- Verse by verse --}}
            <p x-show="wordsOn && prefs.wbw && prefs.mode === 'translation' && (wordsLoading || wordsFailed)" x-cloak role="status"
               class="mb-3 rounded-xl bg-surface-raised px-4 py-2.5 text-sm text-muted">
                <span x-show="wordsLoading">{{ __('quran.wbw_loading') }}</span>
                <span x-show="wordsFailed && !wordsLoading">{{ __('quran.wbw_failed') }} <button type="button" class="tap font-semibold text-brand hover:underline" @click="loadWords()">{{ __('quran.retry') }}</button></span>
            </p>
            <template x-if="!loading && !failed && prefs.mode === 'translation'">
                <div>
                    {{-- Drawn a block at a time (drawAll in quran.js), so a long surah never freezes a phone --}}
                    <template x-for="b in blocks" :key="b.from">
                    <div>
                    <template x-for="{ a, i } in b.items" :key="a.n">
                        <article :id="`ayah-${a.n}`" data-ayah :data-i="i" class="quran-ayah" :class="{ 'is-playing': current === i, 'is-memorized': me && isMemorized(a) }" x-show="showAyah(a)">
                            <div class="quran-ayah-tools">
                                <span class="quran-key tabular-nums" x-text="bnNum(n) + ':' + bnNum(a.n)"></span>
                                <button type="button" @click="toggleAyah(i)" class="quran-tool quran-play" :aria-label="current === i && playing ? @js(__('quran.pause')) : @js(__('quran.play'))" :title="current === i && playing ? @js(__('quran.pause')) : @js(__('quran.play'))">
                                    <span class="size-4" x-show="!(current === i && playing)">{!! $playSvg !!}</span>
                                    <span class="size-4" x-show="current === i && playing" x-cloak>{!! $pauseSvg !!}</span>
                                </button>
                                <button type="button" @click="copy(a)" class="quran-tool" :aria-label="@js(__('quran.copy'))" :title="copiedKey === `c${a.n}` ? @js(__('quran.copied')) : @js(__('quran.copy'))">
                                    <x-ui.icon name="copy" class="w-4 h-4" x-show="copiedKey !== `c${a.n}`" />
                                    <x-ui.icon name="check" class="w-4 h-4 text-brand" x-show="copiedKey === `c${a.n}`" x-cloak />
                                </button>
                                <template x-if="me">
                                    <span class="contents">
                                        <button type="button" @click="toggleBookmark(a)" class="quran-tool" :class="isBookmarked(a) && 'text-gold-ink'" :aria-pressed="isBookmarked(a)"
                                                :aria-label="isBookmarked(a) ? @js(__('quran.unbookmark')) : @js(__('quran.bookmark'))" :title="isBookmarked(a) ? @js(__('quran.unbookmark')) : @js(__('quran.bookmark'))">
                                            <svg class="w-4 h-4" viewBox="0 0 24 24" :fill="isBookmarked(a) ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" aria-hidden="true"><path d="M6.5 3.5h11a1 1 0 0 1 1 1v16l-6.5-4-6.5 4v-16a1 1 0 0 1 1-1Z"/></svg>
                                        </button>
                                        <button type="button" @click="toggleMemorized(a)" class="quran-tool quran-hifz" :class="isMemorized(a) && 'is-on'" :aria-pressed="isMemorized(a)"
                                                :aria-label="isMemorized(a) ? @js(__('quran.unmark_memorized')) : @js(__('quran.mark_memorized'))" :title="isMemorized(a) ? @js(__('quran.unmark_memorized')) : @js(__('quran.mark_memorized'))">
                                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5a3 3 0 1 0-5.997.125 4 4 0 0 0-2.526 5.77 4 4 0 0 0 .556 6.588A4 4 0 1 0 12 18Z"/><path d="M12 5a3 3 0 1 1 5.997.125 4 4 0 0 1 2.526 5.77 4 4 0 0 1-.556 6.588A4 4 0 1 1 12 18Z"/><path d="M15 13a4.5 4.5 0 0 1-3-4 4.5 4.5 0 0 1-3 4"/><path d="M17.599 6.5a3 3 0 0 0 .399-1.375"/><path d="M6.003 5.125A3 3 0 0 0 6.401 6.5"/><path d="M3.477 10.896a4 4 0 0 1 .585-.396"/><path d="M19.938 10.5a4 4 0 0 1 .585.396"/><path d="M6 18a4 4 0 0 1-1.967-.516"/><path d="M19.967 17.484A4 4 0 0 1 18 18"/></svg>
                                        </button>
                                    </span>
                                </template>
                                <button type="button" @click="share(a)" class="quran-tool" :aria-label="@js(__('quran.share'))" :title="@js(__('quran.share'))">
                                    <svg x-show="copiedKey !== `s${a.n}`" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m14 5 7 7-7 7"/><path d="M21 12H11a7 7 0 0 0-7 7v1"/></svg>
                                    <x-ui.icon name="check" class="w-4 h-4 text-brand" x-show="copiedKey === `s${a.n}`" x-cloak />
                                </button>
                            </div>
                            <div class="min-w-0 flex-1" :class="isHiddenForRevision(a) && 'quran-veiled'" @click="revise && reveal(a)">
                                {{-- Memorised verse (owner 2026-12-11): a clear "memorised" tag, not just the counter above --}}
                                <p x-show="me && isMemorized(a)" x-cloak class="quran-hifz-tag"><x-ui.icon name="check" class="w-3.5 h-3.5" />{{ __('quran.memorized_badge') }}</p>
                                <p x-show="isHiddenForRevision(a)" x-cloak class="quran-veil-hint">{{ __('quran.hifz_tap_to_show') }}</p>
                                <p x-show="(prefs.verseShow !== 'translation' || !prefs.translations.length) && !wbwFor(i)" class="quran-ar quran-text" :class="scriptClass" lang="ar" dir="rtl" :style="`font-size:${arabicPx}px`"
                                   x-html="arabic(a) + ' ' + marker(a)"></p>
                                {{-- Word by word (owner 2026-12-25): each word with its meaning under it; a tap recites the word --}}
                                <template x-if="wbwFor(i)">
                                    <div class="quran-wbw quran-text" dir="rtl">
                                        <template x-for="(w, wi) in wordsOf(i)" :key="wi">
                                            <button type="button" class="quran-word" :class="sayingWord === `${a.n}:${wi + 1}` && 'is-saying'" @click.stop="revise && isHiddenForRevision(a) ? reveal(a) : sayWord(a, wi)"
                                                    :aria-label="w.m">
                                                <span class="quran-ar quran-word-ar" :class="scriptClass" lang="ar" :style="`font-size:${arabicPx}px`" x-html="wordArabic(w)"></span>
                                                <span x-show="prefs.wbwTranslit && w.t" class="quran-word-tl" lang="en" x-text="w.t"></span>
                                                <span class="quran-word-m" :lang="wordsLang" dir="ltr" :style="`font-size:${Math.max(12, trPx - 2)}px`" x-text="w.m"></span>
                                            </button>
                                        </template>
                                        <span class="quran-ar quran-word-end" lang="ar" :style="`font-size:${arabicPx}px`" x-html="marker(a)"></span>
                                    </div>
                                </template>
                                <template x-for="id in (prefs.verseShow === 'arabic' ? [] : prefs.translations)" :key="id">
                                    <div class="mt-3 first:mt-0">
                                        <p class="text-ink leading-relaxed" :lang="id.startsWith('en') ? 'en' : 'bn'" :style="`font-size:${trPx}px`" x-text="a.tr[id]"></p>
                                        <p class="mt-1 text-xs text-muted" x-show="prefs.translations.length > 1" x-text="'— ' + trLabel(id)"></p>
                                    </div>
                                </template>
                            </div>
                        </article>
                    </template>
                    </div>
                    </template>
                </div>
            </template>

            {{-- Reading: Arabic, page by page of the 604-page Madinah mushaf (Al Quran Cloud gives each verse's page), the
                 page number under each page like quran.com. The line breaks inside a page are the browser's — matching the
                 printed lines exactly would need the King Fahd Complex per-page fonts. --}}
            <template x-if="!loading && !failed && prefs.mode === 'reading' && (prefs.readShow === 'arabic' || !prefs.translations.length)">
                <div class="space-y-4">
                    <template x-for="pg in pages" :key="pg.page">
                        <section class="quran-page">
                            <div class="quran-reading quran-ar" :class="scriptClass" lang="ar" dir="rtl" :style="`font-size:${arabicPx}px`">
                                <template x-for="it in pg.items" :key="it.a.n">
                                    <span :id="`ayah-${it.a.n}`" data-ayah :data-i="it.i" @click="toggleAyah(it.i)" class="quran-reading-ayah" :class="current === it.i && 'is-playing'"
                                          x-html="arabic(it.a) + ' ' + marker(it.a) + ' '"></span>
                                </template>
                            </div>
                            <p class="quran-page-no"><span x-text="@js(__('quran.page')).replace(':n', bnNum(pg.page))"></span></p>
                        </section>
                    </template>
                </div>
            </template>
            {{-- Reading: the meaning as continuous text, a small verse number before each verse --}}
            <template x-if="!loading && !failed && prefs.mode === 'reading' && prefs.readShow === 'translation' && prefs.translations.length">
                <div class="space-y-5">
                    <template x-for="(id, ti) in prefs.translations" :key="id">
                        <div class="quran-reading quran-reading-tr" :lang="id.startsWith('en') ? 'en' : 'bn'" :style="`font-size:${trPx + 1}px`">
                            <p class="text-xs font-bold text-muted mb-2" x-show="prefs.translations.length > 1" x-text="trLabel(id)"></p>
                            <template x-for="(a, i) in ayahs" :key="id + a.n">
                                <span :id="ti === 0 ? `ayah-${a.n}` : null" :data-ayah="ti === 0 ? '' : null" :data-i="i" @click="toggleAyah(i)" class="quran-reading-ayah" :class="current === i && 'is-playing'"><sup class="quran-tr-num" x-text="bnNum(a.n)"></sup><span x-text="a.tr[id]"></span> </span>
                            </template>
                        </div>
                    </template>
                </div>
            </template>

            {{-- Previous / next surah --}}
            <nav x-show="!loading && allDrawn" class="mt-10 flex items-center justify-between gap-3" aria-label="{{ __('quran.surahs') }}">
                @if ($surah > 1)
                    <a href="{{ route('quran.show', $surah - 1) }}" class="press inline-flex items-center gap-2 rounded-full border border-line bg-card px-4 py-2.5 text-sm font-semibold text-ink hover:border-brand/40">
                        <x-ui.icon name="chevron" class="w-4 h-4 rotate-180" /> {{ __('quran.prev_surah') }}
                    </a>
                @else <span></span> @endif
                <a href="{{ route('quran.index') }}" class="tap text-sm font-semibold text-muted hover:text-brand">{{ __('quran.surahs') }}</a>
                @if ($surah < 114)
                    <a href="{{ route('quran.show', $surah + 1) }}" class="press inline-flex items-center gap-2 rounded-full bg-brand text-brand-ink px-4 py-2.5 text-sm font-bold">
                        {{ __('quran.next_surah') }} <x-ui.icon name="chevron" class="w-4 h-4" />
                    </a>
                @else <span></span> @endif
            </nav>
            <p x-show="allDrawn" class="mt-8 text-center text-xs text-muted leading-relaxed" x-text="sourceLine"></p>
        </div>
    </div>

    {{-- ── Settings drawer ───────────────────────────────────────────────────────────────────────── --}}
    <div x-show="settingsOpen" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-black/40" @click="settingsOpen = false"></div>
    <aside x-show="settingsOpen" x-cloak x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-x-full rtl:-translate-x-full" x-transition:enter-end="translate-x-0"
           x-transition:leave="transition duration-200 ease-in" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full rtl:-translate-x-full"
           class="fixed inset-y-0 end-0 z-50 w-[22rem] max-w-[92vw] bg-card border-s border-line shadow-2xl flex flex-col" role="dialog" aria-modal="true" aria-label="{{ __('quran.settings') }}">
        <div class="flex items-center justify-between px-5 h-16 border-b border-line">
            <h2 class="font-bold text-ink">{{ __('quran.settings') }}</h2>
            <button type="button" @click="settingsOpen = false" class="press grid place-items-center size-9 rounded-full hover:bg-ink/5" aria-label="{{ __('quran.close') }}"><x-ui.icon name="close" class="w-5 h-5" /></button>
        </div>
        <div class="flex-1 overflow-y-auto p-5 space-y-6">
            <section>
                <h3 class="quran-set-h">{{ __('quran.reading_view') }}</h3>
                @include('quran._mode_toggle', ['wide' => true])
            </section>

            <section>
                <h3 class="quran-set-h">{{ __('quran.script') }}</h3>
                <p class="quran-ar mb-3 rounded-xl bg-surface-raised px-3 py-4 text-center text-ink leading-[2]" :class="scriptClass" dir="rtl" lang="ar" :style="`font-size:${arabicPx}px`" x-html="previewHtml"></p>
                <div class="segmented w-full" role="group" aria-label="{{ __('quran.script') }}">
                    <button type="button" class="segmented-item flex-1" :aria-current="prefs.script === 'uthmani'" @click="setScript('uthmani')">{{ __('quran.script_uthmani') }}</button>
                    <button type="button" class="segmented-item flex-1" :aria-current="prefs.script === 'indopak'" @click="setScript('indopak')">{{ __('quran.script_indopak') }}</button>
                    <button type="button" class="segmented-item flex-1" :aria-current="prefs.script === 'tajweed'" @click="setScript('tajweed')">{{ __('quran.script_tajweed') }}</button>
                </div>
                <div class="mt-4 flex items-center justify-between gap-3">
                    <span class="text-sm font-semibold text-ink">{{ __('quran.arabic_size') }}</span>
                    <div class="quran-stepper">
                        <button type="button" @click="sizeStep('arabicSize', -1, 8)" :disabled="prefs.arabicSize <= 1" aria-label="−">−</button>
                        <span class="tabular-nums" x-text="bnNum(prefs.arabicSize)"></span>
                        <button type="button" @click="sizeStep('arabicSize', 1, 8)" :disabled="prefs.arabicSize >= 8" aria-label="+">+</button>
                    </div>
                </div>
            </section>

            <section x-show="wordsOn" x-cloak>
                <h3 class="quran-set-h">{{ __('quran.wbw') }}</h3>
                <label class="flex items-center justify-between gap-3 rounded-xl border px-3 py-2.5 text-sm cursor-pointer transition"
                       :class="prefs.wbw ? 'border-brand bg-brand-tint text-brand font-semibold' : 'border-line text-ink hover:bg-ink/5'">
                    <span>{{ __('quran.wbw_show') }}</span>
                    <input type="checkbox" :checked="prefs.wbw" @change="setWbw($event.target.checked)" class="size-4 accent-[var(--brand)]">
                </label>
                <div x-show="prefs.wbw" x-cloak class="mt-3 space-y-3">
                    <div class="segmented w-full" role="group" aria-label="{{ __('quran.wbw_lang') }}">
                        <button type="button" class="segmented-item flex-1" :aria-current="prefs.wbwLang === 'bn'" @click="setWbwLang('bn')">বাংলা</button>
                        <button type="button" class="segmented-item flex-1" :aria-current="prefs.wbwLang === 'en'" @click="setWbwLang('en')">English</button>
                    </div>
                    <label class="flex items-center justify-between gap-3 rounded-xl border border-line px-3 py-2.5 text-sm text-ink cursor-pointer hover:bg-ink/5">
                        <span>{{ __('quran.wbw_translit') }}</span>
                        <input type="checkbox" x-model="prefs.wbwTranslit" class="size-4 accent-[var(--brand)]">
                    </label>
                    <p class="text-xs text-muted">{{ __('quran.wbw_hint') }}</p>
                </div>
            </section>

            <section>
                <h3 class="quran-set-h">{{ __('quran.translations') }}</h3>
                <div class="space-y-1.5">
                    <template x-for="tr in TRANSLATIONS" :key="tr.id">
                        <label class="flex items-center gap-3 rounded-xl border px-3 py-2.5 text-sm cursor-pointer transition"
                               :class="prefs.translations.includes(tr.id) ? 'border-brand bg-brand-tint text-brand font-semibold' : 'border-line text-ink hover:bg-ink/5'">
                            <input type="checkbox" :checked="prefs.translations.includes(tr.id)" @change="toggleTranslation(tr.id)" class="size-4 accent-[var(--brand)]">
                            <span x-text="trLabel(tr.id)"></span>
                        </label>
                    </template>
                </div>
                <div class="mt-4 flex items-center justify-between gap-3">
                    <span class="text-sm font-semibold text-ink">{{ __('quran.translation_size') }}</span>
                    <div class="quran-stepper">
                        <button type="button" @click="sizeStep('translationSize', -1, 6)" :disabled="prefs.translationSize <= 1" aria-label="−">−</button>
                        <span class="tabular-nums" x-text="bnNum(prefs.translationSize)"></span>
                        <button type="button" @click="sizeStep('translationSize', 1, 6)" :disabled="prefs.translationSize >= 6" aria-label="+">+</button>
                    </div>
                </div>
            </section>

            <section>
                <h3 class="quran-set-h">{{ __('quran.reciter') }}</h3>
                <select x-model="prefs.reciter" @change="changeReciter()" aria-label="{{ __('quran.reciter') }}"
                        class="w-full rounded-xl bg-surface-raised text-ink border border-line px-4 py-2.5 text-base sm:text-sm outline-none focus:border-brand">
                    <template x-for="r in RECITERS" :key="r.id">
                        <option :value="r.id" x-text="@js(app()->getLocale() === 'en') ? r.en : r.bn" :selected="r.id === prefs.reciter"></option>
                    </template>
                </select>
                <label class="mt-3 flex items-center justify-between gap-2 text-sm text-ink cursor-pointer">
                    {{ __('quran.autoscroll') }} <input type="checkbox" x-model="prefs.autoscroll" class="size-4 accent-[var(--brand)]">
                </label>
                <label class="mt-2 flex items-center justify-between gap-2 text-sm text-ink cursor-pointer">
                    {{ __('quran.repeat') }} <input type="checkbox" x-model="prefs.repeat" class="size-4 accent-[var(--brand)]">
                </label>
            </section>

            <section>
                <h3 class="quran-set-h">{{ __('quran.tajweed_rules') }}</h3>
                <ul class="grid gap-1">
                    @foreach (['n', 'p', 'o', 'm', 'q', 'g', 'f', 'c', 'i', 'a', 'u', 'w', 'd', 'h'] as $code)
                        <li class="flex items-center gap-2.5 text-[13px] text-ink"><span class="size-3 rounded-full shrink-0 tj-dot-{{ $code }}"></span>{{ __('quran.tj_'.$code) }}</li>
                    @endforeach
                </ul>
            </section>

            <button type="button" @click="resetPrefs()" class="w-full rounded-xl border border-line px-4 py-2.5 text-sm font-semibold text-muted hover:text-ink hover:border-brand/40">{{ __('quran.reset') }}</button>
        </div>
    </aside>

    {{-- Hifz confirmation (owner 2026-12-11): says plainly what the brain button just saved --}}
    <div x-show="hifzNote" x-cloak x-transition.opacity.duration.200ms role="status" aria-live="polite" class="quran-hifz-toast" :class="playerShown && 'with-player'">
        <svg class="w-5 h-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
        <span x-text="hifzNote"></span>
    </div>

    {{-- ── Player ────────────────────────────────────────────────────────────────────────────────── --}}
    <div x-show="playerShown" x-cloak x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-y-full opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
         class="quran-player" role="region" aria-label="{{ __('quran.reciter') }}">
        <div class="h-1 bg-line/60 cursor-pointer" @click="seek($event)">
            <div class="h-full bg-brand transition-[width] duration-200" :style="`width:${progress}%`"></div>
        </div>
        <div class="max-w-3xl mx-auto px-3 sm:px-6 pt-1.5 pb-2">
            {{-- what is playing: one small centred line, out of the controls' way --}}
            <p class="text-center text-xs leading-4 text-muted truncate" :class="audioError && 'text-danger!'">
                <span x-show="!audioError">
                    <span class="font-semibold text-ink" x-text="surahName(surah)"></span>
                    <span class="tabular-nums" x-show="current !== null" x-text="' ' + bnNum(n) + ':' + bnNum(ayahs[current]?.n ?? '')"></span>
                    <span x-text="' · ' + reciterLabel()"></span>
                </span>
                <span x-show="audioError" x-text="audioError"></span>
            </p>
            <div class="mt-1 grid grid-cols-[1fr_auto_1fr] items-center gap-2">
                <div class="flex items-center gap-1 justify-start">
                    <button type="button" @click="cycleSpeed()" class="quran-pbtn w-auto! px-2.5 text-xs font-bold tabular-nums" aria-label="{{ __('quran.speed') }}" x-text="bnNum(prefs.speed) + '×'"></button>
                    <button type="button" @click="prefs.repeat = !prefs.repeat" class="quran-pbtn" :class="prefs.repeat && 'bg-brand-tint! text-brand!'" aria-label="{{ __('quran.repeat') }}" :aria-pressed="prefs.repeat" title="{{ __('quran.repeat') }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-5" aria-hidden="true"><path d="m17 2 4 4-4 4"/><path d="M3 11v-1a4 4 0 0 1 4-4h14"/><path d="m7 22-4-4 4-4"/><path d="M21 13v1a4 4 0 0 1-4 4H3"/></svg>
                    </button>
                </div>
                <div class="flex items-center gap-2 sm:gap-3">
                    <button type="button" @click="prev()" class="quran-pbtn" aria-label="{{ __('quran.prev_ayah') }}" :disabled="!current">
                        <svg viewBox="0 0 24 24" fill="currentColor" class="size-5 rtl:rotate-180" aria-hidden="true"><path d="M6 5h2v14H6zM20 6.2v11.6a.8.8 0 0 1-1.2.7L9.5 12.7a.8.8 0 0 1 0-1.4l9.3-5.8a.8.8 0 0 1 1.2.7Z"/></svg>
                    </button>
                    <button type="button" @click="toggle()" class="press relative grid place-items-center size-12 rounded-full bg-brand text-brand-ink shadow-md" :aria-label="playing ? @js(__('quran.pause')) : @js(__('quran.play'))">
                        {{-- one icon only; while the next file is still coming a thin ring turns around the button's edge --}}
                        <span class="quran-play-ring" x-show="loadingAudio" x-cloak aria-hidden="true"></span>
                        <span class="size-5" x-show="!playing && !loadingAudio">{!! $playSvg !!}</span>
                        <span class="size-5" x-show="playing || loadingAudio" x-cloak>{!! $pauseSvg !!}</span>
                    </button>
                    <button type="button" @click="next()" class="quran-pbtn" aria-label="{{ __('quran.next_ayah') }}" :disabled="current === null || current >= ayahs.length - 1">
                        <svg viewBox="0 0 24 24" fill="currentColor" class="size-5 rtl:rotate-180" aria-hidden="true"><path d="M16 5h2v14h-2zM4 6.2v11.6a.8.8 0 0 0 1.2.7l9.3-5.8a.8.8 0 0 0 0-1.4L5.2 5.5A.8.8 0 0 0 4 6.2Z"/></svg>
                    </button>
                </div>
                <div class="flex items-center gap-1 justify-end">
                    <button type="button" @click="settingsOpen = true" class="quran-pbtn" aria-label="{{ __('quran.reciter') }}"><x-ui.icon name="settings" class="w-5 h-5" /></button>
                    <button type="button" @click="closePlayer()" class="quran-pbtn" aria-label="{{ __('quran.close_player') }}"><x-ui.icon name="close" class="w-5 h-5" /></button>
                </div>
            </div>
        </div>
    </div>
    @include('quran._share')
</div>
</x-layout.public>
