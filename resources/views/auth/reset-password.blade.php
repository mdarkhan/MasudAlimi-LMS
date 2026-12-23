{{-- Two steps: (1) only the 6-digit code; (2) once it is checked, only the new password + confirmation. --}}
<x-layout.guest :title="$verified ? __('auth.reset_code_title') : __('auth.reset_verify_title')">
    <x-ui.card>
        <div class="text-center mb-6">
            <div class="mx-auto w-12 h-12 rounded-2xl bg-brand-tint text-brand grid place-items-center mb-3">
                <x-ui.icon name="key" class="w-6 h-6" />
            </div>
            <h1 class="text-xl font-bold text-ink">{{ $verified ? __('auth.reset_code_title') : __('auth.reset_verify_title') }}</h1>
        </div>

        @if (session('status'))
            <x-ui.alert class="mb-4">{{ session('status') }}</x-ui.alert>
        @endif

        @if (! $verified)
            <form method="POST" action="{{ route('password.reset.verify') }}" class="space-y-4">
                @csrf
                <x-ui.field :label="__('auth.reset_code_label')" name="code" required>
                    <x-ui.input name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus
                                class="text-center text-2xl tracking-[0.5em] font-bold tabular-nums" placeholder="••••••" />
                </x-ui.field>
                <x-ui.button type="submit" class="w-full" size="lg">{{ __('auth.reset_verify_submit') }}</x-ui.button>
            </form>
        @else
            <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
                @csrf
                <x-ui.alert>{{ $typed ? __('auth.reset_code_ok') : __('auth.reset_link_ok') }}</x-ui.alert>
                <x-ui.field :label="__('auth.new_password')" name="password" required :hint="__('auth.min_chars_reset')">
                    <x-ui.input name="password" type="password" autocomplete="new-password" autofocus />
                </x-ui.field>
                <x-ui.field :label="__('auth.confirm_new_password')" name="password_confirmation" required>
                    <x-ui.input name="password_confirmation" type="password" autocomplete="new-password" />
                </x-ui.field>
                <x-ui.button type="submit" class="w-full" size="lg">{{ __('auth.reset_submit') }}</x-ui.button>
            </form>
        @endif

        <div class="mt-5 flex items-center justify-between text-sm">
            <a href="{{ route('login') }}" class="text-muted hover:text-ink hover:underline">{{ __('auth.back_to_login') }}</a>
            <a href="{{ route('password.request') }}" class="tap font-semibold text-brand hover:underline">{{ __('auth.reset_new_code') }}</a>
        </div>
    </x-ui.card>
</x-layout.guest>
