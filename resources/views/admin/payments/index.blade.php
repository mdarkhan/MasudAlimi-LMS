{{-- Payment ledger (owner 2026-12-21): course-fee payments — totals, money in over time, per course / account / app,
     and every line. Only APPROVED lines count as received; pending ones are "unverified". --}}
@php
    $r = $report;
    $taka = fn ($n) => '৳ '.bn(number_format((int) $n));
    $q = fn (array $extra) => route('admin.payments.index', array_filter(array_merge([
        'from' => $f['preset'] ? null : $f['from']->toDateString(), 'to' => $f['preset'] ? null : $f['to']->toDateString(),
        'range' => $f['preset'], 'course' => $f['course'], 'account' => $f['account'], 'method' => $f['method'], 'source' => $f['source'], 'status' => $f['status'],
    ], $extra), fn ($v) => $v !== null && $v !== ''));
    $presets = ['7' => __('site_stats.last_7'), '30' => __('site_stats.last_30'), '90' => __('site_stats.last_90'), 'month' => __('site_stats.this_month'), 'year' => __('site_stats.last_year'), 'all' => __('site_stats.all_time')];
    $tiles = [
        ['label' => __('payments.tile_received'), 'value' => $taka($r['received']), 'sub' => __('payments.tile_received_sub', ['n' => bn($r['received_count'])]), 'icon' => 'points', 'tone' => 'emerald'],
        ['label' => __('payments.tile_unverified'), 'value' => $taka($r['unverified']), 'sub' => __('payments.tile_unverified_sub', ['n' => bn($r['unverified_count'])]), 'icon' => 'clock', 'tone' => 'amber'],
        ['label' => __('payments.tile_scholarship'), 'value' => bn($r['scholarships']), 'sub' => __('payments.tile_scholarship_sub', ['amount' => $taka($r['waived'])]), 'icon' => 'user-plus', 'tone' => 'sky'],
        ['label' => __('payments.tile_flags'), 'value' => bn($r['underpaid'] + $dupTrx->count()), 'sub' => __('payments.tile_flags_sub', ['under' => bn($r['underpaid']), 'dup' => bn($dupTrx->count())]), 'icon' => 'flag', 'tone' => 'violet'],
    ];
    $axis = \App\Support\ChartAxis::count(collect($r['series'])->max('amount') ?? 0, __('payments.unit_taka'));
    $monthly = ($r['series'][0]['monthly'] ?? false);
@endphp
<x-layout.admin :title="__('payments.ledger_title')" :heading="__('payments.ledger_title')">
    <p class="text-sm text-muted mb-5 max-w-3xl">{{ __('payments.ledger_intro') }}</p>

    {{-- Period --}}
    <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
        <div class="segmented flex-wrap">
            @foreach ($presets as $key => $label)
                <a href="{{ $q(['range' => $key, 'from' => null, 'to' => null]) }}" class="segmented-item px-3!" @if ($f['preset'] === (string) $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </div>
        <form method="GET" class="flex flex-wrap items-end gap-2">
            @foreach (['course', 'account', 'method', 'source', 'status'] as $keep)
                @if ($f[$keep])<input type="hidden" name="{{ $keep }}" value="{{ $f[$keep] }}">@endif
            @endforeach
            <label class="text-xs text-muted">{{ __('site_stats.from') }}
                <input type="date" name="from" required value="{{ $f['from']->toDateString() }}" max="{{ $today->toDateString() }}" class="mt-1 block rounded-xl bg-surface-raised border border-line px-3 py-2 text-sm text-ink">
            </label>
            <label class="text-xs text-muted">{{ __('site_stats.to') }}
                <input type="date" name="to" required value="{{ $f['to']->toDateString() }}" max="{{ $today->toDateString() }}" class="mt-1 block rounded-xl bg-surface-raised border border-line px-3 py-2 text-sm text-ink">
            </label>
            <x-ui.button type="submit" size="sm">{{ __('site_stats.show') }}</x-ui.button>
        </form>
    </div>

    {{-- Filters --}}
    <form method="GET" class="flex flex-wrap items-end gap-3 mb-5">
        @if ($f['preset'])<input type="hidden" name="range" value="{{ $f['preset'] }}">@else
            <input type="hidden" name="from" value="{{ $f['from']->toDateString() }}"><input type="hidden" name="to" value="{{ $f['to']->toDateString() }}">@endif
        <input type="hidden" name="status" value="{{ $f['status'] }}">
        <x-ui.field :label="__('enrollment.course')" name="course">
            <x-ui.select name="course" onchange="this.form.submit()">
                <option value="">{{ __('enrollment.all_courses') }}</option>
                @foreach ($courses as $c)<option value="{{ $c->id }}" @selected($f['course'] === $c->id)>{{ $c->title }}</option>@endforeach
            </x-ui.select>
        </x-ui.field>
        <x-ui.field :label="__('payments.account')" name="account">
            <x-ui.select name="account" onchange="this.form.submit()">
                <option value="">{{ __('payments.all') }}</option>
                @foreach ($accounts as $a)<option value="{{ $a->id }}" @selected($f['account'] === $a->id)>{{ $a->label }}</option>@endforeach
            </x-ui.select>
        </x-ui.field>
        <x-ui.field :label="__('registration.method')" name="method">
            <x-ui.select name="method" onchange="this.form.submit()">
                <option value="">{{ __('payments.all') }}</option>
                @foreach (\App\Models\CourseEnrollmentRequest::PAYMENT_METHODS as $m)<option value="{{ $m }}" @selected($f['method'] === $m)>{{ __('registration.method_'.$m) }}</option>@endforeach
            </x-ui.select>
        </x-ui.field>
        <x-ui.field :label="__('payments.source')" name="source">
            <x-ui.select name="source" onchange="this.form.submit()">
                <option value="">{{ __('payments.all') }}</option>
                @foreach (\App\Services\Courses\PaymentLedgerService::SOURCES as $src)<option value="{{ $src }}" @selected($f['source'] === $src)>{{ __('payments.source_'.$src) }}</option>@endforeach
            </x-ui.select>
        </x-ui.field>
        <x-ui.button :href="route('admin.payments.export', request()->query())" variant="secondary" size="sm" class="ml-auto">
            <x-ui.icon name="download" class="w-4 h-4" /> {{ __('enrollment.export_csv') }}
        </x-ui.button>
    </form>

    <p class="text-xs text-muted mb-3">{{ __('site_stats.period', ['from' => date_label($f['from']), 'to' => date_label($f['to'])]) }}</p>

    <div class="grid gap-4 grid-cols-1 min-[480px]:grid-cols-2 xl:grid-cols-4 mb-7">
        @foreach ($tiles as $t)
            <div class="qs-tile qs-tile--{{ $t['tone'] }}">
                <x-ui.icon :name="$t['icon']" class="qs-tile-ghost" />
                <div class="relative flex items-start justify-between gap-3">
                    <p class="qs-tile-label">{{ $t['label'] }}</p>
                    <span class="qs-tile-icon"><x-ui.icon :name="$t['icon']" class="w-5 h-5" /></span>
                </div>
                <p class="qs-tile-value tabular-nums">{{ $t['value'] }}</p>
                <p class="qs-tile-sub">{{ $t['sub'] }}</p>
            </div>
        @endforeach
    </div>

    {{-- Money in over time --}}
    <div class="qs-panel mb-6">
        <div class="flex flex-wrap items-baseline justify-between gap-3 mb-4">
            <h2 class="font-bold text-ink">{{ $monthly ? __('payments.chart_monthly') : __('payments.chart_daily') }}</h2>
            <p class="text-xs text-muted">{{ __('payments.chart_note') }}</p>
        </div>
        <x-ui.bar-chart :axis="$axis" :label="$monthly ? __('payments.chart_monthly') : __('payments.chart_daily')"
                        :labels="collect($r['series'])->map(fn ($b) => bn($b['date']->format($monthly ? 'm/y' : 'd/m')))->all()">
            @foreach ($r['series'] as $b)
                <div class="bc-slot">
                    <span class="bc-bar" style="height: {{ $axis->height($b['amount']) }}%"></span>
                    <span class="bc-tip">{{ $monthly ? bn($b['date']->format('m/Y')) : date_label($b['date']) }}: {{ $taka($b['amount']) }} · {{ __('payments.payments_n', ['n' => bn($b['count'])]) }}</span>
                </div>
            @endforeach
        </x-ui.bar-chart>
    </div>

    {{-- Breakdowns --}}
    <div class="grid gap-4 lg:grid-cols-3 mb-7">
        @foreach ([['by_course', __('payments.by_course')], ['by_account', __('payments.by_account')], ['by_method', __('payments.by_method')]] as [$key, $title])
            @php $max = max(1, $r[$key]->max('amount') ?? 0); @endphp
            <div class="qs-panel">
                <h2 class="font-bold text-ink mb-3">{{ $title }}</h2>
                @forelse ($r[$key] as $row)
                    <div class="mb-3 last:mb-0">
                        <div class="flex items-center justify-between gap-3 text-sm">
                            <span class="min-w-0 truncate">
                                @if ($key === 'by_method')<x-payment.badge :kind="$row['label']" size="sm" :label="__('registration.method_'.$row['label'])" />@else{{ $row['label'] }}@endif
                            </span>
                            <span class="shrink-0 font-bold tabular-nums">{{ $taka($row['amount']) }} <span class="text-xs font-normal text-muted">· {{ bn($row['count']) }}</span></span>
                        </div>
                        <div class="qs-track mt-1.5"><span class="qs-fill qs-fill--emerald" style="width: {{ round($row['amount'] / $max * 100, 1) }}%"></span></div>
                    </div>
                @empty
                    <p class="text-sm text-muted">{{ __('payments.nothing') }}</p>
                @endforelse
            </div>
        @endforeach
    </div>

    {{-- Ledger --}}
    <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
        <h2 class="font-bold text-ink text-lg">{{ __('payments.ledger_lines') }}</h2>
        <nav class="segmented flex-wrap">
            @foreach (\App\Services\Courses\PaymentLedgerService::STATUSES as $s)
                <a href="{{ $q(['status' => $s]) }}" class="segmented-item" aria-current="{{ $f['status'] === $s ? 'true' : 'false' }}">{{ __('payments.status_'.$s) }}</a>
            @endforeach
        </nav>
    </div>

    @if ($rows->isEmpty())
        <x-ui.card><x-ui.empty :title="__('payments.nothing')" /></x-ui.card>
    @else
        <x-ui.table>
            <x-slot:head>
                <th class="px-3 py-3">{{ __('registration.paid_on') }}</th>
                <th class="px-3 py-3">{{ __('enrollment.student') }}</th>
                <th class="px-3 py-3">{{ __('enrollment.course') }}</th>
                <th class="px-3 py-3">{{ __('payments.channel') }}</th>
                <th class="px-3 py-3">{{ __('payments.ref_col') }}</th>
                <th class="px-3 py-3 text-right">{{ __('registration.amount') }}</th>
                <th class="px-3 py-3">{{ __('ui.status') }}</th>
            </x-slot:head>
            @foreach ($rows as $l)
                <tr class="border-t border-line align-top">
                    <td class="px-3 py-3 whitespace-nowrap tabular-nums text-sm">{{ date_label(\Carbon\CarbonImmutable::parse($l->ledger_day)) }}
                        <span class="block text-xs text-muted font-mono" dir="ltr">{{ $l->receiptNo() }}</span></td>
                    <td class="px-3 py-3 text-sm">{{ $l->student?->display_name }}
                        <span class="block text-xs text-muted tabular-nums">{{ __('registration.roll') }} {{ bn($l->student?->roll) }}</span></td>
                    <td class="px-3 py-3 text-sm">{{ $l->course?->title }}</td>
                    <td class="px-3 py-3 text-sm">
                        <div class="flex flex-wrap gap-1">
                            @if ($l->account)<x-payment.badge :kind="$l->account->kind" size="sm" :label="$l->account->label" />@endif
                            @if ($l->payment_method && ! $l->sameChannel())<x-payment.badge :kind="$l->payment_method" size="sm" :label="$l->methodLabel()" />@endif
                        </div>
                        @if ($l->payer_number)<span class="block mt-1 text-xs text-muted tabular-nums" dir="ltr">{{ $l->payer_number }}</span>@endif
                    </td>
                    <td class="px-3 py-3 text-sm">
                        @if ($l->trx_id)@if ($l->isCash())<span class="block text-xs text-muted">{{ __('registration.receipt_no') }}</span>@endif<span class="font-mono font-semibold" dir="ltr">{{ $l->trx_id }}</span>@else<span class="text-muted">{{ __('registration.scholarship_requested') }} {{ bn($l->scholarship_percent ?? 100) }}%</span>@endif
                        @if ($l->scholarship_granted !== null)<span class="block text-xs text-brand">{{ __('registration.scholarship_granted') }} {{ bn($l->scholarship_granted) }}%</span>@endif
                        @if ($l->trx_id && isset($dupTrx[$l->trx_id]))<x-ui.badge color="danger" class="mt-1">{{ __('payments.flag_dup_trx') }}</x-ui.badge>@endif
                    </td>
                    <td class="px-3 py-3 text-right tabular-nums whitespace-nowrap">
                        <span class="font-bold">{{ $l->amount ? $taka($l->amount) : '—' }}</span>
                        @if ($l->fromFund())<span class="block text-xs font-semibold text-lapis">{{ __('payments.fund_line', ['amount' => $taka($l->fund_amount)]) }}</span>@endif
                        @if ($l->trx_id && $l->isUnderpaid())<span class="block text-xs text-danger">{{ __('payments.due_short', ['amount' => $taka($l->amountDue())]) }}</span>@endif
                    </td>
                    <td class="px-3 py-3 text-sm">
                        <x-ui.badge :color="['approved' => 'success', 'rejected' => 'danger'][$l->status] ?? 'warning'">{{ __('enrollment.status_'.$l->status) }}</x-ui.badge>
                        @if ($l->decided_at)<span class="block mt-1 text-xs text-muted">{{ $l->decider?->display_name }} · {{ date_label($l->decided_at) }}</span>@endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-4">{{ $rows->links('components.pagination-admin') }}</div>
    @endif
</x-layout.admin>
