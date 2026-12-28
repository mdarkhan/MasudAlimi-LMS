{{-- One live class with its button, the same on the student's list and on course pages.
     $class; $access: student (default) | guest | apply | staff (public course page). --}}
@php
    $access ??= 'student';
    $open = $class->isOpen();
    $away = $access === 'student' && $open && $class->url && ! $class->isAudio() && ! $class->youtubeId();   // Meet / Zoom: straight into the room
    $href = match (true) {
        $away => route('student.live.join', $class),
        $access === 'student' => route('student.live.show', $class),
        $class->audience === \App\Models\LiveClass::AUDIENCE_PUBLIC => route('live.show', $class),
        default => null,
    };
@endphp
<x-ui.card @class(['!p-4 sm:!p-5', 'ring-2 ring-brand/40' => $open])>
    <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
        <div class="min-w-0 flex-1 basis-60">
            <div class="flex flex-wrap items-center gap-1.5">
                @include('live._state')
                <x-ui.badge color="neutral">{{ $class->audienceLabel() }}</x-ui.badge>
            </div>
            <p class="mt-2 font-bold text-ink">@if ($href && ! $away)<a href="{{ $href }}" class="tap-title hover:text-brand">{{ $class->title }}</a>@else{{ $class->title }}@endif</p>
            <p class="mt-1 text-sm text-muted">{{ dt_label($class->starts_at) }} · {{ $class->durationLabel() }}</p>
            @if (now()->lt($class->starts_at) && $class->phase() !== 'live')
                <p x-data="liveCountdown(@js($class->clock()))" x-show="left > 0" class="mt-1 text-sm font-semibold text-brand-strong tabular-nums" x-text="@js(__('live.starts_in_short')).replace(':t', short())"></p>
            @endif
        </div>
        @if ($away)
            <x-ui.button :href="$href" data-track="live_class_join" data-track-params='{"method":"link"}' target="_blank" rel="noopener noreferrer">{{ $class->actionLabel() }}</x-ui.button>
        @elseif ($href)
            <x-ui.button :href="$href" :variant="$open ? 'primary' : 'secondary'">{{ $class->actionLabel() }}</x-ui.button>
        @elseif ($access !== 'staff')
            <a href="#join" class="grid size-9 shrink-0 place-items-center rounded-full border border-line text-muted hover:border-brand/40 hover:text-brand" title="{{ __('public.course_locked_label') }}">
                <x-ui.icon name="lock" class="w-4 h-4" /><span class="sr-only">{{ __('public.course_locked_label') }}</span></a>
        @endif
    </div>
</x-ui.card>
