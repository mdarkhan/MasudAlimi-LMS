@php
    use App\Support\HadithMeta;
    $en = app()->getLocale() === 'en';
    [$bnName, $enName, $arName, $bnBy, $enBy] = HadithMeta::BOOKS[$book];
    $name = $en ? $enName : $bnName;
    $sections = HadithMeta::SECTIONS[$book];
    $cfg = [
        'book' => $book,
        'cdn' => HadithMeta::CDN,
        'chapterUrl' => route('hadith.chapter', [$book, '__C__']),
        'sections' => collect($sections)->map(fn ($s, $n) => ['n' => $n, 'bn' => $s[0], 'en' => $s[1], 'lo' => $s[3], 'hi' => $s[4]])->values(),
        't' => ['no_number' => __('hadith.no_number'), 'no_match' => __('hadith.no_match'), 'search_short' => __('hadith.search_short')],
    ];
@endphp
@include('hadith._font')

@push('head')
    {!! \App\Support\StructuredData::breadcrumbs(['হাদীস' => route('hadith.index'), $bnName => route('hadith.book', $book)]) !!}
@endpush
<x-layout.public :title="__('hadith.seo_book_title', ['book' => $name])" :description="__('hadith.book_seo', ['book' => $bnName, 'n' => bn(number_format(HadithMeta::count($book))), 'c' => bn(count($sections))])" :canonical="route('hadith.book', $book)">
<div x-data="hadithBook(@js($cfg))" class="pb-16 {{ 'hd-'.app(\App\Services\Settings\Appearance::class)->hadithDome() }}">
    @include('hadith._dome')
    <x-hadith.hero>
        <p class="hadith-ar hadith-night-ar text-3xl sm:text-4xl leading-tight lg:text-left" lang="ar" dir="rtl">{{ $arName }}</p>
        <h1 class="hadith-night-title mt-1 text-2xl sm:text-3xl font-black">{{ $name }}</h1>
        <p class="hadith-night-sub mt-1 text-sm">
            {{ $en ? $enBy : $bnBy }}
            <strong class="font-semibold tabular-nums whitespace-nowrap"><span class="max-sm:hidden">· </span>{{ __('hadith.hadith_count', ['n' => bn(number_format(HadithMeta::count($book)))]) }} · {{ __('hadith.chapter_count', ['n' => bn(count($sections))]) }}</strong>
        </p>

        {{-- Search: a number jumps straight to that hadith; words search the whole Bengali text. --}}
        <form @submit.prevent="search()" class="relative mt-4 w-full max-w-xl mx-auto lg:mx-0" role="search">
            <x-ui.icon name="search" class="w-5 h-5 absolute start-4 top-1/2 -translate-y-1/2 text-muted" />
            <input x-model="query" type="search" enterkeyhint="search" placeholder="{{ __('hadith.search') }}" aria-label="{{ __('hadith.search') }}"
                   class="w-full rounded-full bg-card border border-line ps-12 pe-28 py-3.5 text-base text-ink shadow-(--shadow-soft) outline-none focus:border-brand focus:ring-4 focus:ring-brand/15">
            <button type="submit" class="press absolute end-1.5 top-1/2 -translate-y-1/2 rounded-full bg-brand text-brand-ink px-5 py-2 text-sm font-bold">{{ __('hadith.search_go') }}</button>
        </form>
    </x-hadith.hero>

    <div class="max-w-5xl mx-auto px-4 sm:px-6 mt-5">
        {{-- Way back to the collections: below the hero so the hero stays as short as /hadith's (owner 2026-12-09) --}}
        <nav class="mb-5 flex items-center gap-1.5 text-sm" aria-label="breadcrumb">
            <a href="{{ route('hadith.index') }}" class="press inline-flex items-center gap-1.5 rounded-full border border-line bg-card px-3.5 py-1.5 font-semibold text-brand hover:border-brand/40 hover:bg-brand-tint transition-colors">
                <x-ui.icon name="chevron" class="w-4 h-4 rotate-180 rtl:rotate-0" />{{ __('hadith.all_books') }}
            </a>
            <x-ui.icon name="chevron" class="w-3.5 h-3.5 text-muted rtl:rotate-180" />
            <span class="font-semibold text-ink truncate">{{ $name }}</span>
        </nav>

        {{-- Search results --}}
        <div x-show="searching || failed || message || results.length" x-cloak class="mb-8 hadith-results" aria-live="polite">
            <div class="flex items-center justify-between gap-3 mb-3">
                <p class="text-sm font-semibold text-ink">
                    <span x-show="searching">{{ __('hadith.search_loading') }}</span>
                    <span x-show="!searching && results.length" x-text="@js(__('hadith.search_results')).replace(':n', bnNum(total))"></span>
                    <span x-show="!searching && message" x-text="message"></span>
                    <span x-show="failed">{{ __('hadith.failed') }}</span>
                </p>
                <button type="button" @click="clear()" x-show="!searching" class="tap text-sm font-semibold text-brand hover:underline">{{ __('hadith.clear') }}</button>
            </div>
            <div x-show="searching" class="grid gap-3">
                @for ($i = 0; $i < 3; $i++)<div class="h-24 rounded-2xl bg-line/40 animate-pulse"></div>@endfor
            </div>
            <div class="grid gap-3">
                <template x-for="r in results" :key="r.n">
                    <a :href="url(r.c, r.n)" class="block rounded-2xl border border-line bg-card p-4 hover:border-brand/40 transition-colors">
                        <span class="text-xs font-bold text-brand" x-text="@js(__('hadith.hadith_n')).replace(':n', bnNum(r.n))"></span>
                        <p class="mt-1 text-sm text-ink leading-relaxed" x-html="r.html"></p>
                    </a>
                </template>
            </div>
            <p x-show="total > results.length" class="mt-3 text-xs text-muted" x-text="@js(__('hadith.search_first')).replace(':n', bnNum(results.length))"></p>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <h2 class="text-lg font-black text-ink">{{ __('hadith.chapters') }}</h2>
            @if (count($sections) > 6)
                <input x-model="q" type="search" placeholder="{{ __('hadith.filter_chapters') }}" aria-label="{{ __('hadith.filter_chapters') }}"
                       class="w-full sm:w-64 rounded-full bg-card border border-line px-4 py-2 text-sm text-ink outline-none focus:border-brand focus:ring-4 focus:ring-brand/15">
            @endif
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <template x-for="s in filtered()" :key="s.n">
                <a :href="url(s.n)" class="quran-card group">
                    <span class="hadith-dome"><svg aria-hidden="true"><use href="#hd-dome" width="100%" height="100%"/></svg><span x-text="bnNum(s.n)"></span></span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-bold text-ink" x-text="@js($en) ? s.en : s.bn"></span>
                        <span class="block text-xs text-muted leading-snug" x-show="!@js($en)" x-text="s.en"></span>
                        <span class="block text-xs text-muted tabular-nums" x-text="@js(__('hadith.hadith_n')).replace(':n', bnNum(s.lo) + (s.hi !== s.lo && s.n !== 0 ? '–' + bnNum(s.hi) : ''))"></span>
                    </span>
                    <x-ui.icon name="chevron" class="w-4 h-4 text-muted group-hover:text-brand rtl:rotate-180" />
                </a>
            </template>
            <p x-show="filtered().length === 0" class="col-span-full text-center text-muted py-10">{{ __('hadith.no_match') }}</p>
        </div>

        {{-- Plain links for search engines and readers without JavaScript --}}
        <noscript>
            <ul class="grid gap-2 sm:grid-cols-2">
                @foreach ($sections as $n => $s)
                    <li><a class="text-brand hover:underline" href="{{ route('hadith.chapter', [$book, $n]) }}">{{ bn($n) }}. {{ $en ? $s[1] : $s[0] }}</a></li>
                @endforeach
            </ul>
        </noscript>

        <p class="mt-10 text-center text-xs text-muted max-w-2xl mx-auto">{{ __('hadith.source') }}</p>
    </div>
</div>
</x-layout.public>
