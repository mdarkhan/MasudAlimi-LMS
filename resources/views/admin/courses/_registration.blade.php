{{-- Course registration settings (owner 2026-12-20). Shared by create and edit; $course is null on create.
     Any choice other than "none" makes the course open only to its enrolled students (every student). --}}
@php
    $v = fn ($field, $default = null) => old($field, $course?->{$field} ?? $default);
    $closes = old('registration_closes_at', $course?->registration_closes_at?->format('Y-m-d\TH:i'));
    $starts = old('class_starts_on', $course?->class_starts_on?->format('Y-m-d'));
@endphp
<div class="border-t border-line pt-5 space-y-4" x-data="{ mode: @js($v('registration', 'none')) }">
    <div>
        <p class="text-sm font-semibold text-ink">{{ __('registration.admin_heading') }}</p>
        <p class="text-xs text-muted">{{ __('registration.admin_intro') }}</p>
    </div>

    <div class="segmented" role="radiogroup" aria-label="{{ __('registration.admin_heading') }}">
        @foreach (\App\Models\Course::REGISTRATIONS as $r)
            <label class="segmented-item cursor-pointer" :aria-current="mode === '{{ $r }}' ? 'true' : 'false'">
                <input type="radio" name="registration" value="{{ $r }}" x-model="mode" class="sr-only">
                {{ __('registration.admin_mode_'.$r) }}
            </label>
        @endforeach
    </div>
    <p class="text-xs text-muted" x-show="mode !== 'none'" x-cloak>{{ __('registration.admin_gate_note') }}</p>

    <div x-show="mode !== 'none'" x-cloak class="space-y-4">
        <div class="grid gap-3 sm:grid-cols-2">
            <x-ui.field :label="__('registration.fact_starts')" name="class_starts_on">
                <x-ui.input type="date" name="class_starts_on" :value="$starts" />
            </x-ui.field>
            <x-ui.field :label="__('registration.fact_deadline')" name="registration_closes_at" :hint="__('registration.admin_deadline_hint')">
                <x-ui.input type="datetime-local" name="registration_closes_at" :value="$closes" />
            </x-ui.field>
            <x-ui.field :label="__('registration.fact_schedule')" name="class_schedule">
                <x-ui.input name="class_schedule" maxlength="150" :value="$v('class_schedule')" placeholder="{{ __('registration.admin_schedule_ph') }}" />
            </x-ui.field>
            <x-ui.field :label="__('registration.fact_mode')" name="class_mode">
                <x-ui.input name="class_mode" maxlength="100" :value="$v('class_mode')" placeholder="{{ __('registration.admin_mode_ph') }}" />
            </x-ui.field>
            <x-ui.field :label="__('registration.admin_fee')" name="fee" :hint="__('registration.admin_fee_hint')">
                <x-ui.input type="number" name="fee" min="0" :value="$v('fee')" />
            </x-ui.field>
            <x-ui.field :label="__('registration.admin_seats')" name="seats" :hint="__('registration.admin_seats_hint')">
                <x-ui.input type="number" name="seats" min="1" :value="$v('seats')" />
            </x-ui.field>
        </div>
        <x-ui.field :label="__('registration.fact_eligibility')" name="eligibility" :hint="__('registration.admin_eligibility_hint')">
            <x-ui.input name="eligibility" maxlength="150" :value="$v('eligibility')" />
        </x-ui.field>
        <x-ui.field :label="__('registration.admin_payment_info')" name="payment_info" :hint="__('registration.admin_payment_info_hint')">
            <x-ui.textarea name="payment_info" rows="3" maxlength="1000">{{ $v('payment_info') }}</x-ui.textarea>
        </x-ui.field>
        <x-ui.field :label="__('registration.details')" name="details" :hint="__('notices.body_hint')">
            <x-ui.textarea name="details" rows="6" maxlength="5000">{{ $v('details') }}</x-ui.textarea>
        </x-ui.field>
        <x-ui.field :label="__('registration.admin_group_link')" name="group_link" :hint="__('registration.admin_group_link_hint')">
            <x-ui.input name="group_link" type="url" dir="ltr" maxlength="500" :value="$v('group_link')" placeholder="https://chat.whatsapp.com/…" />
        </x-ui.field>
        @if ($course?->requiresEnrollment())
            <p class="text-sm">
                <a href="{{ route('courses.register', $course) }}" target="_blank" class="font-semibold text-brand hover:underline">{{ __('registration.admin_open_page') }}</a>
                · <a href="{{ route('admin.enrollment-requests.index', ['course' => $course->id]) }}" class="font-semibold text-brand hover:underline">{{ __('registration.staff_open') }}</a>
            </p>
        @endif
    </div>
</div>
