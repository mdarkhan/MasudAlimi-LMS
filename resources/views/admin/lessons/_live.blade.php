{{-- A course's class held live (owner 2026-12-24). Shown when "live" is chosen in admin/lessons/_form. $lesson, $live, $liveReady, $recordReady, $recordDefault --}}
@php
    $audience = old('live_audience', $live->audience ?? 'course') === 'public' ? 'public' : 'course';
    $liveUrl = (string) old('live_url', $live?->url);
    $liveCfg = ['mode' => old('live_mode', $live->mode ?? ($liveReady ? 'audio' : 'link')), 'target' => $audience, 'url' => $liveUrl,
        'duration' => (string) old('live_duration', $live ? $live->durationMinutes() : 60), 'repeat' => false, 'links' => (object) []];
    $liveRecord = session()->hasOldInput() ? old('live_record') : ($live->record ?? $recordDefault);
    $liveMail = session()->hasOldInput() ? old('live_send_email') : ($live->send_email ?? true);
@endphp
<x-ui.card>
    <div x-data="liveForm(@js($liveCfg))" class="space-y-5">
        @if ($live)
            <div class="flex flex-wrap items-center gap-3">
                @include('live._state', ['class' => $live])
                <span class="text-sm text-muted">{{ dt_label($live->starts_at) }}</span>
                @if ($live->isAudio())<x-ui.button :href="route('admin.live-classes.studio', $live)" size="sm"><x-ui.icon name="microphone" class="w-4 h-4" /> {{ __('live.go_studio') }}</x-ui.button>@endif
            </div>
            @if ($live->audience === 'public')
                <div><p class="mb-1.5 text-sm font-semibold text-ink">{{ __('live.public_link') }}</p>@include('live._public-link', ['class' => $live])</div>
            @endif
        @endif
        @include('admin.live-classes._method', ['prefix' => 'live_', 'audioReady' => $liveReady, 'url' => $liveUrl])
        @include('admin.live-classes._timing', ['prefix' => 'live_', 'class' => $live])
        <div x-show="mode === 'audio'" x-cloak class="space-y-1.5">
            <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" name="live_record" value="1" @checked($liveRecord) class="rounded border-line text-brand"> {{ __('live.record') }}</label>
            <p class="text-xs {{ $recordReady ? 'text-muted' : 'text-danger' }}">{{ __($recordReady ? 'live.record_hint' : 'live.record_not_ready') }}</p>
        </div>
        <fieldset>
            <legend class="mb-1.5 text-sm font-semibold text-ink">{{ __('live.who') }}</legend>
            <div class="flex flex-wrap gap-x-6 gap-y-2">
                @foreach (['course', 'public'] as $who)
                    <label class="inline-flex items-center gap-2 text-sm text-ink"><input type="radio" name="live_audience" value="{{ $who }}" x-model="target" @checked($audience === $who) class="border-line text-brand"> {{ __('live.who_'.$who) }}</label>
                @endforeach
            </div>
            @error('live_audience')<p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>@enderror
        </fieldset>
        <div class="space-y-2">
            <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" name="live_send_email" value="1" @checked($liveMail) class="rounded border-line text-brand"> {{ __('live.send_email') }}</label>
            @include('admin.live-classes._mail-hint')
            <p class="text-xs text-muted">{{ __('live.lesson_reminder') }}</p>
        </div>
    </div>
</x-ui.card>
