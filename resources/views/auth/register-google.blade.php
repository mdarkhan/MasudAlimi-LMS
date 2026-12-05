<x-layout.guest :title="__('signup.google_title')" wide>
    <x-ui.card>
        <div class="text-center mb-6">
            <div class="mx-auto w-12 h-12 rounded-2xl bg-brand-tint text-brand grid place-items-center mb-3">
                <x-ui.icon name="user-plus" class="w-6 h-6" />
            </div>
            <h1 class="text-xl font-bold text-ink">{{ __('signup.google_title') }}</h1>
            <p class="text-sm text-muted mt-1 max-w-md mx-auto">{{ __('signup.google_hint', ['email' => $pending['email']]) }}</p>
        </div>

        <form method="POST" action="{{ route('register.google.store') }}" class="space-y-6" novalidate data-loading="{{ __('ui.loading_register') }}" data-loading-enter>
            @csrf
            @include('auth.partials.signup-fields', ['prefill' => ['name_en' => preg_match('/^[A-Za-z .\'\-]+$/', $pending['name'] ?? '') ? $pending['name'] : '']])

            <fieldset class="space-y-3">
                <legend class="flex items-center gap-2 text-xs font-bold uppercase tracking-wide text-brand mb-1"><x-ui.icon name="mail" class="w-4 h-4" /> {{ __('signup.section_contact') }}</legend>
                <div class="grid sm:grid-cols-2 gap-3">
                    <x-ui.field :label="__('signup.email')" name="email_shown">
                        <x-ui.input name="email_shown" type="email" :value="$pending['email']" disabled />
                    </x-ui.field>
                    <x-ui.field :label="__('signup.phone')" name="phone" required>
                        <x-ui.input name="phone" type="tel" :value="old('phone')" autocomplete="tel" inputmode="tel" :placeholder="__('signup.phone_ph')" />
                    </x-ui.field>
                </div>
            </fieldset>

            <x-ui.button type="submit" class="w-full" size="lg">{{ __('signup.google_submit') }}</x-ui.button>
        </form>
    </x-ui.card>
</x-layout.guest>
