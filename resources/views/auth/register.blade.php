{{-- Self sign-up (owner 2026-12-04; redesigned 2026-12-21): a brand header with the three steps, then numbered section
     panels (name & gender · guardian · contact · password). --}}
<x-layout.guest :title="__('signup.title')" wide>
    <x-ui.card class="!p-0 overflow-hidden">
        <div class="relative isolate overflow-hidden bg-gradient-to-br from-panel to-panel-2 px-5 py-6 sm:px-8 sm:py-7 text-white">
            <div class="absolute inset-0 -z-10 geo-accent opacity-50" aria-hidden="true"></div>
            <div class="flex items-start gap-4">
                <span class="grid place-items-center w-12 h-12 shrink-0 rounded-2xl bg-white/15 ring-1 ring-white/25"><x-ui.icon name="user-plus" class="w-6 h-6" /></span>
                <div class="min-w-0">
                    <h1 class="text-xl sm:text-2xl font-black leading-tight">{{ __('signup.title') }}</h1>
                    <p class="mt-1 text-sm text-white/80 max-w-xl">{{ __('signup.hint') }}</p>
                </div>
            </div>
            <ol class="mt-5 flex flex-wrap items-center gap-2 text-xs font-semibold" aria-label="{{ __('signup.steps_label') }}">
                @foreach (['step_details', 'step_verify', 'step_start'] as $i => $s)
                    <li class="flex items-center gap-2">
                        <span @class(['inline-flex items-center gap-1.5 rounded-full px-3 py-1', 'bg-white text-emerald-900' => $i === 0, 'bg-white/15 ring-1 ring-white/25' => $i !== 0])>
                            <span class="tabular-nums">{{ bn($i + 1) }}</span> {{ __('signup.'.$s) }}
                        </span>
                        @if ($i < 2)<span class="text-white/50" aria-hidden="true">→</span>@endif
                    </li>
                @endforeach
            </ol>
        </div>

        <div class="p-5 sm:p-8">
            @if ($googleEnabled)
                <div class="max-w-sm mx-auto">
                    @include('auth.partials.google-button')
                </div>
                <div class="flex items-center gap-3 my-6 text-xs text-muted">
                    <span class="h-px flex-1 bg-line"></span>{{ __('signup.or_email') }}<span class="h-px flex-1 bg-line"></span>
                </div>
            @endif

            <form method="POST" action="{{ route('register.store') }}" class="space-y-5" novalidate data-loading="{{ __('ui.loading_wait') }}">
                @csrf
                @include('auth.partials.signup-fields', ['prefill' => $pending])

                <x-auth.section icon="mail" :title="__('signup.section_contact')" :hint="__('signup.section_contact_hint')" step="3">
                    <div class="grid sm:grid-cols-2 gap-3">
                        <x-ui.field :label="__('signup.email')" name="email" required :hint="__('signup.email_hint')">
                            <x-ui.input name="email" type="email" :value="old('email', $pending['email'] ?? '')" autocomplete="email" inputmode="email" placeholder="email@example.com" />
                        </x-ui.field>
                        <x-ui.field :label="__('signup.phone')" name="phone" required>
                            <x-ui.input name="phone" type="tel" :value="old('phone', $pending['phone'] ?? '')" autocomplete="tel" inputmode="tel" :placeholder="__('signup.phone_ph')" />
                        </x-ui.field>
                    </div>
                </x-auth.section>

                <x-auth.section icon="key" :title="__('signup.section_password')" :hint="__('signup.section_password_hint')" step="4">
                    <div class="grid sm:grid-cols-2 gap-3">
                        <x-ui.field :label="__('auth.password')" name="password" required :hint="__('signup.password_hint')">
                            <x-ui.input name="password" type="password" autocomplete="new-password" />
                        </x-ui.field>
                        <x-ui.field :label="__('signup.confirm_password')" name="password_confirmation" required>
                            <x-ui.input name="password_confirmation" type="password" autocomplete="new-password" />
                        </x-ui.field>
                    </div>
                </x-auth.section>

                <x-ui.button type="submit" class="w-full" size="lg">{{ __('signup.submit') }}</x-ui.button>
            </form>

            <p class="text-sm text-center mt-6 text-muted">
                {{ __('signup.have_account') }}
                <a href="{{ route('login') }}" class="tap text-brand font-semibold hover:underline">{{ __('signup.sign_in') }}</a>
            </p>
        </div>
    </x-ui.card>
</x-layout.guest>
