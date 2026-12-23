@props([
    'rows',
    'me' => null,
    'showTime' => true,   // the overall board has no meaningful "time taken"
])

@php
    $fmtTime = fn ($seconds) => duration_label($seconds === null ? null : (int) $seconds);
    $isMe = fn (array $row): bool => $me !== null && $row['user_id'] === $me['user_id'];
@endphp

@if ($rows->total() === 0)
    <x-ui.card><x-ui.empty :title="__('leaderboards.none')" /></x-ui.card>
@else
    {{-- Mobile: stacked cards (the table's columns do not fit below sm without hiding the very numbers a
         student opens this page to see). Same data, same podium + roll badge. --}}
    <div class="sm:hidden space-y-2.5">
        @foreach ($rows as $row)
            @php $mine = $isMe($row); @endphp
            <div @if ($mine) id="me-card" @endif @class([
                'scroll-mt-24 rounded-2xl p-4 transition',
                'border-2 border-brand bg-brand-tint shadow-md ring-4 ring-brand/15' => $mine,
                'border border-line bg-card' => ! $mine,
            ])>
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <x-leaderboards.rank :rank="$row['rank']" variant="card" />
                        <div class="min-w-0">
                            <p class="font-semibold text-ink truncate pl-1.5 -ml-1.5">
                                {{ $row['name'] }}
                                @if ($mine)<span class="ms-1 inline-block rounded-full bg-brand px-2 py-0.5 align-middle text-xs font-bold text-brand-ink">{{ __('leaderboards.you') }}</span>@endif
                            </p>
                            @if ($row['roll'])<p class="text-xs text-muted tabular-nums">{{ __('leaderboards.col_roll') }} {{ bn($row['roll']) }}</p>@endif
                        </div>
                    </div>
                    <div class="text-end shrink-0">
                        <p class="font-black text-ink tabular-nums">{{ bn($row['obtained']) }}<span class="text-xs text-muted font-normal">/{{ bn($row['possible'] ?? $row['total']) }}</span></p>
                        <p class="text-xs text-muted tabular-nums">{{ bn(number_format($row['percentage'], 2)) }}%</p>
                    </div>
                </div>
                <div class="mt-3 h-1.5 rounded-full bg-line overflow-hidden" aria-hidden="true">
                    <div class="h-full rounded-full bg-brand" style="width: {{ min(100, max(0, $row['percentage'])) }}%"></div>
                </div>
                @if ($showTime)<p class="text-xs text-muted mt-2 tabular-nums">{{ __('leaderboards.col_time') }}: {{ $fmtTime($row['time_taken_seconds']) }}</p>@endif
            </div>
        @endforeach
    </div>

    <div class="hidden sm:block overflow-x-auto rounded-2xl border border-line">
        <table class="w-full text-sm">
            <thead class="bg-surface-raised text-muted">
                <tr>
                    <th scope="col" class="px-4 py-2.5 text-center align-middle font-semibold">{{ __('leaderboards.col_rank') }}</th>
                    <th scope="col" class="px-4 py-2.5 text-start align-middle font-semibold">{{ __('leaderboards.col_name') }}</th>
                    @if ($showTime)<th scope="col" class="px-3 py-2.5 text-center align-middle font-semibold">{{ __('leaderboards.col_time') }}</th>@endif
                    <th scope="col" class="px-3 py-2.5 text-center align-middle font-semibold">{{ __('leaderboards.col_obtained') }}</th>
                    <th scope="col" class="px-3 py-2.5 text-center align-middle font-semibold">{{ __('leaderboards.col_possible') }}</th>
                    <th scope="col" class="px-3 py-2.5 text-center align-middle font-semibold">{{ __('leaderboards.col_percentage') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($rows as $row)
                    @php $mine = $isMe($row); $possible = $row['possible'] ?? $row['total']; @endphp
                    {{-- Your own row: tinted band, a thick brand bar on the leading edge, a ring and an "You" pill. --}}
                    <tr @if ($mine) id="me" @endif @class([
                        'scroll-mt-24 hover:bg-surface-raised/50' => ! $mine,
                        'scroll-mt-24 bg-brand-tint/80 ring-2 ring-inset ring-brand/50' => $mine,
                    ])>
                        <td @class([
                            'px-4 py-3 text-center align-middle',
                            'border-s-4 border-brand' => $mine,
                        ])>
                            <x-leaderboards.rank :rank="$row['rank']" />
                        </td>
                        <td class="px-4 py-3 align-middle">
                            {{-- Only the rank is a number in a circle; the roll is written out, so the two never look alike. --}}
                            <div class="min-w-[12rem]">
                                <span @class(['font-semibold', 'text-brand-strong text-base' => $mine, 'text-ink' => ! $mine])>{{ $row['name'] }}</span>
                                @if ($mine)<span class="ms-1 inline-block rounded-full bg-brand px-2 py-0.5 align-middle text-xs font-bold text-brand-ink">{{ __('leaderboards.you') }}</span>@endif
                                @if ($row['roll'])<p class="text-xs text-muted tabular-nums">{{ __('leaderboards.col_roll') }} {{ bn($row['roll']) }}</p>@endif
                            </div>
                        </td>
                        @if ($showTime)<td class="px-3 py-3 text-center align-middle text-muted tabular-nums whitespace-nowrap">{{ $fmtTime($row['time_taken_seconds']) }}</td>@endif
                        <td @class(['px-3 py-3 text-center align-middle font-bold tabular-nums', 'text-ink' => ! $mine, 'text-brand-strong text-base' => $mine])>{{ bn($row['obtained']) }}</td>
                        <td class="px-3 py-3 text-center align-middle text-muted tabular-nums">{{ bn($possible) }}</td>
                        <td class="px-3 py-3 text-center align-middle tabular-nums whitespace-nowrap">
                            <div class="mx-auto h-1.5 w-20 rounded-full bg-line overflow-hidden" aria-hidden="true">
                                <div class="h-full rounded-full bg-brand" style="width: {{ min(100, max(0, $row['percentage'])) }}%"></div>
                            </div>
                            <div class="text-xs text-muted mt-0.5">{{ bn(number_format($row['percentage'], 2)) }}%</div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4 print:hidden">{{ $rows->links('components.pagination-admin') }}</div>
    {{-- "Your rank" jumps here: scroll to whichever of the two layouts (table / cards) is actually visible. --}}
    <script>
        (function () {
            // The id lives on the table row (desktop) or the card (phones); only one of them is visible.
            function visibleRow() {
                return [document.getElementById('me'), document.getElementById('me-card')].find(function (e) { return e && e.offsetParent !== null; });
            }
            function scrollToMe() {
                var el = visibleRow();
                if (el) el.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
            // Arriving via the link (full page load with #me)
            function onLoad() { if (location.hash === '#me') scrollToMe(); }
            if (document.readyState === 'complete') onLoad();
            else window.addEventListener('load', function () { setTimeout(onLoad, 60); });
            // Clicking "your rank" while already on the right page: the browser would only try to jump to
            // the hidden desktop row (nothing happens on a phone), so scroll to the visible one ourselves.
            document.querySelectorAll('a[data-jump-me]').forEach(function (a) {
                a.addEventListener('click', function (ev) {
                    var to = new URL(a.href, location.href);
                    if (to.pathname === location.pathname && to.search === location.search && visibleRow()) {
                        ev.preventDefault();
                        scrollToMe();
                    }
                });
            });
        })();
    </script>
@endif
