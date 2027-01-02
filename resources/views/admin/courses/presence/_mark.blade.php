{{-- One student's mark for one class in the sheet. $cell: PresenceService::cell() or null (before they joined). --}}
@php
    $status = $cell['status'] ?? null;
    $look = match ($status) {
        'present' => ['check', 'bg-emerald-600 text-white', __('presence.'.(($cell['mode'] ?? 'online') === 'offline' ? 'present_offline' : 'present_online'))],
        'absent' => ['close', 'bg-rose-600 text-white', __('presence.absent')],
        'excused' => ['dot', 'bg-sky-600 text-white', __('presence.excused')],
        'pending' => ['clock', 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300', __('presence.pending')],
        default => [null, 'text-muted', __('presence.not_counted')],
    };
    $label = $look[2].(isset($cell['heard']) && $cell['heard'] !== null ? ' · '.__('presence.heard', ['n' => bn($cell['heard'])]) : '');
@endphp
<span class="inline-grid size-7 shrink-0 place-items-center rounded-lg {{ $look[1] }} {{ ($cell['mode'] ?? null) === 'online' && $status === 'present' ? 'ring-2 ring-inset ring-white/50' : '' }}" title="{{ $label }}">
    @if ($look[0])
        @if ($status === 'present' && ($cell['mode'] ?? null) === 'online')
            <x-ui.icon name="volume" class="w-4 h-4" aria-hidden="true" />
        @else
            <x-ui.icon :name="$look[0]" class="w-4 h-4" aria-hidden="true" />
        @endif
    @else
        <span aria-hidden="true">–</span>
    @endif
    <span class="sr-only">{{ $label }}</span>
</span>
