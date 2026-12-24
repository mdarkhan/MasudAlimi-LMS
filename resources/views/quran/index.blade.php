@php $cfg = ['names' => $names, 'meanings' => $meanings, 'usageUrl' => route('quran.usage'), 'url' => route('quran.show', '__N__')]; @endphp
@include('quran._font')

<x-layout.public :title="__('quran.title')" :description="__('quran.intro')" :canonical="route('quran.index')">
    @include('quran._symbols')
    @include('quran._marks')
    <div x-data="quranIndex(@js($cfg))" class="pb-16 quran-accent-{{ $accent }}">
        {{-- Hero --}}
        {{-- Same night header as /hadith (owner 2026-12-09), with the open mushaf on a rehal (Pixabay, free licence) --}}
        <x-hadith.hero image="images/quran/quran-rehal.webp" art="quran-night-art">
            <p class="quran-ar hadith-night-ar text-4xl sm:text-5xl leading-[1.9] pb-1 lg:text-left" lang="ar" dir="rtl">ٱلْقُرْءَانُ ٱلْكَرِيمُ</p>
            <h1 class="hadith-night-title mt-1 text-2xl sm:text-3xl font-black">{{ __('quran.title') }}</h1>
            <p class="hadith-night-sub mt-2 text-sm sm:text-base max-w-xl mx-auto lg:mx-0">{{ __('quran.intro') }}</p>
            <div class="relative mt-5 max-w-lg mx-auto lg:mx-0">
                <x-ui.icon name="search" class="w-5 h-5 absolute start-4 top-1/2 -translate-y-1/2 text-muted" />
                <input x-model="q" type="search" placeholder="{{ __('quran.search') }}" aria-label="{{ __('quran.search') }}"
                       class="w-full rounded-full bg-card border border-line ps-12 pe-5 py-3.5 text-base text-ink shadow-(--shadow-soft) outline-none focus:border-brand focus:ring-4 focus:ring-brand/15">
            </div>
        </x-hadith.hero>

        <div class="max-w-6xl mx-auto px-4 sm:px-6 mt-6">
            @if (auth()->check() && \App\Support\Features::on('quran_bookmarks'))
                <a href="{{ route('quran.mine') }}" class="mb-4 inline-flex items-center gap-2 rounded-full border border-line bg-card px-4 py-2 text-sm font-semibold text-ink hover:border-brand/40 transition-colors">
                    <svg class="w-4 h-4 text-gold-ink" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6.5 3.5h11a1 1 0 0 1 1 1v16l-6.5-4-6.5 4v-16a1 1 0 0 1 1-1Z"/></svg>
                    {{ __('quran.open_mine') }}
                </a>
            @endif
            @if (\App\Support\Features::on('games'))
                <a href="{{ route('games.show', 'ayah') }}" class="mb-4 ms-1 inline-flex items-center gap-2 rounded-full border border-line bg-card px-4 py-2 text-sm font-semibold text-ink hover:border-brand/40 transition-colors">
                    <x-ui.icon name="game" class="w-4 h-4 text-brand" />
                    {{ __('games.ayah') }} — {{ __('games.play') }}
                </a>
            @endif
            {{-- Continue reading: where this browser stopped last time (kept in the reader's own browser only) --}}
            <template x-if="last && surahs.length">
                <div class="mb-6">
                    <h2 class="text-xs font-extrabold tracking-wider uppercase text-muted mb-2">{{ __('quran.continue_reading') }}</h2>
                    <a :href="url(last.s, last.a)" class="quran-card quran-continue group">
                        <span class="quran-continue-ar quran-ar quran-gold text-brand" lang="ar" dir="rtl" x-text="surahs[last.s - 1].ar.replace('سُورَةُ ', '')"></span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-bold text-ink truncate" x-text="@js(__('quran.surah_n')).replace(':n', name(surahs[last.s - 1]))"></span>
                            <span class="block text-xs text-muted truncate" x-text="meaning(surahs[last.s - 1])"></span>
                        </span>
                        <span class="shrink-0 inline-flex items-center gap-1 text-sm font-bold text-brand quran-gold-text">
                            <span x-text="@js(__('quran.verse_n')).replace(':n', bnNum(last.a))"></span>
                            <x-ui.icon name="chevron" class="w-4 h-4 rtl:rotate-180" />
                        </span>
                    </a>
                </div>
            </template>

            <div class="flex items-center justify-between gap-3 mb-4">
                <div class="segmented" role="tablist">
                    <button type="button" role="tab" class="segmented-item px-4! text-sm!" :aria-current="tab === 'surah'" :aria-selected="tab === 'surah'" @click="tab = 'surah'">{{ __('quran.tab_surah') }}</button>
                    <button type="button" role="tab" class="segmented-item px-4! text-sm!" :aria-current="tab === 'juz'" :aria-selected="tab === 'juz'" @click="tab = 'juz'">{{ __('quran.tab_juz') }}</button>
                </div>
            </div>

            <template x-if="loading">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @for ($i = 0; $i < 9; $i++)<div class="h-[76px] rounded-2xl bg-line/40 animate-pulse"></div>@endfor
                </div>
            </template>
            <template x-if="failed">
                <div class="text-center py-12">
                    <p class="text-muted">{{ __('quran.failed') }}</p>
                    <button type="button" @click="load()" class="mt-3 press rounded-full bg-brand text-brand-ink px-5 py-2 text-sm font-bold">{{ __('quran.retry') }}</button>
                </div>
            </template>

            {{-- Surahs --}}
            <div x-show="!loading && !failed && tab === 'surah'" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <template x-for="s in filtered()" :key="s.n">
                    <a :href="url(s.n)" class="quran-card group">
                        <span class="quran-num"><svg aria-hidden="true"><use href="#am-rosette-plain" width="100%" height="100%"/></svg><span :class="s.n >= 100 && 'is-3'" x-text="bnNum(s.n)"></span></span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-bold text-ink truncate" x-text="name(s)"></span>
                            <span class="flex items-center gap-1.5 text-xs text-muted min-w-0">
                                <svg class="size-[1.15rem] shrink-0" aria-hidden="true"><use :href="s.type === 'Meccan' ? '#ic-kaaba' : '#ic-madina'"/></svg>
                                <span class="truncate" x-text="(s.type === 'Meccan' ? @js(__('quran.meccan')) : @js(__('quran.medinan'))) + ' · ' + @js(__('quran.ayahs')).replace(':n', bnNum(s.ayahs))"></span>
                            </span>
                            <span class="block text-xs text-muted truncate" x-text="meaning(s)"></span>
                        </span>
                        {{-- the Arabic name alone, centred, with room above and below for its marks --}}
                        <span class="quran-card-ar">
                            <span class="quran-ar" lang="ar" dir="rtl" x-text="s.ar.replace('سُورَةُ ', '')"></span>
                        </span>
                    </a>
                </template>
                <p x-show="filtered().length === 0" class="col-span-full text-center text-muted py-10">{{ __('quran.no_match') }}</p>
            </div>

            {{-- Juz (30 parts) --}}
            <div x-show="!loading && !failed && tab === 'juz'" x-cloak class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <template x-for="(j, i) in juzs" :key="i">
                    <a :href="url(j.surah, j.ayah)" class="quran-card group">
                        <span class="quran-num"><svg aria-hidden="true"><use href="#am-rosette-plain" width="100%" height="100%"/></svg><span x-text="bnNum(i + 1)"></span></span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-bold text-ink" x-text="@js(__('quran.juz')).replace(':n', bnNum(i + 1))"></span>
                            <span class="block text-xs text-muted truncate" x-text="juzStart(j) ? @js(__('quran.starts_at')).replace(':surah', juzStart(j).name).replace(':ayah', bnNum(j.ayah)) : ''"></span>
                        </span>
                        <x-ui.icon name="chevron" class="w-4 h-4 text-muted group-hover:text-brand rtl:rotate-180" />
                    </a>
                </template>
            </div>

            <p class="mt-10 text-center text-xs text-muted">{{ str_replace([':translators', ':reciter'], ['মুহিউদ্দীন খান, জহুরুল হক, Saheeh International', 'Alafasy, Sudais, Husary …'], __('quran.source')) }}</p>
        </div>
    </div>
</x-layout.public>
