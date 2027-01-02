{{-- A course's হাজিরা (owner 2027-01-01): the rules, the numbers, and everyone's mark for every class that counts. --}}
@php
    use App\Services\Attendance\PresenceService;
    $on = $course->presence_on;
@endphp
<x-layout.admin :title="__('presence.heading').' · '.$course->title" :heading="$course->title"
               >
    @if ($on && $lessons->isNotEmpty())
        <x-slot:actions>
            <x-ui.button :href="route('admin.courses.presence.export', $course)" variant="secondary" size="sm"><x-ui.icon name="download" class="w-4 h-4" /> CSV</x-ui.button>
        </x-slot:actions>
    @endif

    <div class="space-y-5">
        @unless ($on)
            {{-- Off: the rules card is the page. --}}
            <x-ui.card class="max-w-2xl">
                <h2 class="text-lg font-bold text-ink">{{ __('presence.off_title') }}</h2>
                <p class="mt-1 mb-5 text-sm text-muted">{{ __('presence.off_hint') }}</p>
                @if ($canSettings)@include('admin.courses.presence._settings')@endif
            </x-ui.card>
        @else
            {{-- The rules in a line, open to change. --}}
            <x-ui.card>
                <details @if ($errors->any()) open @endif class="group">
                    <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-3">
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-ink">{{ __('presence.settings_summary', ['need' => bn($course->presence_percent), 'window' => PresenceService::windowLabel((int) $course->presence_hours), 'from' => date_label($course->presence_from)]) }}</span>
                            <span class="mt-0.5 flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted">
                                <span>{{ __($course->presence_public ? 'presence.board_shown' : 'presence.board_hidden') }}</span>
                                @if ($course->presence_live_call)<span>{{ __('presence.live_call') }}</span>@endif
                            </span>
                        </span>
                        @if ($canSettings)
                            <span class="tap text-sm font-semibold text-brand gap-1">{{ __('presence.change_rules') }} <x-ui.icon name="chevron" class="w-4 h-4 transition-transform group-open:rotate-90" /></span>
                        @endif
                    </summary>
                    @if ($canSettings)<div class="mt-5 border-t border-line pt-5">@include('admin.courses.presence._settings')</div>@endif
                </details>
            </x-ui.card>

            @if ($lessons->isEmpty())
                <x-ui.empty :title="__('presence.no_classes')" icon="checklist">{{ __('presence.no_classes_hint') }}</x-ui.empty>
            @elseif ($students->isEmpty() && ! $mode)
                <x-ui.empty :title="__('presence.no_students')" icon="students" />
            @else
                {{-- The numbers, and the roll call for the latest class one tap away. --}}
                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <x-ui.stat :label="__('presence.avg')" :value="$totals['percent'] === null ? '–' : bn($totals['percent']).'%'" />
                    <x-ui.stat :label="__('presence.present')" :value="bn($totals['present'])" tone="ink"
                               :sub="__('presence.offline').' '.bn($totals['offline']).' · '.__('presence.online').' '.bn($totals['online'])" />
                    <x-ui.stat :label="__('presence.absent')" :value="bn($totals['absent'])" tone="rose" />
                    <x-ui.stat :label="__('presence.pending')" :value="bn($totals['pending'])" tone="amber" :sub="__('presence.pending_hint')" />
                </div>

                @if ($latest)
                    <x-ui.card class="flex flex-wrap items-center justify-between gap-3">
                        <span class="min-w-0">
                            <span class="block text-xs font-semibold text-muted">{{ __('presence.latest_class') }}</span>
                            <span class="block font-bold text-ink">{{ $latest->title }}</span>
                            <span class="block text-sm text-muted">{{ date_label($latest->presenceDate()) }}</span>
                        </span>
                        <x-ui.button :href="route('admin.courses.presence.lesson', [$course, $latest])"><x-ui.icon name="checklist" class="w-5 h-5" /> {{ __('presence.take_roll') }}</x-ui.button>
                    </x-ui.card>
                @endif

                {{-- By student or by class; for students, how they attend and in what order. --}}
                @php $url = fn (array $q) => route('admin.courses.presence.index', array_filter([$course, 'view' => $view === 'classes' ? 'classes' : null, 'attendance' => $mode, 'sort' => $sort === 'roll' ? null : $sort, ...$q])); @endphp
                <div class="segmented flex w-full max-w-sm">
                    @foreach (['students', 'classes'] as $v)
                        <a href="{{ $url(['view' => $v === 'classes' ? 'classes' : null]) }}" aria-current="{{ $view === $v ? 'true' : 'false' }}" class="segmented-item flex-1 justify-center text-center !text-sm py-1.5">{{ __('presence.view_'.$v) }}</a>
                    @endforeach
                </div>

                @if ($view === 'classes')
                    <x-ui.card :padded="false">
                        <ul class="divide-y divide-line">
                            @foreach ($lessons->reverse() as $l)
                                @php
                                    $of = collect($sheet['rows'])->map(fn ($r) => $r['cells'][$l->id])->filter();
                                    $here = $of->where('status', 'present');
                                    $heard = $of->whereNotNull('heard');
                                @endphp
                                <li><a href="{{ route('admin.courses.presence.lesson', [$course, $l]) }}" class="flex items-center gap-3 px-4 py-3.5 transition-colors hover:bg-surface-raised sm:px-5">
                                    <span class="min-w-0 grow">
                                        <span class="block font-semibold leading-snug text-ink">{{ $l->title }}</span>
                                        <span class="block text-xs text-muted">{{ date_label($l->presenceDate()) }}@if ($heard->isNotEmpty()) · {{ __('presence.heard_by', ['n' => bn($heard->count()), 'avg' => bn((int) round($heard->avg('heard')))]) }}@endif</span>
                                    </span>
                                    <span class="shrink-0 text-right">
                                        <span class="block font-bold tabular-nums text-ink">{{ __('presence.present_of', ['present' => bn($here->count()), 'total' => bn($of->count())]) }}</span>
                                        <span class="block text-xs text-muted">{{ __('presence.present') }}</span>
                                    </span>
                                    <x-ui.icon name="chevron" class="size-4 shrink-0 text-muted" />
                                </a></li>
                            @endforeach
                        </ul>
                    </x-ui.card>
                @else
                <div class="flex flex-wrap items-center gap-3">
                    <form method="GET" class="min-w-0">
                        @if ($sort !== 'roll')<input type="hidden" name="sort" value="{{ $sort }}">@endif
                        <x-ui.select name="attendance" class="min-h-11" onchange="this.form.submit()" aria-label="{{ __('registration.attendance') }}">
                            @foreach (['', 'offline', 'online', 'unset'] as $m)
                                <option value="{{ $m }}" @selected((string) $mode === $m)>{{ ($m ? __('registration.attendance_'.$m) : __('enrollment.all_modes')).' ('.bn($counts[$m ?: 'all'] ?? 0).')' }}</option>
                            @endforeach
                        </x-ui.select>
                    </form>
                    <x-ui.scroll-row>
                        @foreach (['roll', 'low'] as $o)
                            <a href="{{ $url(['sort' => $o === 'roll' ? null : $o]) }}" aria-current="{{ $sort === $o ? 'page' : 'false' }}"
                               class="press inline-flex h-9 shrink-0 items-center whitespace-nowrap rounded-full px-3.5 text-sm font-semibold {{ $sort === $o ? 'bg-brand text-brand-ink' : 'text-ink hover:bg-brand-tint' }}">{{ __('presence.sort_'.$o) }}</a>
                        @endforeach
                    </x-ui.scroll-row>
                </div>

                @if ($students->isEmpty())
                    <p class="text-sm text-muted">{{ __('presence.none_in_filter') }}</p>
                @else
                    @php $cols = $lessons->reverse()->values(); @endphp
                    {{-- Phones: a card per student with their last classes. --}}
                    <x-ui.card :padded="false" class="md:hidden">
                        <ul class="divide-y divide-line">
                            @foreach ($students as $s)
                                @php $r = $sheet['rows'][$s->id]; @endphp
                                <li><a href="{{ route('admin.courses.presence.student', [$course, $s]) }}" class="block px-4 py-3.5 hover:bg-surface-raised">
                                    <span class="flex items-start gap-3">
                                        <span class="min-w-0 grow">
                                            <span class="block font-semibold leading-snug text-ink">{{ $s->display_name }}</span>
                                            <span class="block text-xs text-muted">{{ __('presence.roll', ['n' => bn($s->roll)]) }}@if ($s->pivot->attendance) · {{ __('presence.'.$s->pivot->attendance) }}@endif · {{ __('presence.completion_of', ['n' => bn($completion[$s->id] ?? 0)]) }}</span>
                                        </span>
                                        <span class="shrink-0 text-right">
                                            <span @class(['block font-bold tabular-nums', 'text-danger' => $r['percent'] !== null && $r['percent'] < 50, 'text-ink' => $r['percent'] === null || $r['percent'] >= 50])>{{ $r['percent'] === null ? '–' : bn($r['percent']).'%' }}</span>
                                            <span class="block text-xs tabular-nums text-muted">{{ __('presence.present_of', ['present' => bn($r['present']), 'total' => bn($r['present'] + $r['absent'])]) }}</span>
                                        </span>
                                    </span>
                                    <span class="relative mt-2 flex gap-1.5">@foreach ($cols->take(7)->reverse() as $l)@include('admin.courses.presence._mark', ['cell' => $r['cells'][$l->id] ?? null])@endforeach</span>
                                </a></li>
                            @endforeach
                        </ul>
                    </x-ui.card>
                    {{-- The sheet: a row per student, a column per class, newest class first. The name column stays in view. --}}
                    <div class="bg-card border border-line rounded-(--radius-card) shadow-(--shadow-soft) overflow-hidden max-md:hidden">
                        <div class="relative overflow-x-auto">
                            <table class="w-full text-sm text-left">
                                <thead class="bg-ink/[0.03] border-b border-line text-xs text-muted">
                                    <tr>
                                        <th scope="col" class="sticky left-0 z-10 bg-card px-4 py-3 font-semibold min-w-[11rem]">{{ __('presence.students_col') }}</th>
                                        <th scope="col" class="px-3 py-3 font-semibold text-center whitespace-nowrap">{{ __('presence.title') }}</th>
                                        <th scope="col" class="px-3 py-3 font-semibold text-center whitespace-nowrap" title="{{ __('presence.completion_hint') }}">{{ __('presence.completion') }}</th>
                                        @foreach ($cols as $l)
                                            <th scope="col" class="px-1.5 py-3 font-semibold text-center">
                                                <a href="{{ route('admin.courses.presence.lesson', [$course, $l]) }}" class="tap flex-col text-xs leading-tight hover:text-brand" title="{{ $l->title }}">
                                                    <span class="whitespace-nowrap">{{ bn($l->presenceDate()->format('j/n')) }}</span>
                                                </a>
                                            </th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    @foreach ($students as $s)
                                        @php $r = $sheet['rows'][$s->id]; @endphp
                                        <tr>
                                            <th scope="row" class="sticky left-0 z-10 bg-card px-4 py-2 font-normal">
                                                <a href="{{ route('admin.courses.presence.student', [$course, $s]) }}" class="block leading-snug text-ink hover:text-brand">
                                                    <span class="block font-semibold">{{ $s->display_name }}</span>
                                                    <span class="block text-xs text-muted tabular-nums">{{ bn($s->roll) }}@if ($s->pivot->attendance) · {{ __('registration.attendance_'.$s->pivot->attendance) }}@endif</span>
                                                </a>
                                            </th>
                                            <td class="px-3 py-2 text-center tabular-nums whitespace-nowrap">
                                                <span @class(['font-bold', 'text-danger' => $r['percent'] !== null && $r['percent'] < 50, 'text-ink' => $r['percent'] === null || $r['percent'] >= 50])>{{ $r['percent'] === null ? '–' : bn($r['percent']).'%' }}</span>
                                                <span class="block text-xs text-muted">{{ __('presence.present_of', ['present' => bn($r['present']), 'total' => bn($r['present'] + $r['absent'])]) }}</span>
                                            </td>
                                            <td class="px-3 py-2 text-center tabular-nums text-ink">{{ bn($completion[$s->id] ?? 0) }}%</td>
                                            @foreach ($cols as $l)
                                                <td class="px-1.5 py-2 text-center">@include('admin.courses.presence._mark', ['cell' => $r['cells'][$l->id] ?? null])</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-muted" aria-label="{{ __('presence.legend') }}">
                        @foreach ([['status' => 'present', 'mode' => 'offline'], ['status' => 'present', 'mode' => 'online'], ['status' => 'absent'], ['status' => 'excused'], ['status' => 'pending'], null] as $c)
                            <span class="inline-flex items-center gap-1.5">
                                @include('admin.courses.presence._mark', ['cell' => $c])
                                <span aria-hidden="true">{{ $c === null ? __('presence.not_counted') : (isset($c['mode']) ? __('presence.present_'.$c['mode']) : __('presence.'.$c['status'])) }}</span>
                            </span>
                        @endforeach
                    </div>
                    <p class="text-xs text-muted">{{ __('presence.completion_hint') }} {{ __('presence.measure_note') }}</p>
                @endif
                @endif
            @endif
        @endunless
    </div>
</x-layout.admin>
