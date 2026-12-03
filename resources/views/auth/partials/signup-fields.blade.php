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
