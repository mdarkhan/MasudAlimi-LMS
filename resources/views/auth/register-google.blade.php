<x-layout.guest :title="__('signup.google_title')" wide>
    <x-ui.card class="!p-0 overflow-hidden">
        <div class="relative isolate overflow-hidden bg-gradient-to-br from-panel to-panel-2 px-5 py-6 sm:px-8 sm:py-7 text-white">
            <div class="absolute inset-0 -z-10 geo-accent opacity-50" aria-hidden="true"></div>
            <div class="flex items-start gap-4">
                <span class="grid place-items-center w-12 h-12 shrink-0 rounded-2xl bg-white/15 ring-1 ring-white/25"><x-ui.icon name="user-plus" class="w-6 h-6" /></span>
                <div class="min-w-0">
                    <h1 class="text-xl sm:text-2xl font-black leading-tight">{{ __('signup.google_title') }}</h1>
                    <p class="mt-1 text-sm text-white/80 max-w-xl">{{ __('signup.google_hint', ['email' => $pending['email']]) }}</p>
                </div>
            </div>
        </div>
        <div class="p-5 sm:p-8">
        <form method="POST" action="{{ route('register.google.store') }}" class="space-y-5" novalidate data-loading="{{ __('ui.loading_register') }}" data-loading-enter>
            @csrf
            @include('auth.partials.signup-fields', ['prefill' => ['name_en' => preg_match('/^[A-Za-z .\'\-]+$/', $pending['name'] ?? '') ? $pending['name'] : '']])

            <x-auth.section icon="mail" :title="__('signup.section_contact')" :hint="__('signup.section_contact_hint')" step="3">
                <div class="grid sm:grid-cols-2 gap-3">
                    <x-ui.field :label="__('signup.email')" name="email_shown">
                        <x-ui.input name="email_shown" type="email" :value="$pending['email']" disabled />
                    </x-ui.field>
                    <x-ui.field :label="__('signup.phone')" name="phone" required>
                        <x-ui.input name="phone" type="tel" :value="old('phone')" autocomplete="tel" inputmode="tel" :placeholder="__('signup.phone_ph')" />
                    </x-ui.field>
                </div>
            </x-auth.section>

            <x-ui.button type="submit" class="w-full" size="lg">{{ __('signup.google_submit') }}</x-ui.button>
        </form>
        </div>
    </x-ui.card>
</x-layout.guest>
