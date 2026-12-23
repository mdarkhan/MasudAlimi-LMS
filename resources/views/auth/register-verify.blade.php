<x-layout.guest :title="__('signup.verify_title')">
    <x-ui.card>
        <div class="text-center mb-6">
            <div class="mx-auto w-12 h-12 rounded-2xl bg-brand-tint text-brand grid place-items-center mb-3">
                <x-ui.icon name="mail" class="w-6 h-6" />
            </div>
            <h1 class="text-xl font-bold text-ink">{{ __('signup.verify_title') }}</h1>
            <p class="text-sm text-muted mt-1">{{ __('signup.verify_hint', ['email' => $email]) }}</p>
            <p class="text-xs text-muted mt-1">{{ __('signup.verify_spam') }}</p>
        </div>

        @if (session('status'))
            <x-ui.alert class="mb-4">{{ session('status') }}</x-ui.alert>
        @endif

        <form method="POST" action="{{ route('register.verify.check') }}" class="space-y-4" data-loading="{{ __('ui.loading_register') }}" data-loading-enter>
            @csrf
            <x-ui.field :label="__('signup.code')" name="code" required>
                <x-ui.input name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus
                            class="text-center text-2xl tracking-[0.5em] font-bold tabular-nums" placeholder="••••••" />
            </x-ui.field>
            <x-ui.button type="submit" class="w-full" size="lg">{{ __('signup.verify_submit') }}</x-ui.button>
        </form>

        <div class="mt-5 flex items-center justify-between gap-3 text-sm" x-data="{ left: {{ (int) $cooldown }} }" x-init="if (left > 0) { const t = setInterval(() => { left--; if (left <= 0) clearInterval(t) }, 1000) }">
            <a href="{{ route('register') }}" class="text-muted hover:text-ink hover:underline">{{ __('signup.change_email') }}</a>
            <form method="POST" action="{{ route('register.resend') }}">
                @csrf
                <button type="submit" class="tap font-semibold text-brand hover:underline disabled:text-muted disabled:no-underline" x-bind:disabled="left > 0">
                    <span x-show="left <= 0">{{ __('signup.resend') }}</span>
                    <span x-show="left > 0" x-cloak x-text="@js(__('signup.resend_in', ['seconds' => '__S__'])).replace('__S__', @js(app()->getLocale() === 'bn') ? String(left).replace(/\d/g, d => '০১২৩৪৫৬৭৮৯'[d]) : left)"></span>
                </button>
            </form>
        </div>
    </x-ui.card>
</x-layout.guest>
