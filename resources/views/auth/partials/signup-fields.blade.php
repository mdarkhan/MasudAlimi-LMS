{{-- Names, gender and guardian — shared by the email sign-up and the "complete your profile after Google" step.
     Each block is an x-auth.section panel (owner 2026-12-21: section titles large, field labels small). --}}
@php $v = fn ($k) => old($k, $prefill[$k] ?? ''); @endphp
<input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">

<x-auth.section icon="profile" :title="__('signup.section_person')" :hint="__('signup.section_person_hint')" step="1">
    <div class="grid sm:grid-cols-2 gap-3">
        <x-ui.field :label="__('signup.name_bn')" name="name" required>
            <x-ui.input name="name" :value="$v('name')" autocomplete="name" lang="bn" :placeholder="__('signup.name_bn_ph')" />
        </x-ui.field>
        <x-ui.field :label="__('signup.name_en')" name="name_en" required>
            <x-ui.input name="name_en" :value="$v('name_en')" autocomplete="name" lang="en" :placeholder="__('signup.name_en_ph')" />
        </x-ui.field>
    </div>

    {{-- Gender (owner 2026-12-21): a women-only course and seats per gender use it; it also picks the avatar. --}}
    <div class="mt-4">
        <p class="signup-label mb-2">{{ __('signup.gender') }} <span class="text-rose-500" aria-hidden="true">*</span></p>
        <div class="grid grid-cols-2 gap-3 max-w-md" role="radiogroup" aria-label="{{ __('signup.gender') }}">
            @foreach (\App\Models\User::GENDERS as $g)
                <label class="gender-tile press">
                    <input type="radio" name="gender" value="{{ $g }}" @checked($v('gender') === $g) class="sr-only">
                    <x-ui.avatar :gender="$g" size="lg" />
                    <span class="text-sm font-bold">{{ __('signup.gender_'.$g) }}</span>
                    <span class="gender-check" aria-hidden="true"><x-ui.icon name="check" class="w-3.5 h-3.5" /></span>
                </label>
            @endforeach
        </div>
        @error('gender')<p class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
    </div>
</x-auth.section>

<x-auth.section icon="students" :title="__('signup.section_guardian')" :hint="__('signup.section_guardian_hint')" step="2">
    <div class="grid sm:grid-cols-2 gap-3">
        <x-ui.field :label="__('signup.guardian_bn')" name="guardian_name" required>
            <x-ui.input name="guardian_name" :value="$v('guardian_name')" lang="bn" :placeholder="__('signup.guardian_bn_ph')" />
        </x-ui.field>
        <x-ui.field :label="__('signup.guardian_en')" name="guardian_name_en" required>
            <x-ui.input name="guardian_name_en" :value="$v('guardian_name_en')" lang="en" :placeholder="__('signup.guardian_en_ph')" />
        </x-ui.field>
    </div>
</x-auth.section>
