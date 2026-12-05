<x-layout.guest :title="__('signup.title')" wide>
    <x-ui.card>
        <div class="text-center mb-6">
            <div class="mx-auto w-12 h-12 rounded-2xl bg-brand-tint text-brand grid place-items-center mb-3">
                <x-ui.icon name="user-plus" class="w-6 h-6" />
            </div>
            <h1 class="text-xl font-bold text-ink">{{ __('signup.title') }}</h1>
            <p class="text-sm text-muted mt-1 max-w-md mx-auto">{{ __('signup.hint') }}</p>
        </div>

        @if ($googleEnabled)
            <div class="max-w-sm mx-auto">
                @include('auth.partials.google-button')
            </div>
            <div class="flex items-center gap-3 my-6 text-xs text-muted">
                <span class="h-px flex-1 bg-line"></span>{{ __('signup.or_email') }}<span class="h-px flex-1 bg-line"></span>
            </div>
        @endif

        <form method="POST" action="{{ route('register.store') }}" class="space-y-6" novalidate data-loading="{{ __('ui.loading_wait') }}">
            @csrf
            @include('auth.partials.signup-fields', ['prefill' => $pending])

            <fieldset class="space-y-3">
                <legend class="flex items-center gap-2 text-xs font-bold uppercase tracking-wide text-brand mb-1"><x-ui.icon name="mail" class="w-4 h-4" /> {{ __('signup.section_contact') }}</legend>
                <div class="grid sm:grid-cols-2 gap-3">
                    <x-ui.field :label="__('signup.email')" name="email" required :hint="__('signup.email_hint')">
                        <x-ui.input name="email" type="email" :value="old('email', $pending['email'] ?? '')" autocomplete="email" inputmode="email" placeholder="email@example.com" />
                    </x-ui.field>
                    <x-ui.field :label="__('signup.phone')" name="phone" required>
                        <x-ui.input name="phone" type="tel" :value="old('phone', $pending['phone'] ?? '')" autocomplete="tel" inputmode="tel" :placeholder="__('signup.phone_ph')" />
                    </x-ui.field>
                </div>
            </fieldset>

            <fieldset class="space-y-3">
                <legend class="flex items-center gap-2 text-xs font-bold uppercase tracking-wide text-brand mb-1"><x-ui.icon name="key" class="w-4 h-4" /> {{ __('signup.section_password') }}</legend>
                <div class="grid sm:grid-cols-2 gap-3">
                    <x-ui.field :label="__('auth.password')" name="password" required :hint="__('signup.password_hint')">
                        <x-ui.input name="password" type="password" autocomplete="new-password" />
                    </x-ui.field>
                    <x-ui.field :label="__('signup.confirm_password')" name="password_confirmation" required>
                        <x-ui.input name="password_confirmation" type="password" autocomplete="new-password" />
                    </x-ui.field>
                </div>
            </fieldset>

            <x-ui.button type="submit" class="w-full" size="lg">{{ __('signup.submit') }}</x-ui.button>
        </form>

        <p class="text-sm text-center mt-6 text-muted">
            {{ __('signup.have_account') }}
            <a href="{{ route('login') }}" class="text-brand font-semibold hover:underline">{{ __('signup.sign_in') }}</a>
        </p>
    </x-ui.card>
</x-layout.guest>
