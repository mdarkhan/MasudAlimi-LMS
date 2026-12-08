@php
    $en = app()->getLocale() === 'en';
    $bnMonths = [1 => 'জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
    $bnShort = [1 => 'জানু', 'ফেব্রু', 'মার্চ', 'এপ্রি', 'মে', 'জুন', 'জুলা', 'আগ', 'সেপ্টে', 'অক্টো', 'নভে', 'ডিসে'];
    $day = fn ($d) => $en ? $d->format('j M Y') : bn($d->format('j')).' '.$bnMonths[$d->month].' '.bn($d->format('Y'));
    $mon = fn ($d) => $en ? $d->format('M') : $bnShort[$d->month];
    $r = $report;
    $presets = ['7' => __('site_stats.last_7'), '30' => __('site_stats.last_30'), '90' => __('site_stats.last_90'), 'month' => __('site_stats.this_month'), 'year' => __('site_stats.last_year'), 'all' => __('site_stats.all_time')];
    $tiles = [
        ['label' => __('site_stats.active_in_period'), 'value' => bn($r['active_in_period']), 'sub' => __('site_stats.active_sub', ['n' => bn($r['active_students'])]), 'icon' => 'students', 'tone' => 'emerald'],
        ['label' => __('site_stats.new_in_period'), 'value' => bn($r['new_in_period']), 'sub' => __('site_stats.new_sub'), 'icon' => 'user-plus', 'tone' => 'sky'],
        ['label' => __('site_stats.attempts'), 'value' => bn($r['attempts_in_period']), 'sub' => __('site_stats.attempts_sub'), 'icon' => 'exam', 'tone' => 'amber'],
        ['label' => __('site_stats.participation'), 'value' => $r['avg_participation'] === null ? '—' : bn($r['avg_participation']).'%', 'sub' => __('site_stats.participation_sub'), 'icon' => 'results', 'tone' => 'violet'],
    ];
    $maxMonth = max(1, $r['months']->max(fn ($m) => max($m->active, $m->new, $m->takers)));
    $maxCourse = max(1, $r['courses']->max('active'));
@endphp

<x-layout.admin :title="__('site_stats.heading')" :heading="__('site_stats.heading')">
    <p class="text-sm text-muted mb-5 max-w-3xl">{{ __('site_stats.intro') }}</p>

    <div class="flex flex-wrap items-end justify-between gap-3 mb-5">
        <div class="segmented flex-wrap">
            @foreach ($presets as $key => $label)
                <a href="{{ route('admin.stats.index', ['range' => $key]) }}" class="segmented-item px-3!" @if ($preset === (string) $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </div>
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <label class="text-xs text-muted">{{ __('site_stats.from') }}
                <input type="date" name="from" required value="{{ $from->toDateString() }}" max="{{ $today->toDateString() }}" class="mt-1 block rounded-xl bg-surface-raised border border-line px-3 py-2 text-sm text-ink">
            </label>
            <label class="text-xs text-muted">{{ __('site_stats.to') }}
                <input type="date" name="to" required value="{{ $to->toDateString() }}" max="{{ $today->toDateString() }}" class="mt-1 block rounded-xl bg-surface-raised border border-line px-3 py-2 text-sm text-ink">
            </label>
            <x-ui.button type="submit" size="sm">{{ __('site_stats.show') }}</x-ui.button>
        </form>
    </div>

    <p class="text-xs text-muted mb-3">{{ __('site_stats.period', ['from' => $day($from), 'to' => $day($to)]) }} · {{ __('site_stats.logged_in_30', ['n' => bn($r['logged_in_30'])]) }}</p>

    <div class="grid gap-4 grid-cols-1 min-[480px]:grid-cols-2 xl:grid-cols-4 mb-7">
        @foreach ($tiles as $t)
            <div class="qs-tile qs-tile--{{ $t['tone'] }}">
                <x-ui.icon :name="$t['icon']" class="qs-tile-ghost" />
                <div class="relative flex items-start justify-between gap-3">
                    <p class="qs-tile-label">{{ $t['label'] }}</p>
                    <span class="qs-tile-icon"><x-ui.icon :name="$t['icon']" class="w-5 h-5" /></span>
                </div>
                <p class="qs-tile-value">{{ $t['value'] }}</p>
                <p class="qs-tile-sub">{{ $t['sub'] }}</p>
            </div>
        @endforeach
    </div>

    {{-- Month by month: active / new / exam takers --}}
    <div class="qs-panel mb-6">
        <div class="flex flex-wrap items-baseline justify-between gap-3 mb-4">
            <h2 class="font-bold text-ink">{{ __('site_stats.monthly') }}</h2>
            <p class="flex flex-wrap items-center gap-3 text-xs text-muted">
                <span class="inline-flex items-center gap-1"><span class="qs-dot bg-emerald-500"></span>{{ __('site_stats.monthly_active') }}</span>
                <span class="inline-flex items-center gap-1"><span class="qs-dot bg-sky-500"></span>{{ __('site_stats.monthly_new') }}</span>
                <span class="inline-flex items-center gap-1"><span class="qs-dot bg-amber-500"></span>{{ __('site_stats.monthly_takers') }}</span>
            </p>
        </div>
        <div class="qs-plot gap-2! sm:gap-3!" role="img" aria-label="{{ __('site_stats.monthly') }}">
            @foreach ($r['months'] as $m)
                <div class="group relative flex-1 h-full flex items-end gap-[2px]">
                    @foreach ([['active', ''], ['new', 'qs-bar--sky'], ['takers', 'qs-bar--amber']] as [$field, $cls])
                        @php $v = $m->{$field}; @endphp
                        <span class="qs-bar {{ $cls }} {{ $v > 0 ? '' : 'is-empty' }}" style="height: {{ max($v > 0 ? 4 : 2, round($v / $maxMonth * 100)) }}%"></span>
                    @endforeach
                    <span class="pointer-events-none absolute bottom-full left-1/2 -translate-x-1/2 mb-1 hidden group-hover:block whitespace-nowrap rounded-lg bg-ink text-surface text-[11px] px-2 py-1 z-10">
                        {{ $mon($m->month) }} {{ bn($m->month->format('Y')) }}: {{ __('site_stats.monthly_active') }} {{ bn($m->active) }} · {{ __('site_stats.monthly_new') }} {{ bn($m->new) }} · {{ __('site_stats.monthly_takers') }} {{ bn($m->takers) }}
                    </span>
                </div>
            @endforeach
        </div>
        <div class="mt-2 flex gap-2 sm:gap-3 text-[10px] sm:text-[11px] text-muted text-center">
            @foreach ($r['months'] as $m)<span class="flex-1 truncate">{{ $mon($m->month) }}</span>@endforeach
        </div>
        <p class="text-[11px] text-muted mt-3">{{ __('site_stats.import_note') }}</p>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        {{-- Per course --}}
        <div class="qs-panel">
            <h2 class="font-bold text-ink mb-3">{{ __('site_stats.courses') }}</h2>
            @if ($r['courses']->isEmpty())
                <p class="text-sm text-muted">{{ __('site_stats.nothing') }}</p>
            @else
                <ul class="space-y-3">
                    @foreach ($r['courses'] as $c)
                        <li>
                            <div class="flex items-center justify-between gap-3 text-sm">
                                <span class="font-semibold text-ink truncate">{{ $c->title }}</span>
                                <span class="text-xs text-muted tabular-nums shrink-0">{{ __('site_stats.active') }} {{ bn($c->active) }} · {{ __('site_stats.enrolled') }} {{ bn($c->enrolled) }} · {{ __('site_stats.exams') }} {{ bn($c->exams) }}</span>
                            </div>
                            <div class="qs-track mt-1.5"><span class="qs-fill qs-fill--emerald" style="width: {{ round($c->active / $maxCourse * 100, 1) }}%"></span></div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        {{-- Exam participation --}}
        <div class="qs-panel">
            <h2 class="font-bold text-ink">{{ __('site_stats.exam_participation') }}</h2>
            <p class="text-xs text-muted mt-0.5 mb-3">{{ __('site_stats.exam_participation_hint') }}</p>
            @if ($r['exams']->isEmpty())
                <p class="text-sm text-muted">{{ __('site_stats.nothing') }}</p>
            @else
                <ul class="space-y-3 max-h-[28rem] overflow-y-auto pe-1">
                    @foreach ($r['exams'] as $e)
                        <li>
                            <div class="flex items-center justify-between gap-3 text-sm">
                                <span class="font-semibold text-ink truncate">{{ $e->title }}</span>
                                <span class="text-xs text-muted tabular-nums shrink-0">{{ __('site_stats.participants', ['n' => bn($e->participants), 'of' => bn($e->eligible)]) }} · <b class="text-ink">{{ bn($e->rate) }}%</b></span>
                            </div>
                            <div class="qs-track mt-1.5"><span class="qs-fill qs-fill--amber" style="width: {{ $e->rate }}%"></span></div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</x-layout.admin>
