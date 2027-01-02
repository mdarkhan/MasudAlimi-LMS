{{-- The ustaz speaks from here (owner 2026-12-24). $class (mode audio), $configured, $canRecord (storage is set up), $kbps --}}
@php
    use App\Models\LiveClass;
    $state = $class->stateAt();
    $open = $state === LiveClass::OPEN;
    $studioCfg = ['startUrl' => route('admin.live-classes.studio.start', $class), 'beatUrl' => route('admin.live-classes.studio.beat', $class), 'endConfirm' => __('live.end_confirm'),
        'extendUrl' => route('admin.live-classes.studio.extend', $class), 'classId' => $class->id, 'now' => now()->getTimestampMs(),
        'ends' => $class->ends_at?->getTimestampMs(), 'sharp' => $class->endsSharp(), 'record' => $class->isRecorded() && $canRecord, 'kbps' => $kbps, 'go' => (bool) session('go_live'),
        'cap' => $class->starts_at->copy()->addHours(\App\Services\Live\LiveBroadcastService::MAX_HOURS)->getTimestampMs()];
@endphp
<x-layout.admin :title="$class->title" :heading="__('live.studio')">
    @php $talk = $class->showsComments(); @endphp
    <div @class(['lc-beside' => $talk])>
    <div class="min-w-0 max-w-2xl space-y-5">
        <x-ui.card>
            <h2 class="text-xl font-black text-ink">{{ $class->title }}</h2>
            <p class="mt-1 text-sm text-muted">{{ dt_label($class->starts_at) }} · {{ $class->durationLabel() }} · {{ $class->audienceLabel() }}</p>

            @if (! $configured)
                <x-ui.alert type="warning" class="mt-5">{{ __('live.audio_not_ready') }}
                    @if (auth()->user()->hasPermission('audio_storage.manage'))<a href="{{ route('admin.audio-storage.index').'#live-audio' }}" class="font-semibold underline">{{ __('live.setup_open') }}</a>@endif
                </x-ui.alert>
            @elseif ($state === LiveClass::UPCOMING)
                @include('live._player', ['joinUrl' => null, 'note' => 'live.studio_early'])
                <form method="POST" action="{{ route('admin.live-classes.start-now', $class) }}" class="mt-5 text-center" data-confirm="{{ __('live.start_now_confirm', ['time' => dt_label($class->starts_at)]) }}">
                    @csrf @method('PUT')
                    <x-ui.button type="submit" size="lg"><x-ui.icon name="microphone" class="w-5 h-5" /> {{ __('live.start_now') }}</x-ui.button>
                </form>
            @elseif ($open)
                <div x-data="liveStudio(@js($studioCfg))" class="mt-6 rounded-2xl border border-line bg-surface-raised p-4 text-center sm:p-6">
                    {{-- Until the ustaz is live: how long is left, then that it is time. --}}
                    <div x-data="liveCountdown(@js($class->clock()))" x-show="! on && ! busy" class="mb-6">
                        <div x-show="left > 0" @if (now()->gte($class->starts_at)) x-cloak @endif>@include('live._countdown')</div>
                        <p x-show="left === 0" @if (now()->lt($class->starts_at)) x-cloak @endif class="rounded-xl bg-brand-tint px-4 py-3 font-bold text-brand-strong" role="status">{{ __('live.time_is_now') }}</p>
                    </div>
                    <span class="mx-auto grid size-20 place-items-center rounded-full transition-colors" :class="state === 'live' && ! muted ? 'bg-rose-600 text-white' : 'bg-brand-tint text-brand'">
                        <x-ui.icon name="microphone" class="w-9 h-9" />
                    </span>
                    <p class="mt-4 text-lg font-bold text-ink" role="status" aria-live="polite">
                        <span x-show="state === 'off' && ! problem">{{ __('live.studio_ready') }}</span>
                        @foreach (['asking', 'connecting', 'live', 'reconnecting'] as $s)
                            <span x-show="state === '{{ $s }}'" x-cloak>{{ __('live.studio_'.$s) }}</span>
                        @endforeach
                        @foreach (['denied', 'nomic', 'unsupported', 'service', 'busy', 'taken', 'closed'] as $p)
                            <span x-show="state === 'off' && problem === '{{ $p }}'" x-cloak class="text-danger">{{ __('live.problem_'.$p) }}</span>
                        @endforeach
                    </p>
                    <p x-show="on" x-cloak class="mt-1 text-2xl font-black text-ink tabular-nums" x-text="time"></p>
                    @if ($class->isRecorded())
                        <p x-show="recording" x-cloak class="mt-1 inline-flex items-center gap-1.5 text-sm font-semibold text-ink"><span class="size-2 rounded-full bg-rose-600 motion-safe:animate-pulse" aria-hidden="true"></span> {{ __('live.rec_on') }}</p>
                        <p x-show="recordFailed" x-cloak role="alert" class="mt-2 text-sm font-semibold text-danger">{{ __('live.rec_trouble') }}</p>
                        @if (! $canRecord)<p class="mt-2 text-sm font-semibold text-danger">{{ __('live.record_not_ready') }}</p>
                        @elseif ($hoursLeft < 5)<p class="mt-2 text-sm font-semibold text-danger">{{ __('live.rec_low_space', ['h' => bn($hoursLeft)]) }}</p>@endif
                        <p x-show="oddFormat" x-cloak class="mt-2 text-sm font-semibold text-danger">{{ __('live.rec_odd_format') }}</p>
                    @endif
                    <div x-show="on && sharp && left !== null && left <= 5" x-cloak role="alert" class="mx-auto mt-4 max-w-sm rounded-xl border border-line bg-surface p-4">
                        <p class="text-sm font-semibold text-ink" x-text="$el.dataset.text.replace(':n', digits(Math.max(1, left)))" data-text="{{ __('live.time_nearly') }}"></p>
                        <x-ui.button size="sm" class="mt-3" x-bind:disabled="extending" @click="extend()">{{ __('live.time_extend') }}</x-ui.button>
                    </div>
                    <p x-show="on && capLeft <= 5" x-cloak role="alert" class="mt-3 text-sm font-semibold text-danger" x-text="$el.dataset.text.replace(':n', digits(Math.max(1, capLeft)))" data-text="{{ __('live.cap_nearly', ['h' => bn(\App\Services\Live\LiveBroadcastService::MAX_HOURS)]) }}"></p>
                    <p x-show="on && ! sharp && left !== null && left <= 0" x-cloak class="mt-2 text-sm text-muted">{{ __('live.time_over') }}</p>

                    <div x-show="on || busy" x-cloak class="mx-auto mt-5 max-w-sm">
                        <div role="meter" aria-label="{{ __('live.studio_level') }}" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="level">@include('live._wave')</div>
                        <p class="mt-2 text-xs text-muted" x-show="! silent && ! muted">{{ __('live.studio_level') }}</p>
                        <p class="mt-2 text-sm font-semibold text-danger" x-show="silent" x-cloak role="alert">{{ __('live.studio_silent') }}</p>
                        <p class="mt-2 text-sm font-semibold text-danger" x-show="muted" x-cloak>{{ __('live.studio_muted') }}</p>
                    </div>

                    <div class="mt-6 flex flex-wrap justify-center gap-3">
                        <x-ui.button size="lg" x-show="state === 'off' && ! ['busy', 'taken', 'closed'].includes(problem)" @click="start()"><x-ui.icon name="microphone" class="w-5 h-5" /> <span x-text="problem ? @js(__('live.studio_restart')) : @js(__('live.studio_start'))">{{ __('live.studio_start') }}</span></x-ui.button>
                        <x-ui.button size="lg" x-show="state === 'off' && ['busy', 'taken'].includes(problem)" x-cloak @click="start(true)">{{ __('live.take_over') }}</x-ui.button>
                        <x-ui.button size="lg" variant="secondary" x-show="on" x-cloak @click="mute()"><x-ui.icon name="microphone" class="w-5 h-5" x-show="muted" /><x-ui.icon name="microphone-off" class="w-5 h-5" x-show="! muted" /> <span x-text="muted ? @js(__('live.unmute')) : @js(__('live.mute'))"></span></x-ui.button>
                        <x-ui.button size="lg" variant="danger" x-show="on" x-cloak @click="end()">{{ __('live.end') }}</x-ui.button>
                    </div>
                    @php
                        $callCourse = $class->lesson?->course ?? $class->course;
                        $callOn = \App\Support\Features::on('presence') && $class->lesson_id && $callCourse?->presence_on && $callCourse?->presence_live_call;
                    @endphp
                    @if ($callOn)
                        {{-- হাজিরা ডাক (owner 2027-01-01): listeners get a "হাজিরা দিন" button for a few minutes. --}}
                        <div x-show="on" x-cloak class="mx-auto mt-5 max-w-sm rounded-xl border border-line bg-surface p-4"
                             x-data="{ until: @js($class->presence_call_until?->getTimestampMs()), tick: Date.now(), busy: false, failed: false,
                                       get left() { return this.until ? Math.max(0, Math.ceil((this.until - this.tick) / 1000)) : 0 },
                                       async call() {
                                           if (this.busy) return; this.busy = true; this.failed = false;
                                           try {
                                               const r = await fetch(@js(route('admin.live-classes.presence-call', $class)), { method: 'POST', credentials: 'same-origin',
                                                   headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
                                               if (! r.ok) throw new Error(); this.until = (await r.json()).until;
                                           } catch { this.failed = true } finally { this.busy = false }
                                       } }"
                             x-init="setInterval(() => tick = Date.now(), 1000)">
                            <p class="text-sm font-semibold text-ink">{{ __('presence.call_studio_title') }}</p>
                            <p class="mt-1 text-xs text-muted">{{ __('presence.call_studio_hint', ['n' => bn(\App\Services\Attendance\PresenceService::CALL_MINUTES)]) }}</p>
                            <x-ui.button class="mt-3 w-full" x-show="left === 0" x-bind:disabled="busy" @click="call()"><x-ui.icon name="checklist" class="w-5 h-5" /> {{ __('presence.call_start') }}</x-ui.button>
                            <p x-show="left > 0" class="mt-3 text-sm font-bold text-brand-strong" role="status"
                               x-text="$el.dataset.text.replace(':s', String(left).replace(/[0-9]/g, d => @js(app()->getLocale() === 'en') ? d : '০১২৩৪৫৬৭৮৯'[d]))" data-text="{{ __('presence.call_open') }}"></p>
                            <p x-show="failed" x-cloak class="mt-2 text-sm font-semibold text-danger" role="alert">{{ __('presence.call_failed') }}</p>
                        </div>
                    @endif
                    <p x-show="on && ! awake" x-cloak role="alert" class="mt-5 text-sm font-semibold text-danger">{{ __('live.studio_not_awake') }}</p>
                    <p x-show="! on || awake" class="mt-5 text-xs text-muted">{{ __('live.studio_keep_open') }}</p>
                    <form x-ref="end" method="POST" action="{{ route('admin.live-classes.end', $class) }}" class="hidden">@csrf @method('PUT')<input type="hidden" name="to" value="list"></form>
                </div>
            @else
                <p class="mt-6 rounded-2xl border border-line bg-surface-raised p-5 text-center text-sm font-semibold text-ink">{{ __('live.is_'.$state) }}</p>
            @endif
        </x-ui.card>
        @if ($open && $configured)@include('admin.live-classes._people')@endif
        @if ($class->isRecorded() && $class->lesson && in_array($state, [LiveClass::OPEN, LiveClass::ENDED], true))
            {{-- While the class is open only a device that was taken over sends its part; the card itself comes afterwards. --}}
            @include('admin.live-classes._recordings', ['lesson' => $class->lesson, 'auto' => ! $open])
            @if (! $open)<x-ui.button :href="route('admin.lessons.edit', $class->lesson)" variant="secondary">{{ __('live.rec_open_lesson') }}</x-ui.button>@endif
        @endif
        @if ($class->audience === LiveClass::AUDIENCE_PUBLIC && in_array($state, [LiveClass::UPCOMING, LiveClass::OPEN], true))
            <x-ui.card><p class="mb-2 text-sm font-semibold text-ink">{{ __('live.public_link') }}</p>@include('live._public-link')</x-ui.card>
        @endif
    </div>
    @if ($talk)@include('live._comments')@endif
    </div>
</x-layout.admin>
