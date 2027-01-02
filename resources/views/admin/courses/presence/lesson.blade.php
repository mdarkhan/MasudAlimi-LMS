{{-- Roll call for one class (owner 2027-01-02): tap, then save once. Who heard enough online is already shown as present. --}}
@php
    use App\Services\Attendance\PresenceService;
    $people = [];
    foreach ($students as $s) {
        if (! ($cell = $cells[$s->id] ?? null)) {
            continue;
        }
        $online = $s->pivot->attendance === 'online';
        $own = ['status' => in_array($cell['source'], ['staff', 'self'], true) ? $cell['status'] : null, 'mode' => $cell['mode'] ?? ($online ? 'online' : 'offline')];
        $people[$s->id] = $own + ['was' => $own, 'auto' => $auto[$s->id], 'online' => $online, 'find' => $s->name.' '.$s->name_en.' '.$s->roll];
    }
    $onlineCount = collect($people)->where('online', true)->count();
    $groups = $onlineCount > 0 && $onlineCount < count($people) ? ['offline' => count($people) - $onlineCount, 'online' => $onlineCount, '' => count($people)] : [];
    $config = ['url' => route('admin.courses.presence.roll', [$course, $lesson]), 'people' => (object) $people, 'group' => $groups ? 'offline' : ''];
    $looks = ['present' => ['check', 'bg-emerald-600 border-emerald-600 text-white', 'border-emerald-600 bg-emerald-50 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300'],
        'absent' => ['close', 'bg-rose-600 border-rose-600 text-white', 'border-rose-500/60 bg-rose-50 text-danger dark:bg-rose-500/10'],
        'excused' => ['dot', 'bg-sky-700 border-sky-700 text-white', '']];
@endphp
<x-layout.admin :title="__('presence.take_roll').' · '.$lesson->title" :heading="$lesson->title"
                :crumbs="[$course->title => route('admin.courses.presence.index', $course)]">
    <div class="max-w-3xl space-y-4" x-data="rollCall(@js($config))">
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-ink">{{ date_label($lesson->presenceDate()) }}</p>
                @if ($counted)<p class="text-sm text-muted">{{ __(now()->lte($deadline) ? 'presence.roll_deadline' : 'presence.roll_deadline_over', ['time' => PresenceService::deadlineLabel($deadline)]) }}</p>@endif
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($previous)<x-ui.button :href="route('admin.courses.presence.lesson', [$course, $previous])" variant="secondary" size="sm" class="btn-outline"><x-ui.icon name="chevron" class="w-4 h-4 rotate-180" /> {{ __('presence.previous_class') }}</x-ui.button>@endif
                @if ($next)<x-ui.button :href="route('admin.courses.presence.lesson', [$course, $next])" variant="secondary" size="sm" class="btn-outline">{{ __('presence.next_class') }} <x-ui.icon name="chevron" class="w-4 h-4" /></x-ui.button>@endif
            </div>
        </div>
        @if (! $counted)<x-ui.alert type="warning">{{ __($lesson->presence_on ? 'presence.roll_not_counted' : 'presence.roll_switched_off') }}</x-ui.alert>@endif

        @if ($students->isEmpty())
            <x-ui.empty :title="__('presence.no_students')" icon="students" />
        @else
            <x-ui.card :padded="false">
                <div class="space-y-3 border-b border-line p-4">
                    @if ($groups)
                        <x-ui.scroll-row>
                            @foreach ($groups as $g => $n)
                                <button type="button" @click="group = '{{ $g }}'" :aria-pressed="group === '{{ $g }}'"
                                        class="press inline-flex h-9 shrink-0 items-center gap-2 whitespace-nowrap rounded-full px-3.5 text-sm font-semibold" :class="group === '{{ $g }}' ? 'bg-brand text-brand-ink' : 'text-ink hover:bg-brand-tint'">
                                    {{ $g ? __('presence.'.$g) : __('presence.everyone') }} <span class="tabular-nums">{{ bn($n) }}</span>
                                </button>
                            @endforeach
                        </x-ui.scroll-row>
                    @endif
                    @if (count($people) > 8)
                        <input type="search" x-model="q" @keydown.enter.prevent autocomplete="off" enterkeyhint="search" placeholder="{{ __('presence.find') }}" aria-label="{{ __('presence.find') }}"
                               class="w-full rounded-xl border border-line bg-surface-raised px-4 py-2.5 text-base text-ink placeholder-muted outline-none focus:border-brand sm:text-sm">
                    @endif
                    <div class="grid grid-cols-2 gap-2 sm:flex" @if ($groups) x-show="group" @endif>
                        <x-ui.button variant="secondary" class="btn-outline !px-3" @click="all('present')"><x-ui.icon name="check" class="w-4 h-4" /> {{ __('presence.all_present') }}</x-ui.button>
                        <x-ui.button variant="secondary" class="btn-outline !px-3" @click="all('absent')"><x-ui.icon name="close" class="w-4 h-4" /> {{ __('presence.all_absent') }}</x-ui.button>
                    </div>
                </div>
                <ul class="divide-y divide-line">
                    @foreach ($students as $s)
                        @php $cell = $cells[$s->id] ?? null; $in = isset($people[$s->id]); @endphp
                        <li class="flex flex-wrap items-center gap-x-3 gap-y-2.5 px-4 py-3" @if ($in) x-show="shown({{ $s->id }})" @endif>
                            <x-ui.avatar :user="$s" size="sm" />
                            <div class="min-w-0 grow basis-40">
                                <a href="{{ route('admin.courses.presence.student', [$course, $s]) }}" class="tap-title font-semibold leading-snug text-ink hover:text-brand">{{ $s->display_name }}</a>
                                <p class="text-xs text-muted">{{ __('presence.roll', ['n' => bn($s->roll)]) }}@if ($s->pivot->attendance) · {{ __('presence.'.$s->pivot->attendance) }}@endif
                                    @if (! $in) · {{ __('presence.not_counted') }}@elseif (($cell['heard'] ?? null) !== null) · <span class="font-semibold text-ink">{{ __('presence.heard', ['n' => bn($cell['heard'])]) }}</span>@endif</p>
                            </div>
                            @if ($in)
                                <div class="w-full sm:w-auto">
                                    <div class="grid grid-cols-3 gap-1.5 sm:w-80" role="group" aria-label="{{ $s->display_name }}">
                                        @foreach ($looks as $st => [$icon, $set, $auto])
                                            <button type="button" @click="set({{ $s->id }}, '{{ $st }}')" :aria-pressed="state({{ $s->id }}) === '{{ $st }}'"
                                                    class="press inline-flex min-h-11 items-center justify-center gap-1 rounded-xl border px-1.5 text-sm font-semibold transition-colors"
                                                    :class="people[{{ $s->id }}].status === '{{ $st }}' ? '{{ $set }}' : (people[{{ $s->id }}].status === null && people[{{ $s->id }}].auto === '{{ $st }}' ? '{{ $auto }}' : 'border-line bg-card text-ink hover:border-brand/50')">
                                                <x-ui.icon :name="$icon" class="w-4 h-4 shrink-0" /> {{ __('presence.'.$st) }}
                                            </button>
                                        @endforeach
                                    </div>
                                    <button type="button" x-show="people[{{ $s->id }}].status === 'present'" x-cloak @click="flip({{ $s->id }})" class="tap mt-1 text-sm font-semibold text-brand">
                                        <span x-text="people[{{ $s->id }}].mode === 'online' ? '{{ __('presence.as_online') }}' : '{{ __('presence.as_offline') }}'"></span>
                                    </button>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>

            <div class="sticky bottom-[calc(var(--dock-room,0px)+.5rem)] z-10 rounded-2xl border border-line bg-card p-3 shadow-lg">
                <div class="flex items-center justify-between gap-3">
                    <p class="min-w-0 text-sm font-semibold text-ink tabular-nums">
                        @foreach (['present', 'absent', 'pending'] as $st)
                            <span class="inline-block whitespace-nowrap">{{ __('presence.'.$st) }} <span x-text="digits(total('{{ $st }}'))">{{ bn(collect($people)->filter(fn ($p) => ($p['status'] ?? $p['auto']) === $st)->count()) }}</span></span>@if (! $loop->last)<span aria-hidden="true" class="text-muted"> · </span>@endif
                        @endforeach
                    </p>
                    <x-ui.button class="shrink-0" @click="save()" x-bind:disabled="saving || ! count">
                        <span x-show="! saved || count">{{ __('presence.roll_save') }}</span><span x-show="saved && ! count" x-cloak role="status">{{ __('presence.saved') }}</span>
                    </x-ui.button>
                </div>
                <p x-show="failed" x-cloak class="mt-2 text-sm font-semibold text-danger" role="alert">{{ __('presence.save_failed') }}</p>
            </div>
        @endif
    </div>
</x-layout.admin>
