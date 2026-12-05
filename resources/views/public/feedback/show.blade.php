@php
    $canAnswer = $open && ! $answered;
    $askContact = ! $form->is_anonymous;
    $contactErrors = $errors->hasAny(['name', 'phone', 'email']);
    $answerErrors = $errors->any() && ! $contactErrors;
    // Start on the questions when there is nothing to ask first, or when only answers need fixing.
    $startStep = (! $askContact || $answerErrors) ? 'questions' : 'contact';
@endphp

<x-layout.base :title="$form->title" :description="$form->description" :noindex="true">
    <div class="min-h-screen flex flex-col bg-surface">
        <header class="px-4 sm:px-6 py-4 flex items-center justify-between max-w-3xl w-full mx-auto">
            <x-ui.brand :sub="false" />
            <div class="flex items-center gap-2">
                <x-ui.locale-toggle />
                <x-ui.theme-toggle />
            </div>
        </header>

        <main id="main" class="flex-1 px-4 pb-12">
            <div class="max-w-2xl mx-auto" x-data="{
                step: @js($startStep),
                next() {
                    const box = this.$refs.contact;
                    const name = box.querySelector('[name=name]'), phone = box.querySelector('[name=phone]'), email = box.querySelector('[name=email]');
                    phone.setCustomValidity(phone.value.trim() || email.value.trim() ? '' : @js(__('feedback.public_contact_required')));
                    const ok = [name, phone, email].every(i => i.reportValidity());
                    phone.setCustomValidity('');
                    if (ok) { this.step = 'questions'; window.scrollTo({ top: 0, behavior: 'smooth' }); }
                },
            }">
                {{-- Header --}}
                <div class="bg-card border border-line rounded-(--radius-card) shadow-(--shadow-soft) overflow-hidden mb-4">
                    <div class="h-2.5 bg-brand"></div>
                    <div class="p-5 sm:p-6">
                        <h1 class="text-2xl font-bold text-ink leading-snug">{{ $form->title }}</h1>
                        @if ($form->description)<p class="text-sm text-ink/80 mt-2 whitespace-pre-line">{{ $form->description }}</p>@endif
                        <div class="mt-4 pt-3 border-t border-line text-xs text-muted flex flex-wrap gap-x-3 gap-y-1">
                            @if ($form->course)<span>{{ __('feedback.course') }}: {{ $form->course->title }}</span>@endif
                            @if ($form->closes_at && $open)<span>{{ __('feedback.closes_on', ['date' => dt_label($form->closes_at)]) }}</span>@endif
                            @if ($form->is_anonymous)
                                <span class="inline-flex items-center gap-1 text-brand font-semibold"><x-ui.icon name="shield" class="w-3.5 h-3.5" /> {{ $form->identityOptional() ? __('feedback.identity_badge') : __('feedback.public_anonymous') }}</span>
                            @endif
                            @if ($canAnswer)<span class="text-rose-500">* {{ __('feedback.required_legend') }}</span>@endif
                        </div>
                    </div>
                </div>

                @if ($answered)
                    <x-ui.alert type="success" :title="__('feedback.thanks_title')">{{ __('feedback.public_already') }}</x-ui.alert>
                @elseif (! $open)
                    <x-ui.alert type="warning">{{ __('feedback.closed_error') }}</x-ui.alert>
                @else
                    @error('form')<x-ui.alert type="error" class="mb-4">{{ $message }}</x-ui.alert>@enderror
                    @if ($answerErrors && ! $errors->has('form'))<x-ui.alert type="error" class="mb-4">{{ __('feedback.fix_errors') }}</x-ui.alert>@endif

                    @if ($askContact)
                        {{-- Progress --}}
                        <ol class="flex items-center gap-2 text-xs font-semibold mb-4" aria-label="{{ __('feedback.public_steps') }}">
                            <li class="flex items-center gap-1.5" :class="step === 'contact' ? 'text-brand' : 'text-muted'">
                                <span class="grid place-items-center w-6 h-6 rounded-full" :class="step === 'contact' ? 'bg-brand text-brand-ink' : 'bg-brand-tint text-brand'">{{ bn(1) }}</span>
                                {{ __('feedback.public_step_you') }}
                            </li>
                            <li class="flex-1 h-px bg-line"></li>
                            <li class="flex items-center gap-1.5" :class="step === 'questions' ? 'text-brand' : 'text-muted'">
                                <span class="grid place-items-center w-6 h-6 rounded-full" :class="step === 'questions' ? 'bg-brand text-brand-ink' : 'bg-ink/5 text-muted'">{{ bn(2) }}</span>
                                {{ __('feedback.public_step_answers') }}
                            </li>
                        </ol>
                    @endif

                    <form method="POST" action="{{ route('feedback.public.store', $form->public_token) }}" class="space-y-4"
                          x-data="{ sending: false }" @submit="sending = true">
                        @csrf
                        {{-- Honeypot: invisible to people, tempting to bots. --}}
                        <div class="hidden" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>

                        @if ($askContact)
                            <div x-show="step === 'contact'" x-ref="contact"
                                 class="bg-card border border-line rounded-(--radius-card) shadow-(--shadow-soft) p-5 sm:p-6 space-y-4">
                                <div>
                                    <h2 class="font-bold text-ink">{{ __('feedback.public_about_you') }}</h2>
                                    <p class="text-xs text-muted mt-0.5">{{ __('feedback.public_about_you_hint') }}</p>
                                </div>
                                <x-ui.field :label="__('feedback.public_name')" name="name" :required="true">
                                    <x-ui.input name="name" :value="old('name')" maxlength="150" autocomplete="name" x-bind:required="step === 'contact'" />
                                </x-ui.field>
                                <div class="grid sm:grid-cols-2 gap-4">
                                    <x-ui.field :label="__('feedback.public_phone')" name="phone">
                                        <x-ui.input name="phone" type="tel" :value="old('phone')" maxlength="30" autocomplete="tel" placeholder="01XXXXXXXXX" />
                                    </x-ui.field>
                                    <x-ui.field :label="__('feedback.public_email')" name="email">
                                        <x-ui.input name="email" type="email" :value="old('email')" maxlength="190" autocomplete="email" placeholder="email@example.com" />
                                    </x-ui.field>
                                </div>
                                <p class="text-xs text-muted">{{ __('feedback.public_contact_hint') }}</p>
                                <div class="flex justify-end">
                                    <x-ui.button type="button" size="lg" @click="next()">
                                        {{ __('feedback.public_next') }} <x-ui.icon name="chevron" class="w-4 h-4" />
                                    </x-ui.button>
                                </div>
                            </div>
                        @endif

                        <div x-show="step === 'questions'" @if ($startStep !== 'questions') x-cloak @endif class="space-y-4">
                            @if ($form->identityOptional())
                                @include('feedback._identity', ['form' => $form])
                            @endif
                            @foreach ($form->questions as $q)
                                @include('feedback._question', ['q' => $q, 'canAnswer' => true, 'saved' => null])
                            @endforeach

                            <div class="flex items-center justify-between gap-3 pt-2">
                                @if ($askContact)
                                    <x-ui.button type="button" variant="ghost" @click="step = 'contact'; window.scrollTo({ top: 0, behavior: 'smooth' })">
                                        <x-ui.icon name="chevron" class="w-4 h-4 rotate-180" /> {{ __('feedback.public_back') }}
                                    </x-ui.button>
                                @else
                                    <span></span>
                                @endif
                                <x-ui.button type="submit" size="lg" x-bind:disabled="sending">
                                    <x-ui.icon name="send" class="w-4 h-4" /> {{ __('feedback.submit') }}
                                </x-ui.button>
                            </div>
                        </div>
                    </form>
                @endif
            </div>
        </main>

        <footer class="py-6 text-center text-xs text-muted">
            {{ __('ui.copyright', ['year' => date('Y')]) }} · মাসউদ আলিমী
        </footer>
    </div>
</x-layout.base>
