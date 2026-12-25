@php
    $isToday = $date->equalTo($today);
    $q = fn (array $over) => route('admin.amol.index', array_filter(array_merge(
        ['date' => $isToday ? null : $date->toDateString(), 'q' => $search ?: null, 'filter' => $filter === 'all' ? null : $filter, 'sort' => $sort === 'roll' ? null : $sort],
        $over,
    ), fn ($v) => $v !== null && $v !== ''));
    $label = fn ($d) => app()->getLocale() === 'en' ? $d->format('j M Y') : \App\Services\Import\BengaliText::formatDateLabel($d->toDateString());
    $dateLabel = $label($date);
    // Colour by how much of the day's checklist is done.
    $tone = fn (int $p) => $p >= 100 ? 'text-emerald-600 dark:text-emerald-400' : ($p >= 50 ? 'text-brand' : ($p > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-muted'));
    $bar = fn (int $p) => $p >= 100 ? 'bg-emerald-500' : ($p >= 50 ? 'bg-brand' : ($p > 0 ? 'bg-amber-500' : 'bg-line'));
    $tiles = [
        ['key' => 'all', 'label' => __('amol.board_students'), 'value' => $summary['students'], 'tint' => 'from-cyan-400 to-sky-600', 'icon' => 'students'],
        ['key' => 'full', 'label' => __('amol.board_full'), 'value' => $summary['full'], 'tint' => 'from-emerald-400 to-emerald-600', 'icon' => 'check'],
        ['key' => 'partial', 'label' => __('amol.board_partial'), 'value' => $summary['partial'], 'tint' => 'from-amber-400 to-orange-500', 'icon' => 'checklist'],
        ['key' => 'none', 'label' => __('amol.board_none'), 'value' => $summary['none'], 'tint' => 'from-rose-400 to-rose-600', 'icon' => 'clock'],
        ['key' => 'noted', 'label' => __('amol.board_noted'), 'value' => $summary['noted'], 'tint' => 'from-violet-400 to-violet-600', 'icon' => 'message'],
    ];
    $weekDays = collect(range(6, 0))->map(fn ($i) => $date->subDays($i));
@endphp

<x-layout.admin :title="__('amol.inbox_heading')" :heading="__('amol.inbox_heading')">
    {{-- Day picker --}}
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div class="flex items-center gap-2">
            <a href="{{ $q(['date' => $date->subDay()->toDateString()]) }}" class="press grid place-items-center size-9 rounded-full border border-line bg-card text-ink hover:border-brand" aria-label="{{ __('amol.prev_day') }}"><x-ui.icon name="chevron" class="w-4 h-4 rotate-180" /></a>
            <div class="px-1 text-center">
                <p class="font-bold text-ink leading-tight">{{ $isToday ? __('amol.today') : $dateLabel }}</p>
                @if ($isToday)<p class="text-xs text-muted">{{ $dateLabel }}</p>@endif
            </div>
            @if ($isToday)
                <span class="grid place-items-center size-9 rounded-full border border-line text-muted/40" aria-hidden="true"><x-ui.icon name="chevron" class="w-4 h-4" /></span>
            @else
                <a href="{{ $q(['date' => $date->addDay()->toDateString()]) }}" class="press grid place-items-center size-9 rounded-full border border-line bg-card text-ink hover:border-brand" aria-label="{{ __('amol.next_day') }}"><x-ui.icon name="chevron" class="w-4 h-4" /></a>
            @endif
        </div>
        <form method="GET" class="flex items-center gap-2">
            @foreach (['q' => $search, 'filter' => $filter === 'all' ? '' : $filter, 'sort' => $sort === 'roll' ? '' : $sort] as $k => $v)
                @if ($v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
            @endforeach
            <input type="date" name="date" required value="{{ $date->toDateString() }}" max="{{ $today->toDateString() }}" onchange="this.form.submit()"
                   class="rounded-full bg-surface-raised border border-line px-3 py-1.5 text-sm text-ink outline-none focus:border-brand" aria-label="{{ __('amol.jump_to_date') }}">
            @unless ($isToday)
                <a href="{{ $q(['date' => null]) }}" class="tap text-sm font-semibold text-brand hover:underline whitespace-nowrap">{{ __('amol.back_to_today') }}</a>
            @endunless
        </form>
    </div>

    {{-- Summary: the class average, then counts that double as filters --}}
    <div class="grid gap-3 grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 mb-5">
        @php $r = 26; $c = 2 * M_PI * $r; @endphp
        <x-ui.card :padded="false" class="p-4 col-span-2 sm:col-span-3 lg:col-span-1 flex items-center gap-3">
            <div class="relative size-16 shrink-0">
                <svg viewBox="0 0 64 64" class="size-full -rotate-90" aria-hidden="true">
                    <circle cx="32" cy="32" r="{{ $r }}" fill="none" stroke="currentColor" stroke-width="7" class="text-line/70" />
                    <circle cx="32" cy="32" r="{{ $r }}" fill="none" stroke="currentColor" stroke-width="7" stroke-linecap="round" class="{{ $tone($summary['average']) }} storage-ring"
                            style="--circ: {{ round($c, 2) }}" stroke-dasharray="{{ round($c * $summary['average'] / 100, 2) }} {{ round($c, 2) }}" />
                </svg>
                <span class="absolute inset-0 grid place-items-center text-sm font-black tabular-nums {{ $tone($summary['average']) }}">{{ bn($summary['average']) }}%</span>
            </div>
            <div>
                <p class="text-sm font-bold text-ink">{{ __('amol.board_average') }}</p>
                <p class="text-xs text-muted">{{ __('amol.board_average_hint', ['total' => bn($total)]) }}</p>
            </div>
        </x-ui.card>
        @foreach ($tiles as $t)
            <a href="{{ $q(['filter' => $t['key'] === 'all' ? null : $t['key'], 'page' => null]) }}"
               @class(['press rounded-(--radius-card) border bg-card p-4 transition shadow-(--shadow-soft)', 'border-brand ring-2 ring-brand/25' => $filter === $t['key'], 'border-line hover:border-brand/40' => $filter !== $t['key']])>
                <span class="inline-grid place-items-center size-8 rounded-xl bg-gradient-to-br {{ $t['tint'] }} text-white shadow-sm"><x-ui.icon :name="$t['icon']" class="w-4 h-4" /></span>
                <p class="mt-2 text-2xl font-black text-ink tabular-nums">{{ bn($t['value']) }}</p>
                <p class="text-xs text-muted leading-snug">{{ $t['label'] }}</p>
            </a>
        @endforeach
    </div>

    {{-- Search + sort --}}
    <form method="GET" class="flex flex-wrap items-center gap-3 mb-5">
        @if (! $isToday)<input type="hidden" name="date" value="{{ $date->toDateString() }}">@endif
        @if ($filter !== 'all')<input type="hidden" name="filter" value="{{ $filter }}">@endif
        <div class="relative flex-1 min-w-56 max-w-md">
            <x-ui.icon name="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted" />
            <input name="q" value="{{ $search }}" placeholder="{{ __('amol.search_placeholder') }}" aria-label="{{ __('amol.search_placeholder') }}"
                   class="w-full rounded-xl bg-surface-raised border border-line pl-9 pr-4 py-2.5 text-base sm:text-sm outline-none focus:border-brand">
        </div>
        <label class="flex items-center gap-2 text-sm text-muted">
            {{ __('amol.board_sort') }}
            <select name="sort" onchange="this.form.submit()" class="rounded-xl bg-surface-raised border border-line ps-3 py-2 text-sm text-ink outline-none focus:border-brand">
                @foreach (\App\Http\Controllers\Admin\AmolController::SORTS as $s)
                    <option value="{{ $s }}" @selected($sort === $s)>{{ __('amol.sort_'.$s) }}</option>
                @endforeach
            </select>
        </label>
    </form>

    @if ($rows->isEmpty())
        <x-ui.card><x-ui.empty :title="__('amol.no_students')" /></x-ui.card>
    @else
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($rows as $row)
                @php
                    $s = $row['student']; $p = $row['percent'];
                    $dayUrl = route('admin.amol.show', ['student' => $s, 'date' => $isToday ? null : $date->toDateString()]);
                    $card = ['url' => route('admin.amol.note', $s), 'date' => $date->toDateString(), 'note' => (string) ($notes[$s->getKey()] ?? ''),
                             'failed' => __('amol.board_save_failed')];
                @endphp
                {{-- The card opens the student's full day; "add comment" unfolds a box to write it right here. --}}
                {{-- The editor floats over the cards below (owner 2026-12-08): opening it never resizes or moves another card. --}}
                <div x-data="amolBoardNote(@js($card))" @click.outside="if (draft === saved) open = false" class="relative flex flex-col rounded-2xl border bg-card transition"
                     :class="open ? 'z-20 border-brand/50 shadow-(--shadow-soft) ring-2 ring-brand/15' : 'border-line hover:border-brand/40 hover:shadow-sm'">
                    <a href="{{ $dayUrl }}" class="block p-4 pb-0 rounded-t-2xl">
                        <div class="flex items-center gap-3">
                            <span class="shrink-0 grid place-items-center size-10 rounded-full bg-gradient-to-br from-brand to-brand-strong text-brand-ink font-bold tabular-nums shadow-sm ring-[3px] ring-brand-tint {{ mb_strlen((string) $s->roll) > 3 ? 'text-xs' : 'text-base' }}"
                                  title="{{ __('dashboard.roll') }}">{{ $s->roll ? bn($s->roll) : '—' }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-ink truncate">{{ $s->display_name }}</p>
                                @if ($s->guardian_display_name)<p class="text-xs text-muted truncate">{{ $s->guardian_display_name }}</p>@endif
                            </div>
                            <div class="text-end shrink-0">
                                <p class="text-xl font-black tabular-nums leading-none {{ $tone($p) }}">{{ bn($p) }}%</p>
                                <p class="text-xs text-muted tabular-nums mt-1">{{ __('amol.board_done_of', ['done' => bn($row['done']), 'total' => bn($total)]) }}</p>
                            </div>
                        </div>

                        <div class="mt-3 h-2 rounded-full bg-line/60 overflow-hidden">
                            <div class="h-full rounded-full {{ $bar($p) }} storage-bar-x" style="width: {{ max($p > 0 ? 3 : 0, $p) }}%"></div>
                        </div>
                    </a>

                    <div class="mt-auto px-4 pt-3 pb-4 flex items-end justify-between gap-3">
                        {{-- last 7 days, the chosen day last --}}
                        <a href="{{ $dayUrl }}" class="flex items-end gap-1 h-8" title="{{ __('amol.board_week', ['avg' => bn($row['week_average'])]) }}">
                            @foreach ($row['week'] as $i => $wp)
                                <span class="w-2.5 rounded-sm {{ $bar($wp) }} {{ $i === 6 ? '' : 'opacity-70' }}" style="height: {{ max(12, $wp) }}%"
                                      title="{{ $label($weekDays[$i]) }}: {{ bn($wp) }}%"></span>
                            @endforeach
                            <span class="ms-1 text-xs text-muted tabular-nums">{{ __('amol.board_week_short', ['avg' => bn($row['week_average'])]) }}</span>
                        </a>
                        <button type="button" @click="toggle()" :aria-expanded="open"
                                class="press inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold transition"
                                :class="saved ? 'bg-violet-100 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300' : 'bg-brand-tint text-brand hover:bg-brand hover:text-brand-ink'">
                            <x-ui.icon name="message" class="w-3 h-3" />
                            <span x-text="saved ? (open ? @js(__('amol.board_cancel')) : @js(__('amol.board_has_note'))) : (open ? @js(__('amol.board_cancel')) : @js(__('amol.board_add_note')))">{{ ($notes[$s->getKey()] ?? null) ? __('amol.board_has_note') : __('amol.board_add_note') }}</span>
                        </button>
                    </div>

                    {{-- The comment already given (if any) --}}
                    <template x-if="saved && !open">
                        <button type="button" @click="toggle()" class="block w-full text-start px-4 pb-4 -mt-1">
                            <p class="rounded-xl bg-violet-50 dark:bg-violet-500/10 px-3 py-2 text-xs text-ink line-clamp-2 whitespace-pre-line" x-text="saved"></p>
                        </button>
                    </template>

                    {{-- Write the comment right here --}}
                    <div x-show="open" x-cloak x-transition.opacity.duration.150ms
                         class="absolute inset-x-0 top-full mt-2 rounded-2xl menu-surface border border-brand/40 bg-card p-4 shadow-xl ring-2 ring-brand/10">
                        <form @submit.prevent="save()" class="space-y-2">
                            <textarea x-ref="box" x-model="draft" rows="3" maxlength="2000" required
                                      @keydown.meta.enter.prevent="save()" @keydown.ctrl.enter.prevent="save()" @keydown.escape="open = false"
                                      placeholder="{{ __('amol.note_placeholder') }}" aria-label="{{ __('amol.note_placeholder') }}"
                                      class="w-full rounded-xl bg-surface-raised border border-line focus:border-brand focus:ring-4 focus:ring-brand/15 px-3 py-2 text-base sm:text-sm text-ink outline-none resize-y"></textarea>
                            <p x-show="error" x-text="error" class="text-xs text-danger" role="alert"></p>
                            <div class="flex items-center justify-between gap-2">
                                <a href="{{ $dayUrl }}" class="tap text-xs font-semibold text-muted hover:text-brand">{{ __('amol.board_open_day') }} →</a>
                                <button type="submit" :disabled="busy || !draft.trim()"
                                        class="press inline-flex items-center gap-1.5 rounded-full bg-brand text-brand-ink px-4 py-1.5 text-sm font-bold disabled:opacity-50">
                                    <span x-show="!busy">{{ __('amol.board_send') }}</span>
                                    <span x-show="busy" x-cloak>…</span>
                                </button>
                            </div>
                        </form>
                    </div>
                    <p x-show="flash" x-cloak x-transition.opacity class="absolute end-4 top-full mt-1 text-xs font-semibold text-emerald-700 dark:text-emerald-400" x-text="flash"></p>
                </div>
            @endforeach
        </div>
        <div class="mt-6">{{ $rows->links('components.pagination-admin') }}</div>
    @endif
</x-layout.admin>
