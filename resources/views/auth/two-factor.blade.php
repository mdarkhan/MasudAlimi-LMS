<x-layout.guest :title="__('two_factor.challenge_title')">
    <x-ui.card>
        <div class="text-center mb-6">
            <div class="mx-auto size-14 rounded-2xl bg-brand-tint text-brand grid place-items-center mb-3"><x-ui.icon name="shield" class="w-7 h-7" /></div>
            <h1 class="text-xl font-bold text-ink">{{ __('two_factor.challenge_title') }}</h1>
            <p class="text-sm text-muted mt-1">{{ __('two_factor.challenge_hint') }}</p>
        </div>
        <form method="POST" action="{{ route('two-factor.verify') }}" class="space-y-4">
            @csrf
            <x-ui.field :label="__('two_factor.code_or_recovery')" name="code" required>
                <x-ui.input name="code" type="text" inputmode="numeric" autocomplete="one-time-code" autofocus maxlength="20" class="text-center text-xl tracking-[.3em] tabular-nums" />
            </x-ui.field>
            <p class="text-xs text-muted">{{ __('two_factor.use_recovery') }}</p>
            <x-ui.button type="submit" class="w-full">{{ __('two_factor.verify') }}</x-ui.button>
        </form>
        <p class="text-center mt-4"><a href="{{ route('login') }}" class="tap text-sm text-brand font-semibold">{{ __('two_factor.back') }}</a></p>
    </x-ui.card>
</x-layout.guest>
