{{-- Hearing our own live audio: it begins by itself (owner 2026-12-29), no account anywhere else. $class (open, mode audio) --}}
@php
    $air = $class->onAir();
    $audioCfg = ['id' => $class->id, 'statusUrl' => route('live.status', $class), 'listenUrl' => route('live.listen', $class), 'onAir' => $air,
        'title' => $class->title, 'artist' => __('live.service_audio'),
        'presenceUrl' => auth()->check() && \App\Support\Features::on('presence') && $class->lesson_id ? route('student.live.presence', $class) : null];
@endphp
<div x-data="liveAudio(@js($audioCfg))" class="mt-6 rounded-2xl border border-line bg-surface-raised p-6 text-center">
    <audio x-ref="audio" autoplay playsinline></audio>
    <span class="mx-auto grid size-16 place-items-center rounded-full transition-colors"
          :class="state === 'playing' ? 'bg-rose-600 text-white' : 'bg-brand-tint text-brand'">
        <x-ui.icon name="volume" class="w-7 h-7" x-show="state === 'playing'" x-cloak />
        <x-ui.icon name="microphone" class="w-7 h-7" x-show="state !== 'playing'" />
    </span>
    <p class="mt-3 font-semibold text-ink" role="status" aria-live="polite">
        <span x-show="state === 'waiting' && ! heard" @if ($air) x-cloak @endif>{{ __('live.listen_waiting') }}</span>
        <span x-show="state === 'waiting' && heard" x-cloak>{{ __('live.listen_again') }}</span>
        <span x-show="['idle', 'blocked'].includes(state)" x-cloak>{{ __('live.listen_ready') }}</span>
        <span x-show="state === 'connecting'" @unless ($air) x-cloak @endunless>{{ __('live.listen_connecting') }}</span>
        <span x-show="state === 'playing'" x-cloak>{{ __('live.listen_on') }}</span>
        <span x-show="state === 'failed'" x-cloak class="text-danger">{{ __('live.listen_failed') }}</span>
        <span x-show="state === 'removed'" x-cloak class="text-danger">{{ __('live.listen_removed') }}</span>
        <span x-show="state === 'ended'" x-cloak>{{ __('live.is_ended') }}</span>
    </p>
    {{-- The ustaz's হাজিরা ডাক (owner 2027-01-01): a button for a few minutes, only for this course's students. --}}
    <div x-show="call" x-cloak class="mx-auto mt-4 max-w-sm rounded-xl border border-brand/40 bg-brand-tint p-4" role="status" aria-live="polite">
        <template x-if="call && ! call.answered">
            <div>
                <p class="text-sm font-semibold text-ink">{{ __('presence.call_prompt') }}</p>
                <x-ui.button size="lg" class="mt-3 w-full" x-bind:disabled="answering" @click="answerCall()"><x-ui.icon name="check" class="w-5 h-5" /> {{ __('presence.call_button') }}</x-ui.button>
            </div>
        </template>
        <p x-show="call && call.answered" class="text-sm font-bold text-brand-strong">{{ __('presence.call_done') }}</p>
    </div>
    <div x-show="state === 'playing'" x-cloak class="mx-auto mt-4 max-w-sm">@include('live._wave', ['attrs' => ':class="{ \'is-plain\': plain }"'])</div>
    <div class="mt-4 empty:hidden">
        <x-ui.button size="lg" x-show="['idle', 'failed'].includes(state)" x-cloak @click="listen()"><x-ui.icon name="volume" class="w-5 h-5" /> {{ __('live.listen') }}</x-ui.button>
        <x-ui.button size="lg" x-show="state === 'blocked' || (needsTap && ['waiting', 'connecting'].includes(state))" x-cloak @click="touched()"><x-ui.icon name="volume" class="w-5 h-5" /> {{ __('live.listen_blocked') }}</x-ui.button>
        <x-ui.button variant="secondary" x-show="state === 'playing'" x-cloak @click="stop()">{{ __('live.listen_stop') }}</x-ui.button>
    </div>
</div>
