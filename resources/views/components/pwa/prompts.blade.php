@props(['compact' => false])
{{-- "Install the app" + "turn on notifications" cards (owner 2026-12-08). Each shows only when it applies:
     install = not already running as the app (Android prompt, or iPhone/iPad instructions);
     notifications = supported here, not yet on (on iPhone only once installed — Apple's rule). --}}
@php
    $pushKey = \App\Support\Features::on('push') && auth()->check() ? app(\App\Services\Push\PushService::class)->publicKey() : '';
@endphp
@if (\App\Support\Features::on('pwa') || $pushKey)
    <div x-data="appPrompts({ publicKey: @js($pushKey), errorText: @js(__('pwa.push_error')) })" {{ $attributes->merge(['class' => 'space-y-3']) }}>
        {{-- Install --}}
        <div x-show="showInstall" x-cloak class="rounded-2xl border border-brand/25 bg-gradient-to-br from-brand-tint/70 to-card p-4">
            <div class="flex items-center gap-3">
                <img src="{{ logo_asset('icon-192.png') }}" alt="" class="w-12 h-12 rounded-xl shadow-sm shrink-0" width="48" height="48">
                <div class="flex-1 min-w-0">
                    <p class="font-bold text-ink">{{ __('pwa.install_title') }}</p>
                    <p class="text-xs text-muted mt-0.5">{{ __('pwa.install_body') }}</p>
                </div>
            </div>
            <div class="mt-3 flex items-center gap-3">
                <x-ui.button type="button" size="sm" @click="install()"><x-ui.icon name="download" class="w-4 h-4" /> {{ __('pwa.install_button') }}</x-ui.button>
                <button type="button" class="tap px-2 text-xs text-muted" @click="dismissInstall()">{{ __('pwa.later') }}</button>
            </div>
            <div x-show="showIosHelp" x-cloak class="mt-3 rounded-xl bg-card border border-line p-3 text-sm text-ink space-y-1.5">
                <p>{{ __('pwa.ios_step1') }}</p>
                <p>{{ __('pwa.ios_step2') }}</p>
                <p>{{ __('pwa.ios_step3') }}</p>
            </div>
        </div>

        {{-- Notifications --}}
        <div x-show="showPush" x-cloak class="rounded-2xl border border-line bg-card p-4 flex flex-wrap items-center gap-3">
            <span class="w-11 h-11 rounded-xl bg-lapis-tint text-lapis grid place-items-center shrink-0"><x-ui.icon name="bell" class="w-5 h-5" /></span>
            <div class="flex-1 min-w-[12rem]">
                <p class="font-bold text-ink">{{ __('pwa.push_title') }}</p>
                <p class="text-xs text-muted mt-0.5">{{ __('pwa.push_body') }}</p>
                <p class="text-xs text-danger mt-1" x-show="error" x-text="error" x-cloak></p>
            </div>
            <x-ui.button type="button" size="sm" @click="enablePush()" ::disabled="busy">{{ __('pwa.push_button') }}</x-ui.button>
        </div>

        {{-- Blocked in the browser: the site cannot ask again, so one small line instead of a card with a dead button. --}}
        <p x-show="pushBlocked" x-cloak class="flex items-start gap-1.5 text-xs text-muted">
            <x-ui.icon name="bell" class="w-3.5 h-3.5 mt-0.5 shrink-0" /> <span>{{ __('pwa.push_denied') }}</span>
        </p>

        @if ($compact)
            {{-- Settings row (profile / account): current state with an off switch --}}
            <div x-show="canPush && pushSupported && subscribed" x-cloak class="rounded-2xl border border-line bg-card p-4 flex items-center gap-3">
                <span class="w-11 h-11 rounded-xl bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300 grid place-items-center shrink-0"><x-ui.icon name="bell" class="w-5 h-5" /></span>
                <div class="flex-1 min-w-0">
                    <p class="font-bold text-ink">{{ __('pwa.push_on') }}</p>
                    <p class="text-xs text-muted mt-0.5">{{ __('pwa.push_on_body') }}</p>
                </div>
                <button type="button" class="tap text-sm font-semibold text-danger" @click="disablePush()" :disabled="busy">{{ __('pwa.push_off_button') }}</button>
            </div>
        @endif
    </div>
@endif
