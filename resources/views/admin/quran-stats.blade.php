@php
    $en = app()->getLocale() === 'en';
    // seconds → "১২ ঘণ্টা ৩০ মিনিট" / "12 h 30 min"
    $dur = function (int $s) use ($en) {
        $h = intdiv($s, 3600);
        $m = intdiv($s % 3600, 60);
        if ($h === 0 && $m === 0) {
            return $s > 0 ? __('quran_stats.under_minute') : bn(0);
        }
        return trim(($h ? bn($h).' '.__('quran_stats.h').' ' : '').($m ? bn($m).' '.__('quran_stats.m') : ''));
    };
    // Same, for the big tile figures: numbers large, units small, so "24 h 22 min" stays on one line.
    $durBig = function (int $s) use ($dur) {
        $h = intdiv($s, 3600);
        $m = intdiv($s % 3600, 60);
        if ($h === 0 && $m === 0) {
            return e($dur($s));
        }
        $u = fn ($t) => '<span class="qs-unit">'.e($t).'</span>';
        return trim(($h ? e(bn($h)).$u(__('quran_stats.h')).' ' : '').($m ? e(bn($m)).$u(__('quran_stats.m')) : ''));
    };
    $bnMonths = [1 => 'জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
    $day = fn ($d) => $en ? $d->format('j M Y') : bn($d->format('j')).' '.$bnMonths[$d->month].' '.bn($d->format('Y'));
    $names = \App\Support\QuranMeta::BN_NAMES;
    $days = $report['days'];
    $maxListen = max(1, $days->max('listen_s'));
    $maxRead = max(1, $days->max('read_s'));
    $maxVisitors = max(1, $days->max('visitors'));
    $maxSurah = max(1, $report['surahs']->max(fn ($r) => $r->read_s + $r->listen_s));
    $presets = ['7' => __('quran_stats.last_7'), '30' => __('quran_stats.last_30'), '90' => __('quran_stats.last_90'), 'month' => __('quran_stats.this_month'), 'all' => __('quran_stats.all_time')];
    $tiles = [
        ['label' => __('quran_stats.visitors'), 'value' => e(bn($report['visitors'])), 'sub' => __('quran_stats.signed_in_sub', ['n' => bn($report['signed_in'])]), 'icon' => 'students', 'tone' => 'sky'],
        ['label' => __('quran_stats.listen_time'), 'value' => $durBig($report['listen_seconds']), 'sub' => __('quran_stats.listeners_sub', ['n' => bn($report['listeners'])]), 'icon' => 'volume', 'tone' => 'emerald'],
        ['label' => __('quran_stats.read_time'), 'value' => $durBig($report['read_seconds']), 'sub' => __('quran_stats.read_sub'), 'icon' => 'quran', 'tone' => 'amber'],
        ['label' => __('quran_stats.avg_per_visitor'), 'value' => $durBig($report['visitors'] ? intdiv($report['read_seconds'], $report['visitors']) : 0), 'sub' => __('quran_stats.avg_sub'), 'icon' => 'clock', 'tone' => 'violet'],
    ];
@endphp

<x-layout.admin :title="__('quran_stats.heading')" :heading="__('quran_stats.heading')">
    <p class="text-sm text-muted mb-5 max-w-3xl">{{ __('quran_stats.intro') }}</p>

    {{-- Period: quick choices + any from/to --}}
    <div class="flex flex-wrap items-end justify-between gap-3 mb-5">
        <div class="segmented flex-wrap">
            @foreach ($presets as $key => $label)
                <a href="{{ route('admin.quran-stats.index', ['range' => $key]) }}" class="segmented-item px-3!" @if ($preset === (string) $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </div>
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <label class="text-xs text-muted">{{ __('quran_stats.from') }}
                <input type="date" name="from" required value="{{ $from->toDateString() }}" max="{{ $today->toDateString() }}" class="mt-1 block rounded-xl bg-surface-raised border border-line px-3 py-2 text-sm text-ink">
            </label>
            <label class="text-xs text-muted">{{ __('quran_stats.to') }}
                <input type="date" name="to" required value="{{ $to->toDateString() }}" max="{{ $today->toDateString() }}" class="mt-1 block rounded-xl bg-surface-raised border border-line px-3 py-2 text-sm text-ink">
            </label>
            <x-ui.button type="submit" size="sm">{{ __('quran_stats.show') }}</x-ui.button>
        </form>
    </div>

    <p class="text-xs text-muted mb-3">{{ __('quran_stats.period', ['from' => $day($from), 'to' => $day($to)]) }}
        @if ($allTime->since) · {{ __('quran_stats.since', ['date' => $day(\Carbon\CarbonImmutable::parse($allTime->since)), 'listen' => $dur((int) $allTime->listen_s), 'visitors' => bn((int) $allTime->visitors)]) }} @endif
    </p>

    {{-- Totals --}}
    {{-- glossy 3D tiles: label + glass icon on top, the figure large, a short note at the foot --}}
    <div class="grid gap-4 grid-cols-1 min-[480px]:grid-cols-2 xl:grid-cols-4 mb-7">
        @foreach ($tiles as $t)
            <div class="qs-tile qs-tile--{{ $t['tone'] }}">
                <x-ui.icon :name="$t['icon']" class="qs-tile-ghost" />
                <div class="relative flex items-start justify-between gap-3">
                    <p class="qs-tile-label">{{ $t['label'] }}</p>
                    <span class="qs-tile-icon"><x-ui.icon :name="$t['icon']" class="w-5 h-5" /></span>
                </div>
                <p class="qs-tile-value">{!! $t['value'] !!}</p>
                <p class="qs-tile-sub">{{ $t['sub'] }}</p>
            </div>
        @endforeach
    </div>

    @if ($report['visitors'] === 0)
        <x-ui.card><x-ui.empty :title="__('quran_stats.nothing_yet')" /></x-ui.card>
    @else
        {{-- Day by day --}}
        <div class="grid gap-4 lg:grid-cols-2 mb-6">
            @foreach ([['listen_s', __('quran_stats.daily_listen'), $maxListen, 'emerald', true], ['visitors', __('quran_stats.daily_visitors'), $maxVisitors, 'sky', false]] as [$field, $title, $max, $tone, $isTime])
                <div class="qs-panel">
                    <div class="flex items-baseline justify-between gap-3 mb-4">
                        <h2 class="font-bold text-ink">{{ $title }}</h2>
                        <span class="text-xs text-muted tabular-nums">{{ __('quran_stats.peak') }}: {{ $isTime ? $dur($max) : bn($max) }}</span>
                    </div>
                    <div class="qs-plot qs-plot--{{ $tone }}" role="img" aria-label="{{ $title }}">
                        @foreach ($days as $d)
                            @php $v = $d->{$field}; @endphp
                            <span class="group relative flex-1 min-w-[3px] h-full flex items-end">
                                <span class="qs-bar {{ $v > 0 ? '' : 'is-empty' }}" style="height: {{ max($v > 0 ? 4 : 2, round($v / $max * 100)) }}%"></span>
                                <span class="pointer-events-none absolute bottom-full left-1/2 -translate-x-1/2 mb-1 hidden group-hover:block whitespace-nowrap rounded-lg bg-ink text-surface text-[11px] px-2 py-1 z-10">
                                    {{ $day($d->date) }}: {{ $isTime ? $dur($v) : bn($v) }}
                                </span>
                            </span>
                        @endforeach
                    </div>
                    <div class="mt-3 flex justify-between text-[11px] text-muted tabular-nums">
                        <span>{{ $day($days->first()->date) }}</span><span>{{ $day($days->last()->date) }}</span>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            {{-- Most read / listened surahs --}}
            <div class="qs-panel">
                <h2 class="font-bold text-ink mb-3">{{ __('quran_stats.top_surahs') }}</h2>
                <ul class="space-y-2.5">
                    @foreach ($report['surahs'] as $s)
                        @php $total = $s->read_s + $s->listen_s; @endphp
                        <li>
                            <div class="flex items-center justify-between gap-3 text-sm">
                                <span class="font-semibold text-ink truncate">{{ bn($s->surah) }}. {{ $names[$s->surah] ?? '' }}</span>
                                <span class="text-xs text-muted tabular-nums shrink-0">{{ __('quran_stats.listen_short') }} {{ $dur((int) $s->listen_s) }} · {{ __('quran_stats.read_short') }} {{ $dur((int) $s->read_s) }}</span>
                            </div>
                            <div class="qs-track mt-1.5">
                                <span class="qs-fill qs-fill--emerald" style="width: {{ round($s->listen_s / $maxSurah * 100, 1) }}%"></span>
                                <span class="qs-fill qs-fill--amber" style="width: {{ round($s->read_s / $maxSurah * 100, 1) }}%"></span>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-3 flex items-center gap-3 text-[11px] text-muted">
                    <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-emerald-500"></span>{{ __('quran_stats.listen_short') }}</span>
                    <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-amber-400"></span>{{ __('quran_stats.read_short') }}</span>
                </p>
            </div>

            {{-- Signed-in people who spent the most time (guests are only counted, never named) --}}
            <div class="qs-panel p-0! overflow-hidden">
                <div class="p-5 pb-3">
                    <h2 class="font-bold text-ink">{{ __('quran_stats.top_people') }}</h2>
                    <p class="text-xs text-muted mt-0.5">{{ __('quran_stats.top_people_hint') }}</p>
                </div>
                @if ($report['people']->isEmpty())
                    <p class="px-5 pb-5 text-sm text-muted">{{ __('quran_stats.no_people') }}</p>
                @else
                    <ul class="divide-y divide-line">
                        @foreach ($report['people'] as $p)
                            <li class="flex items-center gap-3 px-5 py-2.5 text-sm">
                                <span class="qs-avatar">{{ $p->roll ? bn($p->roll) : '—' }}</span>
                                <span class="flex-1 min-w-0 truncate font-semibold text-ink">{{ \App\Models\User::localisedName($p->name, $p->name_en) }}</span>
                                <span class="text-xs text-muted tabular-nums text-end">{{ __('quran_stats.listen_short') }} {{ $dur((int) $p->listen_s) }}<br>{{ __('quran_stats.read_short') }} {{ $dur((int) $p->read_s) }} · {{ __('quran_stats.days', ['n' => bn($p->days)]) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    @endif
</x-layout.admin>
