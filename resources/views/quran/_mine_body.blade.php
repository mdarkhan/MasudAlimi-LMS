{{-- Bookmarks + hifz lists; shared by the student-panel and public versions of quran/mine. --}}
    {{-- Hifz --}}
    <section class="mt-6 first:mt-0 rounded-2xl border border-line bg-card p-5">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="font-bold text-ink">{{ __('quran.hifz') }}</h2>
            <span class="text-sm text-muted tabular-nums">{{ __('quran.hifz_total', ['n' => bn($memorized), 'p' => bn($percent)]) }} · {{ __('quran.surahs_done', ['n' => bn($doneSurahs)]) }}</span>
        </div>
        <div class="mt-3 h-3 rounded-full bg-line/60 overflow-hidden"><div class="h-full rounded-full bg-gradient-to-r from-emerald-400 to-emerald-600" style="width: {{ max($memorized > 0 ? 1 : 0, $percent) }}%"></div></div>
        @if (empty($hifz))
            <p class="text-sm text-muted mt-4">{{ __('quran.no_hifz') }}</p>
        @else
            <ul class="mt-4 grid gap-2 sm:grid-cols-2">
                @foreach (collect($hifz)->sortKeys() as $s => $n)
                    @php $p = round($n / $ayahs[$s] * 100); @endphp
                    <li class="flex items-stretch rounded-xl border border-line hover:border-brand/40 transition-colors">
                        <a href="{{ route('quran.show', $s) }}" class="block min-w-0 flex-1 px-3 py-2.5">
                            <div class="flex items-center justify-between gap-2 text-sm">
                                <span class="font-semibold text-ink truncate">{{ bn($s) }}. {{ $names[$s] }}</span>
                                <span class="text-xs text-muted tabular-nums shrink-0">{{ bn($n) }}/{{ bn($ayahs[$s]) }} @if ($p >= 100)✓@endif</span>
                            </div>
                            <div class="mt-1.5 h-1.5 rounded-full bg-line/60 overflow-hidden"><div class="h-full rounded-full {{ $p >= 100 ? 'bg-emerald-600' : 'bg-emerald-400' }}" style="width: {{ max(2, $p) }}%"></div></div>
                        </a>
                        {{-- Revision (owner 2026-12-11): opens the surah with only the memorised verses, hidden until tapped --}}
                        <a href="{{ route('quran.show', $s) }}?revise=1" class="shrink-0 flex items-center px-3 border-s border-line text-xs font-bold text-emerald-700 dark:text-emerald-400 hover:bg-emerald-500/10 rounded-e-xl">{{ __('quran.hifz_revise_link') }}</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- Bookmarks --}}
    <section class="mt-6 first:mt-0 rounded-2xl border border-line bg-card p-5">
        <h2 class="font-bold text-ink">{{ __('quran.bookmarks') }} <span class="text-muted font-normal text-sm">({{ bn($bookmarks->count()) }})</span></h2>
        @if ($bookmarks->isEmpty())
            <p class="text-sm text-muted mt-3">{{ __('quran.no_bookmarks') }}</p>
        @else
            <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                @foreach ($bookmarks as $b)
                    <li>
                        <a href="{{ route('quran.verse', [$b->surah, $b->ayah]) }}" class="flex items-center gap-3 rounded-xl border border-line px-3 py-2.5 hover:border-brand/40 transition-colors">
                            <svg class="w-4 h-4 text-gold-ink shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6.5 3.5h11a1 1 0 0 1 1 1v16l-6.5-4-6.5 4v-16a1 1 0 0 1 1-1Z"/></svg>
                            <span class="font-semibold text-ink">{{ $names[$b->surah] }}</span>
                            <span class="text-sm text-muted tabular-nums ms-auto">{{ bn($b->surah) }}:{{ bn($b->ayah) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
