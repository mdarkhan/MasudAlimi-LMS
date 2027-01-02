{{-- A lesson's video / audio (shared by the student lesson page and the public free-class page).
     Needs $lesson (with course + audioFile) and $audioUrl (R2 or direct link, or null). --}}
{{-- Warm up the connection to Google Drive for this lesson's own player; other pages do not need it. --}}
@if ($lesson->media_provider === 'google_drive')
    @push('head')
        <link rel="preconnect" href="https://drive.google.com">
    @endpush
@endif
{{-- Held live (owner 2026-12-24): countdown, then the live class itself. A free class's visitor without access to the course sees
     it only when it is open to everyone. --}}
@if ($live = $lesson->activeLive())
    <x-ui.on-time name="lesson-live" :at="$live->nextStageChangeAt()" :every="$live->phase() === 'waiting' ? 30 : null">
    @php $mine = auth()->user()?->isStudent() && auth()->user()->canAccessCourse($lesson->course_id); @endphp
    <div class="mt-5 flex flex-wrap items-center gap-2 text-sm text-muted">@include('live._state', ['class' => $live]) {{ dt_label($live->starts_at) }}</div>
    @if ($mine || $live->audience === \App\Models\LiveClass::AUDIENCE_PUBLIC)
        @include('live._player', ['class' => $live, 'joinUrl' => $mine ? route('student.live.join', $live) : null])
        @if ($live->showsComments())<div class="mt-5">@include('live._comments', ['class' => $live])</div>@endif
    @else
        <p class="mt-4 rounded-2xl border border-line bg-surface-raised p-5 text-center text-sm font-semibold text-ink">{{ __('live.students_only') }}</p>
    @endif
    </x-ui.on-time>
@endif
{{-- Video (YouTube) --}}
{{-- $listenUrl (student page, হাজিরা on): the player reports what really played, for হাজিরা and the class's done tick. --}}
@php
    $listenUrl ??= null;
    $trackVideo = $listenUrl && $lesson->measurableKind() === 'video';
@endphp
@if ($lesson->youtubeEmbedUrl())
    <div class="mt-5 rounded-2xl overflow-hidden border border-line shadow-sm bg-black"
         @if ($trackVideo) x-data="youtubeTracker(@js(['url' => $listenUrl]))" @endif>
        <div class="relative w-full" style="padding-bottom:56.25%">
            <iframe @if ($trackVideo) x-ref="frame" @endif
                src="{{ $lesson->youtubeEmbedUrl() }}?rel=0&playsinline=1{{ $lesson->youtubeStart() ? '&start='.$lesson->youtubeStart() : '' }}{{ $trackVideo ? '&enablejsapi=1&origin='.urlencode(url('/')) : '' }}"
                referrerpolicy="strict-origin-when-cross-origin"
                class="absolute inset-0 w-full h-full"
                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share; fullscreen"
                allowfullscreen
                loading="lazy"
                title="{{ $lesson->title }}"
            ></iframe>
        </div>
    </div>
@endif

{{-- Audio uploaded to Cloudflare R2: the site's own player (fast start, seek, ±15 s, speed,
     remembers where the student stopped). --}}
@if ($audioUrl)
    <div class="{{ $lesson->youtubeEmbedUrl() ? 'mt-4' : 'mt-5' }}"
         x-data="audioPlayer(@js(['key' => 'lesson-audio-'.$lesson->id, 'seconds' => $lesson->audioFile?->duration_seconds, 'title' => $lesson->title, 'artist' => $lesson->course->title, 'listenUrl' => $listenUrl && $lesson->measurableKind() === 'audio' ? $listenUrl : null]))">
        <audio x-ref="audio" src="{{ $audioUrl }}" preload="metadata"></audio>
        <div class="rounded-2xl border border-line bg-surface-raised p-4 sm:p-5">
            <div class="flex items-center gap-4">
                <button type="button" @click="toggle()" :aria-label="playing ? @js(__('media.pause')) : @js(__('media.play'))"
                        class="press relative grid place-items-center size-14 rounded-full bg-brand text-brand-ink shadow-md shrink-0">
                    <svg x-show="!playing && !loading" viewBox="0 0 24 24" class="w-6 h-6 translate-x-0.5" fill="currentColor"><path d="M8 5.5v13a1 1 0 0 0 1.5.86l10.5-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5Z"/></svg>
                    <svg x-show="playing && !loading" x-cloak viewBox="0 0 24 24" class="w-6 h-6" fill="currentColor"><rect x="6" y="5" width="4" height="14" rx="1.2"/><rect x="14" y="5" width="4" height="14" rx="1.2"/></svg>
                    <span x-show="loading" x-cloak class="w-6 h-6 rounded-full border-2 border-brand-ink/30 border-t-brand-ink animate-spin"></span>
                </button>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold text-ink flex items-center gap-1.5"><x-ui.icon name="volume" class="w-4 h-4 text-brand" /> {{ __('lessons.audio') }}</p>
                    <input type="range" min="0" max="1000" step="1" class="audio-range w-full mt-2.5"
                           :value="Math.round(percent * 10)" @input="seek($event)" :style="`--p: ${percent}%`" aria-label="{{ __('media.seek') }}">
                    <div class="flex justify-between text-xs text-muted tabular-nums mt-1">
                        <span x-text="time(current)"></span>
                        <span x-text="time(duration)"></span>
                    </div>
                </div>
            </div>
            <div class="flex items-center justify-center gap-2 mt-3">
                <button type="button" @click="skip(-15)" class="press inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-sm font-semibold text-ink hover:bg-ink/5">
                    <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>{{ __('media.back15') }}
                </button>
                <button type="button" @click="cycleRate()" class="press rounded-full px-3 py-1.5 text-sm font-bold text-brand bg-brand-tint tabular-nums min-w-14" x-text="rateLabel()" aria-label="{{ __('media.speed') }}"></button>
                <button type="button" @click="skip(15)" class="press inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-sm font-semibold text-ink hover:bg-ink/5">
                    {{ __('media.fwd15') }}<svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>
                </button>
            </div>
            <div x-show="resumeAt > 0 && !playing" x-cloak class="mt-3 flex flex-wrap items-center justify-center gap-2 text-xs text-muted">
                <span>{{ __('media.resume_from') }} <span class="font-semibold text-ink tabular-nums" x-text="time(resumeAt)"></span></span>
                <button type="button" @click="startOver()" class="tap font-semibold text-brand hover:underline">{{ __('media.start_over') }}</button>
            </div>
            <p x-show="failed" x-cloak class="mt-3 text-center text-sm text-danger">{{ __('media.play_failed') }}</p>
        </div>
    </div>
@endif

{{-- Audio (Google Drive / external). Google Drive files can't be streamed
     into a native <audio> element (Drive serves no direct, CORS-friendly
     media URL), so we embed Drive's own player. --}}
@if ($lesson->embedUrl() && ! $audioUrl)
    <div class="{{ $lesson->youtubeEmbedUrl() ? 'mt-4' : 'mt-5' }}">
        <div class="flex items-center gap-2 mb-2">
            <x-ui.icon name="volume" class="w-4 h-4 text-brand" />
            <span class="text-sm font-semibold text-ink">{{ __('lessons.audio') }}</span>
        </div>
        {{-- Google Drive's own player (play button, waveform, timestamp) needs
             more vertical room than it looks like at a glance — too short an
             iframe clips it against the box edge instead of scaling it down.
             No `loading="lazy"` — this section is visible without scrolling on
             most screens, so lazy-loading only adds delay, not savings. The
             spinner overlay covers Drive's own real (not fully controllable)
             load time with feedback instead of a blank box. --}}
        <div x-data="{ loaded: false }" class="relative rounded-xl overflow-hidden border border-line bg-surface-raised">
            <div x-show="!loaded" x-transition.opacity class="absolute inset-0 grid place-items-center bg-surface-raised">
                <span class="w-6 h-6 rounded-full border-2 border-line border-t-brand animate-spin"></span>
            </div>
            <iframe src="{{ $lesson->embedUrl() }}" @load="loaded = true" class="block w-full h-52" allow="autoplay" title="{{ __('lessons.audio') }}"></iframe>
        </div>
    </div>
    @if ($lesson->media_url)
        @if ($lesson->media_provider === 'google_drive')
            <p class="mt-2 text-xs text-muted">{{ __('lessons.audio_not_playing_hint') }}</p>
        @endif
        <x-ui.button :href="$lesson->media_url" target="_blank" rel="noopener" variant="secondary" class="mt-2 w-full">
            <x-ui.icon name="download" class="w-4 h-4" /> {{ $lesson->media_provider === 'google_drive' ? __('lessons.open_in_drive') : __('lessons.open_link') }}
        </x-ui.button>
    @endif
@endif
