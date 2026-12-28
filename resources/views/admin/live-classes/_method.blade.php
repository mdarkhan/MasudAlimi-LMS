{{-- How a live class is held: our own audio, or a video link. Inside liveForm(). $prefix ('' or 'live_'), $audioReady, $url --}}
@php $services = collect(['meet', 'zoom', 'youtube', 'other'])->mapWithKeys(fn ($s) => [$s => __('live.service_'.$s)]); @endphp
<div class="space-y-1.5">
    <p class="text-sm font-semibold text-ink">{{ __('live.mode') }}</p>
    <input type="hidden" name="{{ $prefix }}mode" value="link" :value="mode">
    <div class="segmented flex w-full sm:w-80">
        <button type="button" @click="mode = 'audio'" :aria-current="mode === 'audio' ? 'true' : 'false'" class="segmented-item flex-1 !text-sm py-1.5"><x-ui.icon name="microphone" class="w-4 h-4 inline -mt-0.5" /> {{ __('live.mode_audio') }}</button>
        <button type="button" @click="mode = 'link'" :aria-current="mode === 'link' ? 'true' : 'false'" class="segmented-item flex-1 !text-sm py-1.5"><x-ui.icon name="video" class="w-4 h-4 inline -mt-0.5" /> {{ __('live.mode_video') }}</button>
    </div>
    @error($prefix.'mode')<p class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
</div>

<div x-show="mode === 'audio'" x-cloak>
    @if ($audioReady)
        <p class="text-sm text-muted">{{ __('live.audio_hint') }}</p>
    @else
        <x-ui.alert type="warning">{{ __('live.audio_not_ready') }}
            @if (auth()->user()?->hasPermission('audio_storage.manage'))<a href="{{ route('admin.audio-storage.index').'#live-audio' }}" class="font-semibold underline">{{ __('live.setup_open') }}</a>@endif
        </x-ui.alert>
    @endif
</div>

<div x-show="mode === 'link'" @if ($errors->has($prefix.'mode')) x-cloak @endif class="space-y-3">
    <x-ui.field :label="__('live.link')" :name="$prefix.'url'">
        <x-ui.input type="url" :name="$prefix.'url'" dir="ltr" maxlength="1000" placeholder="https://" x-model="url" :value="$url" />
        <p class="text-xs text-muted" x-show="! service">{{ __('live.link_hint') }}</p>
        <p class="text-xs font-semibold text-brand" x-show="service" x-cloak x-text="@js($services)[service]"></p>
        <p class="text-xs text-muted" x-show="target === 'public' && service !== 'youtube'" x-cloak>{{ __('live.link_public_hint') }}</p>
        @foreach (['meet', 'zoom'] as $s)
            <p class="text-xs text-ink" x-show="overLimit === '{{ $s }}'" x-cloak>{{ __('live.limit_'.$s) }}</p>
        @endforeach
        <p class="text-xs text-muted" x-show="target !== 'public'">{{ __('live.video_hint') }}</p>
    </x-ui.field>
    <details class="rounded-xl border border-line bg-surface-raised px-4 py-3">
        <summary class="cursor-pointer py-1.5 text-sm font-semibold text-ink">{{ __('live.youtube_how') }}</summary>
        <ol class="mt-3 list-decimal space-y-2 ps-5 text-sm text-ink">
            @foreach (__('live.youtube_steps') as $step)<li>{{ $step }}</li>@endforeach
        </ol>
        <x-ui.button href="https://studio.youtube.com" target="_blank" rel="noopener noreferrer" size="sm" variant="secondary" class="mt-3"><x-ui.icon name="video" class="w-4 h-4" /> {{ __('live.youtube_open') }}</x-ui.button>
    </details>
</div>
