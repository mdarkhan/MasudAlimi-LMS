{{-- One line in the list: how long until the class, then that it is time. Nothing once the ustaz is on air. $class --}}
@if (in_array($class->phase(), ['upcoming', 'open', 'ustaz', 'waiting'], true) || ($class->phase() === 'live' && ! $class->isAudio() && now()->lt($class->starts_at)))
    <span x-data="liveCountdown(@js($class->clock()))" class="mt-1 block text-xs font-semibold text-brand-strong tabular-nums">
        <span x-show="left > 0" x-text="@js(__('live.starts_in_short')).replace(':t', short())"></span>
        <span x-show="left === 0" x-cloak>{{ __($class->isAudio() ? 'live.time_is_now' : 'live.time_is_now_link') }}</span>
    </span>
@endif
