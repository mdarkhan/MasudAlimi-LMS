{{-- The working part of a live class: countdown, live audio, video, join button. Used by the class's own page (_stage) and by
     a course's class (courses/_lesson-media). $class; $joinUrl = the student's join route or null. --}}
@php
    use App\Models\LiveClass;
    $state = $class->stateAt();
    $open = $state === LiveClass::OPEN;
    $video = $open || $class->hasRecording() ? $class->youtubeId() : null;
    $waiting = $open && ! $class->isAudio() && ! $class->url;
    $before = $state === LiveClass::UPCOMING || ($open && now()->lt($class->starts_at));
@endphp
@if ($before || $waiting)
    @php
        $clock = ['now' => (int) now()->getTimestampMs(), 'starts' => (int) $class->starts_at->getTimestampMs(),
            'opens' => $open ? null : (int) $class->opensAt()->getTimestampMs(), 'waiting' => $waiting,
            'units' => ['d' => __('live.unit_d'), 'h' => __('live.unit_h'), 'm' => __('live.unit_m'), 's' => __('live.unit_s')]];
    @endphp
    <div x-data="liveCountdown(@js($clock))" class="mt-6 rounded-2xl border border-line bg-surface-raised p-5 text-center">
        @if ($before)
            <div x-show="left > 0">
                <p class="text-sm font-semibold text-muted">{{ __('live.starts_in') }}</p>
                <div class="mt-3 flex justify-center gap-2 sm:gap-3" role="timer">
                    <template x-for="p in parts()" :key="p.k">
                        <span class="min-w-16 rounded-xl border border-line bg-card px-2 py-2.5">
                            <span class="block text-2xl font-black text-ink tabular-nums" x-text="p.n"></span>
                            <span class="block text-xs text-muted" x-text="p.label"></span>
                        </span>
                    </template>
                </div>
            </div>
        @endif
        <p class="mt-3 text-sm text-muted">{{ $waiting ? __('live.link_soon') : ($open ? '' : __('live.opens_note', ['n' => bn(LiveClass::JOIN_BEFORE_MINUTES)])) }}</p>
    </div>
@endif

@if ($video)
    <div class="mt-6 overflow-hidden rounded-2xl border border-line bg-black shadow-sm">
        <div class="relative w-full" style="padding-bottom:56.25%">
            <iframe src="https://www.youtube-nocookie.com/embed/{{ $video }}?rel=0&playsinline=1" title="{{ $class->title }}"
                    referrerpolicy="strict-origin-when-cross-origin" class="absolute inset-0 h-full w-full"
                    allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>
        </div>
    </div>
@elseif ($open && $class->isAudio())
    @include('live._audio')
@elseif ($open && $class->url && $joinUrl)
    <div class="mt-6 text-center">
        <x-ui.button :href="$joinUrl" data-track="live_class_join" data-track-params='{"method":"link"}' size="lg" target="_blank" rel="noopener noreferrer" data-no-progress><x-ui.icon name="video" class="w-5 h-5" /> {{ __('live.join') }}</x-ui.button>
        <p class="mt-3 text-sm text-muted">{{ __('live.rejoin_note') }}</p>
    </div>
@elseif ($state === LiveClass::ENDED || $state === LiveClass::CANCELLED)
    <p class="mt-6 rounded-2xl border border-line bg-surface-raised p-5 text-center text-sm font-semibold text-ink">{{ __('live.is_'.$state) }}</p>
@endif
