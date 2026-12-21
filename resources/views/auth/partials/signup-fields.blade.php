{{-- Names, guardian and phone — shared by the email sign-up and the "complete your profile after Google" step. --}}
@php $v = fn ($k) => old($k, $prefill[$k] ?? ''); @endphp
<input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">

<fieldset class="space-y-3">
    <legend class="flex items-center gap-2 text-xs font-bold uppercase tracking-wide text-brand mb-1"><x-ui.icon name="profile" class="w-4 h-4" /> {{ __('signup.section_person') }}</legend>
    <div class="grid sm:grid-cols-2 gap-3">
        <x-ui.field :label="__('signup.name_bn')" name="name" required>
            <x-ui.input name="name" :value="$v('name')" autocomplete="name" lang="bn" :placeholder="__('signup.name_bn_ph')" />
        </x-ui.field>
        <x-ui.field :label="__('signup.name_en')" name="name_en" required>
            <x-ui.input name="name_en" :value="$v('name_en')" autocomplete="name" lang="en" :placeholder="__('signup.name_en_ph')" />
        </x-ui.field>
    </div>
    {{-- Gender (owner 2026-12-21): a women-only course and seats per gender use it. --}}
    <div>
        <p class="text-sm font-medium text-ink mb-1.5">{{ __('signup.gender') }} <span class="text-rose-600" aria-hidden="true">*</span></p>
        <div class="grid grid-cols-2 gap-2 max-w-sm" role="radiogroup" aria-label="{{ __('signup.gender') }}">
            @foreach (\App\Models\User::GENDERS as $g)
                <label class="press cursor-pointer rounded-xl border border-line bg-card px-3 py-2.5 text-center text-sm font-semibold text-ink has-[:checked]:border-brand has-[:checked]:bg-brand-tint has-[:checked]:text-brand-strong">
                    <input type="radio" name="gender" value="{{ $g }}" @checked($v('gender') === $g) class="sr-only">{{ __('signup.gender_'.$g) }}
                </label>
            @endforeach
        </div>
        @error('gender')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
    </div>
</fieldset>

<fieldset class="space-y-3">
    <legend class="flex items-center gap-2 text-xs font-bold uppercase tracking-wide text-brand mb-1"><x-ui.icon name="students" class="w-4 h-4" /> {{ __('signup.section_guardian') }}</legend>
    <div class="grid sm:grid-cols-2 gap-3">
        <x-ui.field :label="__('signup.guardian_bn')" name="guardian_name" required>
            <x-ui.input name="guardian_name" :value="$v('guardian_name')" lang="bn" :placeholder="__('signup.guardian_bn_ph')" />
        </x-ui.field>
        <x-ui.field :label="__('signup.guardian_en')" name="guardian_name_en" required>
            <x-ui.input name="guardian_name_en" :value="$v('guardian_name_en')" lang="en" :placeholder="__('signup.guardian_en_ph')" />
        </x-ui.field>
    </div>
</fieldset>
