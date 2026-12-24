{{-- State badge of a live class. $class. While our own audio class is open it follows what the listener's player hears from the
     server ("live-state", live.js), so it never says "waiting" beside "the ustaz is live now". --}}
@php
    $phase = $class->phase();
    $colors = ['upcoming' => 'info', 'open' => 'success', 'live' => 'danger', 'waiting' => 'warning', 'ustaz' => 'warning', 'ended' => 'neutral', 'cancelled' => 'warning'];
    $follows = $class->isAudio() && $class->isOpen();
@endphp
@if ($follows)<span class="inline-flex" x-data="{ phase: '{{ $phase }}' }" @live-state.window="if ($event.detail.id === {{ $class->id }}) phase = $event.detail.phase">@endif
@foreach ($follows ? ['ustaz', 'live', 'ended'] : [$phase] as $p)
    <x-ui.badge :color="$colors[$p]" :x-show="$follows ? 'phase === \''.$p.'\'' : null" :x-cloak="$follows && $p !== $phase">
        @if ($p === 'live')<span class="size-1.5 rounded-full bg-current motion-safe:animate-pulse" aria-hidden="true"></span>@endif
        {{ __('live.state_'.$p) }}
    </x-ui.badge>
@endforeach
@if ($follows)</span>@endif
