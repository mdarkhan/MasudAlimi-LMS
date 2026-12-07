@php
    /** @var array $audio  from LessonController::audioContext() */
    $provider = old('media_provider', $lesson->media_provider ?? ($audio['configured'] ? 'r2' : 'google_drive'));
    $uploaderCfg = [
        'beginUrl' => route('admin.audio-uploads.store'),
        'completeUrl' => route('admin.audio-uploads.complete', ['media' => '__ID__']),
        'cancelUrl' => route('admin.audio-uploads.destroy', ['media' => '__ID__']),
        'csrf' => csrf_token(),
        'current' => $audio['current'],
        'maxBytes' => $audio['max_bytes'],
        'types' => $audio['types'],
        'corsOk' => $audio['cors_ok'],
        't' => [
            'wait' => __('media.wait_upload'),
            'badType' => __('media.bad_type', ['types' => implode(', ', $audio['types'])]),
            'tooBig' => __('media.too_big', ['max' => $audio['max_label']]),
            'failed' => __('media.upload_failed'),
            'offline' => __('media.offline'),
            'cors' => __('media.upload_failed_cors'),
            'hour' => __('media.hour'),
            'minute' => __('media.minute'),
        ],
    ];
@endphp

<x-ui.card>
    <div x-data="{ provider: @js($provider) }">
        <h3 class="font-bold text-ink mb-1 flex items-center gap-2"><x-ui.icon name="volume" class="w-4 h-4 text-brand" /> {{ __('lessons.audio') }}</h3>
        <p class="text-xs text-muted mb-4">{{ __('media.form_hint') }}</p>

        <input type="hidden" name="media_provider" :value="provider">
        <div class="segmented flex w-full mb-4">
            @foreach (['r2' => __('media.src_upload'), 'google_drive' => __('media.src_link'), 'none' => __('lessons.media_none')] as $val => $label)
                <button type="button" @click="provider = @js($val)"
                        :aria-current="(provider === @js($val) || (@js($val) === 'google_drive' && provider === 'external')) ? 'true' : 'false'"
                        class="segmented-item flex-1 !text-sm py-1.5">{{ $label }}</button>
            @endforeach
        </div>

        {{-- Upload to R2 --}}
        <div x-show="provider === 'r2'" x-cloak>
            @if (! $audio['configured'])
                <div class="rounded-2xl border border-dashed border-line p-5 text-center text-sm text-muted">
                    <x-ui.icon name="volume" class="w-7 h-7 mx-auto text-muted/70" />
                    <p class="mt-2">{{ __('media.form_not_ready') }}</p>
                    @if (auth()->user()?->hasRole(\App\Models\Role::SUPER_ADMIN))
                        <x-ui.button :href="route('admin.audio-storage.index')" variant="secondary" size="sm" class="mt-3">{{ __('media.form_setup') }}</x-ui.button>
                    @endif
                </div>
            @else
                <div x-data="audioUploader(@js($uploaderCfg))">
                    <input type="hidden" name="audio_file_id" :value="current ? current.id : ''">
                    <input type="file" x-ref="input" class="hidden" accept="audio/*,.m4a,.mp3,.aac,.ogg,.opus,.wav,.webm,.flac" @change="picked">

                    {{-- A file is attached --}}
                    <template x-if="current && !busy">
                        <div class="rounded-2xl border border-line bg-surface-raised p-4">
                            <div class="flex items-start gap-3">
                                <span class="grid place-items-center size-11 rounded-2xl bg-gradient-to-br from-orange-400 to-amber-600 text-white shadow-sm shrink-0"><x-ui.icon name="volume" class="w-5 h-5" /></span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-ink truncate" x-text="current.name"></p>
                                    <p class="text-xs text-muted mt-0.5"><span x-text="current.size"></span><template x-if="current.duration"><span> · <span x-text="current.duration"></span></span></template></p>
                                </div>
                                <span class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-600 dark:text-emerald-400 shrink-0"><x-ui.icon name="check" class="w-3.5 h-3.5" /> {{ __('media.uploaded') }}</span>
                            </div>
                            <audio :src="current.play_url" controls preload="none" class="w-full mt-3 h-10"></audio>
                            <div class="flex gap-2 mt-3">
                                <x-ui.button size="sm" variant="secondary" @click="choose()"><x-ui.icon name="import" class="w-4 h-4" /> {{ __('media.replace') }}</x-ui.button>
                                <x-ui.button size="sm" variant="ghost" @click="remove()"><x-ui.icon name="trash" class="w-4 h-4" /> {{ __('media.remove') }}</x-ui.button>
                            </div>
                            <p x-show="initialId && current.id !== initialId" class="text-xs text-amber-600 dark:text-amber-400 mt-2">{{ __('media.old_will_go') }}</p>
                        </div>
                    </template>

                    {{-- Drop zone --}}
                    <template x-if="!current && !busy">
                        <button type="button" @click="choose()"
                                @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="drop($event)"
                                :class="dragging ? 'border-brand bg-brand-tint scale-[1.01]' : 'border-line hover:border-brand/50 hover:bg-brand-tint/40'"
                                class="press w-full rounded-2xl border-2 border-dashed p-6 text-center transition-all">
                            <span class="mx-auto grid place-items-center size-14 rounded-full bg-brand text-brand-ink shadow-md"><x-ui.icon name="import" class="w-6 h-6" /></span>
                            <span class="block mt-3 font-bold text-ink">{{ __('media.drop_title') }}</span>
                            <span class="block text-xs text-muted mt-1">{{ __('media.drop_hint', ['max' => $audio['max_label']]) }}</span>
                            <template x-if="initialId"><span class="block text-xs text-amber-600 dark:text-amber-400 mt-2">{{ __('media.removed_note') }}</span></template>
                        </button>
                    </template>

                    {{-- In progress --}}
                    <template x-if="busy">
                        <div class="rounded-2xl border border-brand/30 bg-brand-tint/50 p-4">
                            <div class="flex items-center gap-3">
                                <span class="relative grid place-items-center size-11 shrink-0">
                                    <svg viewBox="0 0 44 44" class="absolute inset-0 -rotate-90"><circle cx="22" cy="22" r="19" fill="none" stroke="currentColor" stroke-width="4" class="text-line" /><circle cx="22" cy="22" r="19" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" class="text-brand transition-all duration-300" :stroke-dasharray="`${progress * 1.194} 119.4`" /></svg>
                                    <span class="text-[11px] font-bold text-brand tabular-nums" x-text="digits(progress) + '%'"></span>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-ink truncate" x-text="pendingName"></p>
                                    <p class="text-xs text-muted mt-0.5">
                                        <span x-show="state === 'reading'">{{ __('media.preparing') }}</span>
                                        <span x-show="state === 'uploading'"><span x-text="loadedLabel"></span><template x-if="speedLabel"><span> · <span x-text="speedLabel"></span> · {{ __('media.eta') }} <span x-text="etaLabel"></span></span></template></span>
                                        <span x-show="state === 'finishing'">{{ __('media.finishing') }}</span>
                                    </p>
                                </div>
                                <x-ui.button size="sm" variant="ghost" @click="cancel()">{{ __('media.cancel') }}</x-ui.button>
                            </div>
                            <div class="mt-3 h-2 rounded-full bg-line/70 overflow-hidden"><div class="h-full rounded-full bg-brand transition-[width] duration-300" :style="`width: ${progress}%`"></div></div>
                            <p class="text-xs text-muted mt-2">{{ __('media.keep_open') }}</p>
                        </div>
                    </template>

                    <div x-show="heavy && current && !busy" x-cloak class="mt-3 flex gap-2 rounded-xl bg-amber-50 dark:bg-amber-500/10 px-3 py-2.5 text-xs text-amber-800 dark:text-amber-200">
                        <x-ui.icon name="sparkles" class="w-4 h-4 shrink-0 mt-0.5" />
                        <span x-text="@js(__('media.heavy_tip')).replace(':kbps', digits(kbps))"></span>
                    </div>
                    <p x-show="state === 'error'" x-text="error" class="mt-3 text-sm text-rose-600 dark:text-rose-400"></p>
                    @error('audio_file_id')<p class="mt-2 text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror

                    <p class="mt-3 text-xs text-muted flex items-center gap-1.5">
                        <x-ui.icon name="gauge" class="w-3.5 h-3.5" />
                        {{ __('media.meter_line', ['used' => $audio['used_label'], 'quota' => $audio['quota_label']]) }}
                    </p>
                </div>
            @endif
        </div>

        {{-- Drive / other link --}}
        <div x-show="provider === 'google_drive' || provider === 'external'" x-cloak class="space-y-3">
            <x-ui.field :label="__('lessons.media_link')" name="media_url" :hint="__('media.link_hint')">
                <x-ui.input name="media_url" :value="old('media_url', $lesson->media_url ?? '')" placeholder="https://drive.google.com/..." />
            </x-ui.field>
            <label class="flex items-center gap-2 text-xs text-muted">
                <input type="checkbox" :checked="provider === 'external'" @change="provider = $event.target.checked ? 'external' : 'google_drive'" class="rounded border-line text-brand focus:ring-brand">
                {{ __('media.link_not_drive') }}
            </label>
        </div>
    </div>
</x-ui.card>
