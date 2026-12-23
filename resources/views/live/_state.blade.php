{{-- State badge of a live class. $class --}}
@php
    $state = $class->stateAt();
    $waiting = $state === \App\Models\LiveClass::OPEN && ! $class->isAudio() && ! $class->url;   // nothing to join yet
    // Our own audio is live when the ustaz is on air; a link when its time has come.
    $live = $state === \App\Models\LiveClass::OPEN && ! $waiting && ($class->isAudio() ? $class->onAir() : now()->gte($class->starts_at));
@endphp
<x-ui.badge :color="['upcoming' => 'info', 'open' => $waiting ? 'warning' : ($live ? 'danger' : 'success'), 'ended' => 'neutral', 'cancelled' => 'warning'][$state]">
    @if ($live)<span class="size-1.5 rounded-full bg-current motion-safe:animate-pulse" aria-hidden="true"></span>@endif
    {{ __('live.state_'.($waiting ? 'waiting' : ($live ? 'live' : $state))) }}
</x-ui.badge>
