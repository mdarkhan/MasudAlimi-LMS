@php
    use App\Support\HadithMeta;
    $en = app()->getLocale() === 'en';
    [$bnName, $enName, $arName] = HadithMeta::BOOKS[$book];
    $bookName = $en ? $enName : $bnName;
    $sections = HadithMeta::SECTIONS[$book];
    $s = $sections[$chapter];
    $title = $en ? $s[1] : $s[0];
    $keys = array_keys($sections);
    $pos = array_search($chapter, $keys, true);
    $prev = $pos > 0 ? $keys[$pos - 1] : null;
    $next = $pos < count($keys) - 1 ? $keys[$pos + 1] : null;
    // Bukhari and Muslim carry no per-hadith grade in the source: their hadiths are accepted as sahih by the scholars
    // (owner 2026-12-09), so they get one collection-level tag — not on Muslim's introduction (chapter 0), which is
    // mostly sayings about narrators rather than graded hadith.
    $collectionSahih = in_array($book, ['bukhari', 'muslim'], true) && ! ($book === 'muslim' && $chapter === 0);
    $cfg = [
        'book' => $book,
        'chapter' => $chapter,
        'cdn' => HadithMeta::CDN,
        'url' => route('hadith.chapter', [$book, $chapter]),
        'bookName' => $bnName,   // content reference stays Bengali
        'editions' => __('hadith.edition_names'),
        't' => ['hadith_n' => __('hadith.hadith_n'), 'link_copied' => __('hadith.link_copied')],
    ];
@endphp
@include('hadith._font')

@push('head')
    {!! \App\Support\StructuredData::breadcrumbs(['হাদীস' => route('hadith.index'), $bnName => route('hadith.book', $book)]
        + (count($sections) > 1 ? [$s[0] => route('hadith.chapter', [$book, $chapter])] : [])) !!}
    {{-- The hadiths are the page's main content but come from jsDelivr: ask for them now (same URLs as load() in
         hadith.js) instead of after the script has started. --}}
    @foreach (['ben', 'ara'] as $lang)
        <link rel="preload" as="fetch" crossorigin href="{{ HadithMeta::CDN }}/editions/{{ $lang }}-{{ $book }}/sections/{{ $chapter }}.min.json">
    @endforeach
@endpush

<x-layout.public :title="count($sections) > 1 ? $title.' — '.$bookName : $bookName" :description="__('hadith.chapter_seo', ['book' => $bnName, 'no' => bn($chapter), 'chapter' => $s[0], 'n' => bn($s[2])])" :canonical="route('hadith.chapter', [$book, $chapter])">
<div x-data="hadithChapter(@js($cfg))" class="pb-16 {{ 'hd-'.app(\App\Services\Settings\Appearance::class)->hadithDome() }}" :class="'hadith-size-' + prefs.size">
    @include('hadith._dome')
    {{-- Toolbar: book › chapter, display settings --}}
    <div class="sticky top-16 z-20 glass [--glass-tint:var(--surface)] border-b border-line/60">
        <div class="max-w-4xl mx-auto h-14 px-3 sm:px-6 flex items-center gap-2">
            <a href="{{ route('hadith.book', $book) }}" class="hadith-back press shrink-0" aria-label="{{ __('hadith.all_chapters') }}" title="{{ __('hadith.all_chapters') }}">
                <x-ui.icon name="chevron" class="w-4 h-4 rotate-180 rtl:rotate-0" /><span>{{ __('hadith.back') }}</span>
            </a>
            <div class="min-w-0 flex-1">
                <p class="text-xs text-muted truncate">{{ $bookName }} · {{ __('hadith.chapter_n', ['n' => bn($chapter)]) }}</p>
                <p class="font-bold text-ink leading-tight truncate">{{ $title }}</p>
            </div>
            <div class="relative" @click.outside="settingsOpen = false">
                <button type="button" @click="settingsOpen = !settingsOpen" :aria-expanded="settingsOpen" aria-label="{{ __('hadith.text_size') }}"
                        class="press inline-flex items-center gap-1.5 rounded-full border border-line bg-card px-3 h-9 text-sm font-semibold text-ink hover:border-brand/40">
                    <span aria-hidden="true" class="font-black">অ<span class="text-xs">অ</span></span>
                    <x-ui.icon name="chevron-down" class="w-3.5 h-3.5 text-muted" />
                </button>
                <div x-show="settingsOpen" x-cloak x-transition:enter="menu-enter" x-transition:enter-start="menu-from" x-transition:enter-end="menu-to"
                     x-transition:leave="menu-leave" x-transition:leave-start="menu-to" x-transition:leave-end="menu-from"
                     class="menu-panel glass-panel absolute end-0 mt-2 w-64 max-w-[calc(100vw-1.5rem)] p-3! z-30">
                    <label class="flex items-center justify-between gap-2 rounded-lg bg-surface-raised px-2.5 py-2 text-[13px] font-semibold text-ink cursor-pointer">
                        {{ __('hadith.show_arabic') }}
                        <input type="checkbox" x-model="prefs.arabic" class="size-4 accent-[var(--brand)]">
                    </label>
                    <p class="mt-3 px-1 text-[13px] font-semibold text-ink">{{ __('hadith.text_size') }}</p>
                    <div class="mt-1.5 flex items-center gap-2 px-1">
                        <button type="button" @click="prefs.size = Math.max(1, prefs.size - 1)" class="press size-8 rounded-full border border-line text-ink font-bold" aria-label="−">−</button>
                        <input type="range" min="1" max="5" step="1" x-model.number="prefs.size" class="flex-1 accent-[var(--brand)]" aria-label="{{ __('hadith.text_size') }}">
                        <button type="button" @click="prefs.size = Math.min(5, prefs.size + 1)" class="press size-8 rounded-full border border-line text-ink font-bold" aria-label="+">+</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="max-w-4xl mx-auto px-3 sm:px-6">
        <header class="text-center py-8">
            <p class="text-xs font-bold text-brand">{{ __('hadith.chapter_n', ['n' => bn($chapter)]) }}</p>
            <h1 class="mt-1 text-2xl sm:text-3xl font-black text-ink">{{ $title }}</h1>
            @unless ($en)<p class="mt-1 text-sm text-muted">{{ $s[1] }}</p>@endunless
            <p class="mt-1 text-sm text-muted tabular-nums">{{ __('hadith.hadith_count', ['n' => bn($s[2])]) }}</p>
        </header>

        {{-- In the page from the start (not an x-if, which appears only once the script runs), one tall box per hadith
             up to four, so the footer does not jump while the hadiths are on their way. --}}
        <div x-show="loading" class="grid gap-4" aria-live="polite">
            <p class="sr-only">{{ __('hadith.loading') }}</p>
            @for ($i = 0; $i < min(4, max(1, $s[2])); $i++)<div class="h-72 rounded-2xl bg-line/40 animate-pulse"></div>@endfor
        </div>
        <template x-if="failed">
            <div class="text-center py-12">
                <p class="text-muted">{{ __('hadith.failed') }}</p>
                <button type="button" @click="load()" class="mt-3 press rounded-full bg-brand text-brand-ink px-5 py-2 text-sm font-bold">{{ __('hadith.retry') }}</button>
            </div>
        </template>

        <div class="grid gap-4">
            <template x-for="h in items" :key="h.n">
                <article :id="'h' + h.n" class="hadith-card rounded-2xl border border-line bg-card shadow-(--shadow-soft) p-4 sm:p-6 transition">
                    <div class="flex items-center gap-3">
                        <a :href="'#h' + h.n" class="hadith-dome" :aria-label="@js(__('hadith.hadith_n')).replace(':n', bnNum(h.n))"><svg aria-hidden="true"><use href="#hd-dome" width="100%" height="100%"/></svg><span :class="String(h.n).length >= 4 ? 'is-4' : (String(h.n).length === 3 && 'is-3')" x-text="bnNum(h.n)"></span></a>
                        <span class="flex-1"></span>
                        <button type="button" @click="copy(h)" class="press inline-flex items-center gap-1.5 rounded-full border border-line px-3 h-8 text-xs font-semibold text-ink hover:border-brand/40">
                            <x-ui.icon name="copy" class="w-3.5 h-3.5" />
                            <span x-text="copiedId === h.n ? @js(__('hadith.copied')) : @js(__('hadith.copy'))"></span>
                        </button>
                        <button type="button" @click="share(h)" class="press inline-flex items-center gap-1.5 rounded-full border border-line px-3 h-8 text-xs font-semibold text-ink hover:border-brand/40">
                            <x-ui.icon name="share" class="w-3.5 h-3.5" />{{ __('hadith.share') }}
                        </button>
                    </div>

                    <p x-show="prefs.arabic && h.ar" class="mt-4 hadith-ar hadith-ar-text text-ink text-right" lang="ar" dir="rtl" x-text="h.ar"></p>
                    <p x-show="prefs.arabic && h.ar" class="my-4 border-t border-line/70" aria-hidden="true"></p>
                    <p class="hadith-bn text-ink" :class="!(prefs.arabic && h.ar) && 'mt-4'" lang="bn" x-text="h.bn"></p>

                    {{-- Footer: grade, the reference, and the number in the Bengali printed editions --}}
                    <footer class="mt-5 pt-4 border-t border-line/70 grid gap-3">
                        <div x-show="h.grades.length" class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-bold text-muted">{{ __('hadith.grade') }}:</span>
                            <template x-for="(g, i) in h.grades" :key="i">
                                <span class="hadith-grade" :class="'is-' + g.tone">
                                    <span x-text="g.grade"></span><span class="hadith-grader" x-text="'(' + graderName(g.name) + ')'"></span>
                                    <span x-show="g.also" class="hadith-grade-also" x-text="g.also"></span>
                                </span>
                            </template>
                        </div>
                        @if ($collectionSahih)
                            <div x-show="!h.grades.length" class="flex flex-wrap items-center gap-2">
                                <span class="text-xs font-bold text-muted">{{ __('hadith.grade') }}:</span>
                                <span class="hadith-grade is-sahih" title="{{ __('hadith.collection_sahih_note', ['book' => $bookName]) }}">
                                    <span>{{ __('hadith.sahih') }}</span><span class="hadith-grader">({{ __('hadith.collection_sahih', ['book' => $bookName]) }})</span>
                                </span>
                            </div>
                        @endif
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="hadith-ref">
                                <x-ui.icon name="book" class="w-3.5 h-3.5" />
                                <span x-text="cfgBook + ' · ' + @js(__('hadith.hadith_n')).replace(':n', bnNum(h.n))"></span>
                            </span>
                            <template x-if="h.editions.length">
                                <span class="contents">
                                    <span class="text-xs text-muted" title="{{ __('hadith.editions_note') }}">{{ __('hadith.editions') }}:</span>
                                    <template x-for="e in h.editions" :key="e.key">
                                        <span class="hadith-edition"><span x-text="editionName(e.key)"></span> <b x-text="e.no"></b></span>
                                    </template>
                                </span>
                            </template>
                        </div>
                    </footer>
                </article>
            </template>
        </div>

        <nav x-show="!loading" x-cloak class="mt-8 flex items-center justify-between gap-3" aria-label="{{ __('hadith.chapters') }}">
            @if ($prev !== null)
                <a href="{{ route('hadith.chapter', [$book, $prev]) }}" class="press inline-flex items-center gap-1.5 rounded-full border border-line bg-card px-4 py-2 text-sm font-semibold text-ink hover:border-brand/40 min-w-0">
                    <x-ui.icon name="chevron" class="w-4 h-4 rotate-180 rtl:rotate-0 shrink-0" /><span class="truncate">{{ __('hadith.prev') }}</span>
                </a>
            @else <span></span> @endif
            <a href="{{ route('hadith.book', $book) }}" class="tap text-sm font-semibold text-brand hover:underline">{{ __('hadith.all_chapters') }}</a>
            @if ($next !== null)
                <a href="{{ route('hadith.chapter', [$book, $next]) }}" class="press inline-flex items-center gap-1.5 rounded-full bg-brand text-brand-ink px-4 py-2 text-sm font-bold min-w-0">
                    <span class="truncate">{{ __('hadith.next') }}</span><x-ui.icon name="chevron" class="w-4 h-4 rtl:rotate-180 shrink-0" />
                </a>
            @else <span></span> @endif
        </nav>

        <p class="mt-10 text-center text-xs text-muted max-w-2xl mx-auto">{{ __('hadith.source') }}</p>
    </div>

    <div x-show="toast" x-cloak x-transition.opacity class="fixed bottom-6 inset-x-0 z-40 flex justify-center pointer-events-none">
        <p class="rounded-full bg-ink text-surface px-4 py-2 text-sm font-semibold shadow-lg" x-text="toast"></p>
    </div>
</div>
</x-layout.public>
