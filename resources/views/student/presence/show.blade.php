{{-- One course's হাজিরা for the student (owner 2027-01-01): their own count, class by class, and everyone's when the course shows it. --}}
<x-layout.student :title="__('presence.my_title').' · '.$course->title" :heading="__('presence.my_title')">
    <div class="space-y-5">
        <p class="text-sm text-muted">{{ $course->title }} · {{ __('presence.rule_line', ['need' => bn($need), 'window' => \App\Services\Attendance\PresenceService::windowLabel((int) $course->presence_hours)]) }}</p>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <x-ui.stat :label="__('presence.title')" :value="$row['percent'] === null ? '–' : bn($row['percent']).'%'" />
            <x-ui.stat :label="__('presence.present')" :value="bn($row['present'])" tone="ink" :sub="__('presence.offline').' '.bn($row['offline']).' · '.__('presence.online').' '.bn($row['online'])" />
            <x-ui.stat :label="__('presence.absent')" :value="bn($row['absent'])" tone="rose" />
            @if ($completion)
                <x-ui.stat :label="__('presence.completion')" :value="bn($completion['percent']).'%'" tone="ink" :sub="bn($completion['completed']).' / '.bn($completion['total'])" />
            @else
                <x-ui.stat :label="__('presence.pending')" :value="bn($row['pending'])" tone="amber" />
            @endif
        </div>

        @if (collect($row['cells'])->filter()->isEmpty())
            <x-ui.card><x-ui.empty icon="checklist" :title="__('presence.no_classes')" /></x-ui.card>
        @else
            <x-ui.card :padded="false">
                <ul class="divide-y divide-line">
                    @foreach ($lessons as $l)
                        @php $cell = $row['cells'][$l->id] ?? null; @endphp
                        @continue($cell === null)
                        <li>
                            <a href="{{ route('student.courses.show', $l->slug) }}" class="flex items-start gap-3 px-4 py-3.5 transition-colors hover:bg-surface-raised sm:px-5">
                                @include('admin.courses.presence._mark', ['cell' => $cell])
                                <span class="min-w-0 grow">
                                    <span class="block font-semibold leading-snug text-ink">{{ $l->title }}</span>
                                    <span class="block text-xs text-muted">
                                        {{ date_label($l->presenceDate()) }} ·
                                        @if ($cell['status'] === 'present'){{ __('presence.present_'.($cell['mode'] === 'offline' ? 'offline' : 'online')) }}
                                        @elseif ($cell['status'] === 'pending'){{ __('presence.card_deadline', ['time' => \App\Services\Attendance\PresenceService::deadlineLabel($deadlines[$l->id])]) }}
                                        @else{{ __('presence.'.$cell['status']) }}@endif
                                        @if ($cell['heard'] !== null) · {{ __('presence.heard', ['n' => bn($cell['heard'])]) }}@endif
                                    </span>
                                    @if ($notes->has($l->id))<span class="mt-0.5 block text-xs text-ink">{{ __('presence.note_shown', ['note' => $notes[$l->id]]) }}</span>@endif
                                </span>
                                <x-ui.icon name="chevron" class="mt-1 size-4 shrink-0 text-muted" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>
        @endif

        @if ($board !== null && $board->isNotEmpty())
            <x-ui.card :padded="false">
                <h2 class="px-4 pt-4 font-bold text-ink sm:px-5">{{ __('presence.everyone_title') }}</h2>
                <ol class="mt-2 divide-y divide-line">
                    @foreach ($board as $i => $b)
                        <li class="flex items-center gap-3 px-4 py-2.5 sm:px-5 {{ $b['id'] === $meId ? 'bg-brand/5' : '' }}">
                            <span class="w-7 shrink-0 text-right text-sm tabular-nums text-muted">{{ bn($i + 1) }}</span>
                            <span class="min-w-0 grow wrap-anywhere text-sm {{ $b['id'] === $meId ? 'font-bold text-ink' : 'text-ink' }}">
                                {{ $b['name'] }}@if ($b['id'] === $meId) ({{ __('presence.you') }})@endif <span class="text-xs font-normal text-muted">{{ __('presence.roll', ['n' => bn($b['roll'])]) }}</span>
                            </span>
                            <span class="shrink-0 text-sm tabular-nums text-ink">{{ __('presence.present_of', ['present' => bn($b['present']), 'total' => bn($b['counted'])]) }}</span>
                            <span class="w-12 shrink-0 text-right text-sm font-semibold tabular-nums text-ink">{{ $b['percent'] === null ? '–' : bn($b['percent']).'%' }}</span>
                        </li>
                    @endforeach
                </ol>
            </x-ui.card>
        @endif
        <p class="text-xs text-muted">{{ __('presence.measure_note') }}</p>
    </div>
</x-layout.student>
