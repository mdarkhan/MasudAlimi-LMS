<x-layout.guest :title="__('auth.reset_code_title')">
    <x-ui.card>
        <div class="text-center mb-6">
            <div class="mx-auto w-12 h-12 rounded-2xl bg-brand-tint text-brand grid place-items-center mb-3">
                <x-ui.icon name="key" class="w-6 h-6" />
            </div>
            <h1 class="text-xl font-bold text-ink">{{ __('auth.reset_code_title') }}</h1>
        </div>

        @if (session('status'))
            <x-ui.alert class="mb-4">{{ session('status') }}</x-ui.alert>
        @endif

        <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
            @csrf
            @if ($fromLink)
                <x-ui.alert>{{ __('auth.reset_link_ok') }}</x-ui.alert>
            @else
                <x-ui.field :label="__('auth.reset_code_label')" name="code" required>
                    <x-ui.input name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus
                                class="text-center text-2xl tracking-[0.5em] font-bold tabular-nums" placeholder="••••••" />
                </x-ui.field>
            @endif
            <x-ui.field :label="__('auth.new_password')" name="password" required :hint="__('auth.min_chars_reset')">
                <x-ui.input name="password" type="password" autocomplete="new-password" :autofocus="$fromLink" />
            </x-ui.field>
            <x-ui.field :label="__('auth.confirm_new_password')" name="password_confirmation" required>
                <x-ui.input name="password_confirmation" type="password" autocomplete="new-password" />
            </x-ui.field>
            <x-ui.button type="submit" class="w-full" size="lg">{{ __('auth.reset_submit') }}</x-ui.button>
        </form>

        <div class="mt-5 flex items-center justify-between text-sm">
            <a href="{{ route('login') }}" class="text-muted hover:text-ink hover:underline">{{ __('auth.back_to_login') }}</a>
            <a href="{{ route('password.request') }}" class="font-semibold text-brand hover:underline">{{ __('auth.reset_new_code') }}</a>
        </div>
    </x-ui.card>
</x-layout.guest>
