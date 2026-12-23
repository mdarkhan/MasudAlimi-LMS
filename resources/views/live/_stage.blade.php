{{-- One live class: countdown, join button, player or recording. Shared by the student page and the public page.
     $class; $joinUrl = the student's join route (null on the public page: YouTube or our own audio).
     The Meet / Zoom link itself is never printed here. --}}
@php $state = $class->stateAt(); @endphp
<x-ui.card>
    <div class="flex flex-wrap items-center gap-2 mb-3">
        @include('live._state')
        <x-ui.badge color="brand">{{ $class->audienceLabel() }}</x-ui.badge>
    </div>
    <h1 class="text-2xl font-black text-ink">{{ $class->title }}</h1>
    <p class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted">
        <span class="inline-flex items-center gap-1.5"><x-ui.icon name="calendar" class="w-4 h-4" />{{ dt_label($class->starts_at) }}</span>
        <span class="inline-flex items-center gap-1.5"><x-ui.icon name="clock" class="w-4 h-4" />{{ $class->durationLabel() }}</span>
        @if ($class->provider() && $state !== \App\Models\LiveClass::CANCELLED)
            <span class="inline-flex items-center gap-1.5"><x-ui.icon :name="$class->isAudio() ? 'microphone' : 'video'" class="w-4 h-4" />{{ __('live.service_'.$class->provider()) }}</span>
        @endif
    </p>
    @if ($class->note)<p class="mt-4 whitespace-pre-line text-sm leading-relaxed text-ink">{{ $class->note }}</p>@endif

    @include('live._player')
</x-ui.card>
