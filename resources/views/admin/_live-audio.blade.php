{{-- Live audio on the audio storage page (owner 2026-12-24: one page for both setups): the keys of the Cloudflare Realtime app, and
     how classes are recorded. Data from LiveAudioSettingController::data() --}}
<section id="live-audio" class="scroll-mt-24 pt-2">
    <h2 class="text-xl font-black text-ink">{{ __('live.setup_section') }}</h2>
    @if (session('live_audio_error'))<x-ui.alert type="error" class="mt-4">{{ session('live_audio_error') }}</x-ui.alert>@endif
    <div class="mt-4 grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
        <div class="space-y-6">
        <x-ui.card>
            <div class="mb-5 flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm text-muted">{{ __('live.setup_intro') }}</p>
                <x-ui.badge :color="$configured ? 'success' : 'neutral'">{{ $configured ? __('live.setup_on') : __('live.setup_off') }}</x-ui.badge>
            </div>
            <form method="POST" action="{{ route('admin.live-audio.update') }}" autocomplete="off" class="space-y-5">
                @csrf @method('PUT')
                <x-ui.field :label="__('live.setup_app_id')" name="rtc_app_id">
                    <x-ui.input name="rtc_app_id" dir="ltr" spellcheck="false" :value="old('rtc_app_id', $appId)" />
                </x-ui.field>
                <x-ui.field :label="__('live.setup_secret')" name="rtc_app_secret" :hint="$hasSecret ? __('live.setup_secret_kept') : __('live.setup_secret_none')">
                    <x-ui.input name="rtc_app_secret" type="password" autocomplete="new-password" dir="ltr" :placeholder="$hasSecret ? '••••••••' : ''" />
                </x-ui.field>
                <div class="flex justify-end"><x-ui.button type="submit">{{ __('live.setup_save') }}</x-ui.button></div>
            </form>
        </x-ui.card>
        <x-ui.card>
            <h3 class="font-bold text-ink">{{ __('live.rec_heading') }}</h3>
            <p class="mt-1 text-sm text-muted">{{ __('live.setup_recording') }}</p>
            @unless ($storageReady)<x-ui.alert type="warning" class="mt-4">{{ __('live.record_not_ready') }}</x-ui.alert>@endunless
            <form method="POST" action="{{ route('admin.live-audio.recording') }}" class="mt-5 space-y-5">
                @csrf @method('PUT')
                <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" name="rtc_record_default" value="1" @checked($recordDefault) class="rounded border-line text-brand"> {{ __('live.record_default') }}</label>
                <x-ui.field :label="__('live.record_kbps')" name="rtc_record_kbps" :hint="__('live.record_kbps_hint').($storageReady ? ' '.__('live.record_space', ['h' => bn($hoursLeft)]) : '')">
                    <x-ui.select name="rtc_record_kbps">
                        @foreach (\App\Services\Live\LiveRecordingService::KBPS as $k)
                            <option value="{{ $k }}" @selected((int) old('rtc_record_kbps', $kbps) === $k)>{{ __('live.record_quality', ['kbps' => bn($k), 'name' => __('live.record_names')[$k], 'mb' => bn((int) round($k * 0.45))]) }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <div class="flex justify-end"><x-ui.button type="submit">{{ __('live.save') }}</x-ui.button></div>
            </form>
        </x-ui.card>
        </div>
        <x-ui.card>
            <h3 class="font-bold text-ink">{{ __('live.setup_steps_heading') }}</h3>
            <ol class="mt-3 list-decimal space-y-2.5 ps-5 text-sm leading-relaxed text-ink">
                @foreach (__('live.setup_steps') as $step)<li>{{ $step }}</li>@endforeach
            </ol>
            <h3 class="mt-6 font-bold text-ink">{{ __('live.setup_cost_heading') }}</h3>
            <p class="mt-2 text-sm leading-relaxed text-ink">{{ __('live.setup_cost') }}</p>
        </x-ui.card>
    </div>
</section>
