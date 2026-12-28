<x-layout.guest :title="__('auth.change_password')">
    <x-ui.card>
        <div class="text-center mb-6">
            <div class="mx-auto w-12 h-12 rounded-2xl bg-brand-tint text-brand grid place-items-center mb-3">
                <x-ui.icon name="key" class="w-6 h-6" />
            </div>
            <h1 class="text-xl font-bold text-ink">{{ __('auth.set_new_password') }}</h1>
            <p class="text-sm text-muted mt-1">{{ __('auth.set_new_password_hint') }}</p>
        </div>

        {{-- Who is signing in: a shared classroom device is common, so the student can see at a glance
             that this is THEIR account before choosing a password. --}}
        @php $me = auth()->user(); @endphp
        <dl class="mb-6 rounded-xl border border-line bg-surface-raised px-4 py-3 text-sm space-y-1.5">
            <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('students.name_col') }}</dt><dd class="font-semibold text-ink text-right">{{ $me->name }}</dd></div>
            @if (filled($me->guardian_name))
                <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('profile.guardian') }}</dt><dd class="font-semibold text-ink text-right">{{ $me->guardian_name }}</dd></div>
            @endif
            @if (! $me->roll && $me->email)
                <div class="flex justify-between gap-3"><dt class="text-muted shrink-0">{{ __('students.email') }}</dt><dd class="font-semibold text-ink text-right break-all">{{ $me->email }}</dd></div>
            @endif
            @if ($me->roll)
                <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('dashboard.roll') }}</dt><dd class="font-semibold text-ink tabular-nums">{{ bn($me->roll) }}</dd></div>
            @endif
        </dl>

        <form method="POST" action="{{ route('password.change.update') }}" class="space-y-4">
            @csrf
            @method('PUT')

            <x-ui.field :label="__('auth.current_or_temp_password')" name="current_password" required>
                <x-ui.input name="current_password" type="password" autocomplete="current-password" />
            </x-ui.field>

            <x-ui.field :label="__('auth.new_password')" name="password"
                        :hint="__(auth()->user()->isAdmin() ? 'auth.min_chars_admin' : 'auth.min_chars')" required>
                <x-ui.input name="password" type="password" autocomplete="new-password" />
            </x-ui.field>

            <x-ui.field :label="__('auth.confirm_new_password')" name="password_confirmation" required>
                <x-ui.input name="password_confirmation" type="password" autocomplete="new-password" />
            </x-ui.field>

            <x-ui.button type="submit" class="w-full" size="lg">{{ __('auth.change_password') }}</x-ui.button>
        </form>

        {{-- The way out (owner 2026-12-28): this screen answers every address until the password is set, so without it a
             person who forgot the temporary password, or came in on the wrong account, is stuck here. --}}
        <form method="POST" action="{{ route('logout') }}" class="mt-5 border-t border-line pt-4">
            @csrf
            <x-ui.button type="submit" variant="secondary" class="btn-outline w-full"><x-ui.icon name="logout" class="w-4 h-4" /> {{ __('nav.logout') }}</x-ui.button>
        </form>
    </x-ui.card>
</x-layout.guest>
