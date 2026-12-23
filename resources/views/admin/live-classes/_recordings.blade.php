{{-- Recordings of a course's live audio class: asks whether to upload what is still on this device, then listen, publish or delete.
     Used by the studio and the lesson's edit page. $lesson, $class (the live class), $auto (the class is over: ask by itself, and say so when nothing came) --}}
@php
    $storage = app(\App\Services\Media\AudioStorageService::class);
    $recordings = $lesson->recordings()->get();
    $cfg = ['classId' => $class->id, 'auto' => $auto, 'name' => \App\Support\Slug::latin($lesson->title, 'recording', 40),
        'discardConfirm' => __('live.rec_discard_confirm'),
        'store' => route('admin.live-recordings.store', $class),
        'complete' => route('admin.audio-uploads.complete', '__ID__'), 'cancel' => route('admin.audio-uploads.destroy', '__ID__')];
@endphp
<div x-data="liveRecording(@js($cfg))" @live-recording-check.window="check()" id="recording">
    @error('recording')<x-ui.alert type="error" class="mb-4">{{ $message }}</x-ui.alert>@enderror
    <div x-show="state === 'ask'" x-cloak role="status" class="mb-5 rounded-2xl border border-line bg-surface-raised p-5">
        <p class="font-semibold text-ink">{{ __('live.rec_ask') }}</p>
        <p class="mt-1 text-sm text-muted tabular-nums" x-text="size"></p>
        <p class="mt-1 text-sm text-muted">{{ __('live.rec_ask_hint') }}</p>
        <div class="mt-4 flex flex-wrap gap-2">
            <x-ui.button size="sm" @click="send()"><x-ui.icon name="import" class="w-4 h-4" /> {{ __('live.rec_upload') }}</x-ui.button>
            <x-ui.button size="sm" variant="secondary" @click="discard()">{{ __('live.rec_discard') }}</x-ui.button>
        </div>
    </div>
    <p x-show="state === 'discarded'" x-cloak role="status" class="mb-5 rounded-2xl border border-line bg-surface-raised p-5 text-sm font-semibold text-ink">{{ __('live.rec_discarded') }}</p>
    <div x-show="busy" x-cloak role="status" class="mb-5 rounded-2xl border border-line bg-surface-raised p-5">
        <p class="font-semibold text-ink"><span x-show="state === 'preparing'">{{ __('live.rec_preparing') }}</span><span x-show="state === 'sending'">{{ __('live.rec_sending') }}</span></p>
        <div class="mt-3 h-2.5 overflow-hidden rounded-full bg-line/60" role="progressbar" aria-label="{{ __('live.rec_sending') }}" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="percent">
            <div class="h-full rounded-full bg-brand transition-[width]" :style="`width: ${percent}%`"></div>
        </div>
        <p class="mt-2 text-xs text-muted">{{ __('live.rec_keep_open') }}</p>
    </div>
    <div x-show="state === 'failed'" x-cloak role="alert" class="mb-5 rounded-2xl border border-line bg-surface-raised p-5">
        <p class="font-semibold text-danger">{{ __('live.rec_failed') }}</p>
        <p class="mt-1 text-sm text-ink" x-show="reason" x-text="reason"></p>
        <p class="mt-1 text-sm text-muted">{{ __('live.rec_failed_hint') }}</p>
        <div class="mt-4 flex flex-wrap gap-2">
            <x-ui.button size="sm" @click="send()">{{ __('live.rec_retry') }}</x-ui.button>
            <x-ui.button size="sm" variant="secondary" @click="save()"><x-ui.icon name="download" class="w-4 h-4" /> {{ __('live.rec_save') }}</x-ui.button>
            <x-ui.button size="sm" variant="ghost" class="text-danger" @click="discard()">{{ __('live.rec_discard') }}</x-ui.button>
        </div>
    </div>

    @if ($auto || $recordings->isNotEmpty())
    <x-ui.card x-show="state === 'idle' || {{ $recordings->count() }} > 0">
        <h2 class="font-bold text-ink">{{ __('live.rec_heading') }}</h2>
        @forelse ($recordings as $file)
            @php $published = $lesson->audio_file_id === $file->id; @endphp
            <div class="mt-4 rounded-2xl border border-line bg-surface-raised p-4">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <p class="text-sm font-semibold text-ink">{{ dt_label($file->recorded_at) }}</p>
                    <p class="text-xs text-muted">{{ collect([$file->durationLabel(), $file->sizeLabel()])->filter()->join(' · ') }}</p>
                    <x-ui.badge :color="$published ? 'success' : 'warning'">{{ __($published ? 'live.rec_state_on' : 'live.rec_state_off') }}</x-ui.badge>
                </div>
                @if ($storage->configured())
                    <audio controls preload="metadata" src="{{ $storage->playUrl($file) }}" class="mt-3 w-full" aria-label="{{ __('live.rec_heading') }}"></audio>
                @endif
                @unless ($published)
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <form method="POST" action="{{ route('admin.live-recordings.publish', $file) }}" @if ($lesson->audio_file_id || $lesson->media_url) data-confirm="{{ __('live.rec_replace_confirm') }}" @endif>@csrf @method('PUT')
                            <x-ui.button type="submit" size="sm">{{ __('live.rec_publish') }}</x-ui.button>
                        </form>
                        <form method="POST" action="{{ route('admin.live-recordings.destroy', $file) }}" data-confirm="{{ __('live.rec_delete_confirm') }}">@csrf @method('DELETE')
                            <x-ui.button type="submit" size="sm" variant="ghost" class="text-danger">{{ __('ui.delete') }}</x-ui.button>
                        </form>
                    </div>
                @endunless
            </div>
        @empty
            <p class="mt-2 text-sm text-muted">{{ __('live.rec_none') }}</p>
        @endforelse
    </x-ui.card>
    @endif
</div>
