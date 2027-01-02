{{-- হাজিরা on a class page (owner 2027-01-01): where this student stands for this class, and how to get it counted. $presence (PresenceService::forLesson), $lesson --}}
@php
    $p = $presence;
    $status = $p['status'];
    $offlineStudent = $p['attendance'] === 'offline';
    $text = match (true) {
        $status === 'present' => __('presence.card_present_'.($p['mode'] === 'offline' ? 'offline' : 'online')),
        $p['can_make_up'] => __('presence.card_make_up', ['need' => bn($p['need'])]),
        $status === 'absent' => __('presence.card_absent'),
        $status === 'excused' => __('presence.card_excused'),
        $p['measurable'] => __('presence.card_pending_measure', ['need' => bn($p['need'])]),
        default => __('presence.card_pending_self'),
    };
    $tone = match ($status) {
        'present' => 'border-emerald-500/40 bg-emerald-50 dark:bg-emerald-500/10',
        'absent' => 'border-rose-500/40 bg-rose-50 dark:bg-rose-500/10',
        default => 'border-line bg-surface-raised/60',
    };
@endphp
<section class="mt-4 rounded-xl border p-3.5 {{ $tone }}" aria-labelledby="presence-title"
         x-data="{ heard: @js($p['percent'] ?? 0), status: @js($status) }"
         @presence-progress.window="heard = $event.detail.percent ?? heard; status = $event.detail.status ?? status">
    <div class="flex items-start gap-3">
        <span class="grid size-9 shrink-0 place-items-center rounded-full {{ $status === 'present' ? 'bg-emerald-600 text-white' : 'bg-card text-brand border border-line' }}">
            <x-ui.icon :name="$status === 'present' ? 'check' : 'checklist'" class="size-5" />
        </span>
        <div class="min-w-0 grow">
            <h2 id="presence-title" class="text-sm font-bold text-ink">{{ __('presence.title') }}</h2>
            <p class="text-sm text-ink" x-show="status === @js($status)">{{ $text }}</p>
            <p class="text-sm font-semibold text-emerald-700 dark:text-emerald-400" x-show="status !== @js($status) && status === 'present'" x-cloak>{{ __('presence.card_present_online') }}</p>

            @if ($p['note'])<p class="mt-1 text-sm text-muted">{{ __('presence.note_shown', ['note' => $p['note']]) }}</p>@endif

            @if ($p['measurable'] && in_array($status, ['pending', 'absent', 'present'], true) && ($status !== 'present' || $p['source'] === 'auto'))
                <div class="mt-2.5">
                    <div class="mb-1 flex justify-between text-xs text-muted">
                        <span x-text="@js(__('presence.heard_of', ['heard' => '__H__', 'need' => bn($p['need'])])).replace('__H__', @js(app()->getLocale() !== 'en') ? String(heard).replace(/[0-9]/g, c => '০১২৩৪৫৬৭৮৯'[c]) : String(heard))"></span>
                    </div>
                    <div class="relative h-2 overflow-hidden rounded-full bg-line/60" role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="heard">
                        <div class="h-full rounded-full bg-emerald-500 transition-[width] duration-500" :style="'width:' + Math.min(100, heard) + '%'"></div>
                        <span class="absolute inset-y-0 w-0.5 bg-ink/50" style="left: {{ $p['need'] }}%" aria-hidden="true"></span>
                    </div>
                </div>
            @endif

            @if ($status === 'pending')
                <p class="mt-2 text-xs text-muted">
                    @if (now()->lt($p['opens'])){{ __('presence.card_opens', ['time' => dt_label($p['opens'])]) }}@else{{ __('presence.card_deadline', ['time' => \App\Services\Attendance\PresenceService::deadlineLabel($p['deadline'])]) }}@endif
                </p>
                @if ($offlineStudent)<p class="mt-1 text-xs text-muted">{{ __('presence.card_offline_note') }}</p>@endif
                @if ($lesson->liveClass && $lesson->course->presence_live_call && ($lesson->liveClass->presence_calls ?? 0) > 0)
                    <p class="mt-1 text-xs text-muted">{{ __('presence.call_needed') }}</p>
                @endif
            @elseif ($p['can_make_up'])
                <p class="mt-2 text-xs text-muted">{{ __('presence.card_deadline', ['time' => \App\Services\Attendance\PresenceService::deadlineLabel($p['deadline'])]) }}</p>
            @elseif ($status === 'absent' && $p['measurable'] && ! $p['open'])
                <p class="mt-2 text-xs text-muted">{{ __('presence.card_late') }}</p>
            @endif

            @if ($p['can_self_mark'])
                <form method="POST" action="{{ route('student.lessons.presence', $lesson) }}" class="mt-3">
                    @csrf
                    <x-ui.button type="submit" size="sm">{{ __('presence.self_button') }}</x-ui.button>
                </form>
            @endif
        </div>
    </div>
</section>
