{{--
    "Optional identity" (owner 2026-12-06): on such a form each respondent picks — stay anonymous (default) or give
    their name and, if they like, roll, father's name, phone, email. Only what is typed here is ever stored or shown;
    the account behind a logged-in answer is never used. $prefill only suggests values (a logged-in student's own).
--}}
@php
    $prefill = $prefill ?? [];
    // Preselected choice comes from the form's setting (staff decide); the respondent can always switch.
    $identify = (bool) old('identify', $form->identity_default_given);
    $val = fn (string $k) => old("respondent.$k", $prefill[$k] ?? '');
@endphp
<div x-data="{ identify: {{ $identify ? 'true' : 'false' }} }"
     class="bg-card border border-line rounded-(--radius-card) shadow-(--shadow-soft) p-5 sm:p-6 space-y-4">
    <div>
        <h2 class="font-bold text-ink">{{ __('feedback.identity_question') }}</h2>
        <p class="text-xs text-muted mt-0.5">{{ __('feedback.identity_question_hint') }}</p>
    </div>

    <div class="grid sm:grid-cols-2 gap-3" role="radiogroup">
        <label class="press flex items-start gap-3 rounded-2xl border-2 p-4 cursor-pointer transition-colors"
               :class="! identify ? 'border-brand bg-brand-tint/50' : 'border-line hover:border-brand/40'">
            <input type="radio" name="identify" value="0" class="mt-1 accent-[var(--color-brand)]" @change="identify = false" @checked(! $identify)>
            <span>
                <span class="flex items-center gap-1.5 font-semibold text-ink"><x-ui.icon name="shield" class="w-4 h-4 text-brand" /> {{ __('feedback.identity_hide') }}</span>
                <span class="block text-xs text-muted mt-0.5">{{ __('feedback.identity_hide_hint') }}</span>
            </span>
        </label>
        <label class="press flex items-start gap-3 rounded-2xl border-2 p-4 cursor-pointer transition-colors"
               :class="identify ? 'border-brand bg-brand-tint/50' : 'border-line hover:border-brand/40'">
            <input type="radio" name="identify" value="1" class="mt-1 accent-[var(--color-brand)]" @change="identify = true" @checked($identify)>
            <span>
                <span class="flex items-center gap-1.5 font-semibold text-ink"><x-ui.icon name="profile" class="w-4 h-4 text-brand" /> {{ __('feedback.identity_give') }}</span>
                <span class="block text-xs text-muted mt-0.5">{{ __('feedback.identity_give_hint') }}</span>
            </span>
        </label>
    </div>

    <div x-show="identify" @if (! $identify) x-cloak @endif class="space-y-4 pt-1">
        <x-ui.field :label="__('feedback.public_name')" name="respondent.name" :required="true">
            <x-ui.input name="respondent[name]" :value="$val('name')" maxlength="150" autocomplete="name" x-bind:required="identify" x-bind:disabled="! identify" />
        </x-ui.field>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-ui.field :label="__('feedback.identity_roll')" name="respondent.roll">
                <x-ui.input name="respondent[roll]" :value="$val('roll')" maxlength="30" inputmode="numeric" x-bind:disabled="! identify" />
            </x-ui.field>
            <x-ui.field :label="__('feedback.identity_guardian')" name="respondent.guardian">
                <x-ui.input name="respondent[guardian]" :value="$val('guardian')" maxlength="150" x-bind:disabled="! identify" />
            </x-ui.field>
            <x-ui.field :label="__('feedback.public_phone')" name="respondent.phone">
                <x-ui.input name="respondent[phone]" type="tel" :value="$val('phone')" maxlength="30" autocomplete="tel" placeholder="01XXXXXXXXX" x-bind:disabled="! identify" />
            </x-ui.field>
            <x-ui.field :label="__('feedback.public_email')" name="respondent.email">
                <x-ui.input name="respondent[email]" type="email" :value="$val('email')" maxlength="190" autocomplete="email" placeholder="email@example.com" x-bind:disabled="! identify" />
            </x-ui.field>
        </div>
        <p class="text-xs text-muted">{{ __('feedback.identity_optional_fields') }}</p>
    </div>
</div>
