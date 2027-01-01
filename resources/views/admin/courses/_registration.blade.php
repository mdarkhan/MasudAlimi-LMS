{{-- Course registration settings (owner 2026-12-20, round 2 2026-12-21). Shared by create and edit; $course is null on
     create. Any choice other than "none" makes the course open only to its enrolled students (every student). --}}
@php
    $v = fn ($field, $default = null) => old($field, $course?->{$field} ?? $default);
    $closes = old('registration_closes_at', $course?->registration_closes_at?->format('Y-m-d\TH:i'));
    $starts = old('class_starts_on', $course?->class_starts_on?->format('Y-m-d'));
    $ends = old('class_ends_on', $course?->class_ends_on?->format('Y-m-d'));
    $byGender = (bool) old('seats_by_gender', $course?->hasGenderSeats() ?? false);
    $allAccounts = \App\Models\PaymentAccount::query()->ordered()->get();
    $picked = array_map('intval', (array) old('payment_account_ids', $course?->payment_account_ids ?? []));
    $box = 'flex items-center gap-2 rounded-xl border border-line bg-card px-3 py-2 text-sm cursor-pointer hover:border-brand/40 has-[:checked]:border-brand has-[:checked]:bg-brand-tint/50';
@endphp
<div class="border-t border-line pt-5 space-y-4" x-data="{ free: @js((bool) $v('is_free', false)), mode: @js($v('registration', 'none')), byGender: @js($byGender), choice: @js((bool) $v('attendance_choice', true)) }">
    {{-- Free or paid (owner 2026-12-22) --}}
    <div>
        <p class="text-sm font-semibold text-ink mb-2">{{ __('courses.kind') }}</p>
        <div class="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="{{ __('courses.kind') }}">
            @foreach (['1' => 'free', '0' => 'paid'] as $value => $kind)
                <label class="press cursor-pointer rounded-xl border px-4 py-3" :class="free === {{ $value ? 'true' : 'false' }} ? 'border-brand bg-brand text-brand-ink' : 'border-line bg-card text-ink'">
                    <input type="radio" name="is_free" value="{{ $value }}" class="sr-only" @change="free = {{ $value ? 'true' : 'false' }}" @checked((bool) $v('is_free', false) === (bool) $value)>
                    <span class="block font-bold">{{ __('courses.kind_'.$kind) }}</span>
                    <span class="block text-xs opacity-85">{{ __('courses.kind_'.$kind.'_hint') }}</span>
                </label>
            @endforeach
        </div>
        @error('is_free')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
    </div>

    {{-- The ustaz decides per free course whether a certificate is given, and after how many classes --}}
    <div class="rounded-xl border border-line p-3" x-show="free" x-cloak x-data="{ cert: @js((bool) $v('auto_certificate', false)) }">
        <label class="flex items-start gap-3 cursor-pointer">
            <input type="checkbox" name="auto_certificate" value="1" x-model="cert" class="mt-0.5 rounded border-line text-brand">
            <span><span class="block text-sm font-semibold text-ink">{{ __('courses.auto_certificate') }}</span>
                <span class="block text-xs text-muted">{{ __('courses.auto_certificate_hint') }}</span></span>
        </label>
        <div x-show="cert" x-cloak class="mt-3 max-w-xs sm:ml-7">
            <x-ui.field :label="__('courses.certificate_lessons')" name="certificate_lessons" :hint="__('courses.certificate_lessons_hint')">
                <x-ui.input type="number" name="certificate_lessons" min="1" max="1000" :value="$v('certificate_lessons')" :placeholder="__('courses.certificate_lessons_ph')" />
            </x-ui.field>
        </div>
    </div>

    <div x-show="! free" x-cloak class="space-y-4">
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

    <div x-show="mode !== 'none'" x-cloak class="space-y-5">
        {{-- Dates and schedule --}}
        <div class="grid gap-3 sm:grid-cols-2">
            <x-ui.field :label="__('registration.fact_starts')" name="class_starts_on">
                <x-ui.input type="date" name="class_starts_on" :value="$starts" />
            </x-ui.field>
            <x-ui.field :label="__('registration.fact_ends')" name="class_ends_on" :hint="__('registration.admin_ends_hint')">
                <x-ui.input type="date" name="class_ends_on" :value="$ends" />
            </x-ui.field>
            <x-ui.field :label="__('registration.fact_schedule')" name="class_schedule">
                <x-ui.input name="class_schedule" maxlength="150" :value="$v('class_schedule')" placeholder="{{ __('registration.admin_schedule_ph') }}" />
            </x-ui.field>
            <x-ui.field :label="__('registration.fact_mode')" name="class_mode">
                <x-ui.input name="class_mode" maxlength="100" :value="$v('class_mode')" placeholder="{{ __('registration.admin_mode_ph') }}" />
            </x-ui.field>
            <x-ui.field :label="__('registration.fact_deadline')" name="registration_closes_at" :hint="__('registration.admin_deadline_hint')">
                <x-ui.input type="datetime-local" name="registration_closes_at" :value="$closes" />
            </x-ui.field>
        </div>

        {{-- Fee and offer (owner 2027-01-01): type the regular fee, then either a percent or the fee itself; the other one
             is filled in. Only the regular fee and the fee are saved, the fee being what is charged. --}}
        <fieldset class="space-y-2" x-data="courseFee(@js((string) $v('regular_fee', '')), @js((string) $v('fee', '')))">
            <legend class="text-sm font-medium text-ink">{{ __('registration.section_fee') }}</legend>
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.field :label="__('registration.admin_regular_fee')" name="regular_fee">
                    <x-ui.input type="number" name="regular_fee" min="0" :value="$v('regular_fee')" x-model="regular" x-on:input="fromRegular()" />
                </x-ui.field>
                <x-ui.field :label="__('registration.admin_discount')" name="discount_percent">
                    <x-ui.input type="number" id="discount_percent" min="0" max="99" step="1" x-model="percent" x-on:input="fromPercent()" />
                </x-ui.field>
                <x-ui.field :label="__('registration.admin_fee')" name="fee">
                    <x-ui.input type="number" name="fee" min="0" :value="$v('fee')" x-model="fee" x-on:input="fromFee()" />
                </x-ui.field>
            </div>
            <p class="text-xs text-muted">{{ __('registration.admin_fee_hint') }} {{ __('registration.admin_offer_hint') }}</p>
            {{-- Preview of the offer as visitors see it --}}
            <p class="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-lg bg-brand-tint px-3 py-2 text-sm text-ink" x-show="offer" x-cloak>
                <span class="text-muted">{{ __('registration.admin_offer_preview') }}</span>
                <del class="tabular-nums text-muted" x-text="offer && '{{ __('registration.fee_amount', ['amount' => '__A__']) }}'.replace('__A__', offer.regular.toLocaleString('en-IN'))"></del>
                <span class="font-bold tabular-nums" x-text="offer && '{{ __('registration.fee_amount', ['amount' => '__A__']) }}'.replace('__A__', offer.fee.toLocaleString('en-IN'))"></span>
                <span class="rounded-full bg-amber-300 px-2 py-0.5 text-xs font-bold text-amber-950" x-text="offer && '{{ __('registration.discount_off', ['p' => '__P__']) }}'.replace('__P__', offer.percent)"></span>
            </p>
        </fieldset>

        {{-- Online or offline --}}
        <fieldset class="space-y-2 rounded-xl border border-line p-3">
            <label class="flex items-start gap-3 cursor-pointer">
                <input type="checkbox" name="attendance_choice" value="1" x-model="choice" class="mt-0.5 rounded border-line text-brand">
                <span><span class="block text-sm font-semibold text-ink">{{ __('registration.admin_attendance') }}</span>
                    <span class="block text-xs text-muted">{{ __('registration.admin_attendance_hint') }}</span></span>
            </label>
            <label class="flex items-start gap-3 cursor-pointer border-t border-line pt-2" x-show="choice">
                <input type="checkbox" name="online_needs_reason" value="1" @checked((bool) $v('online_needs_reason', true)) class="mt-0.5 rounded border-line text-brand">
                <span><span class="block text-sm font-semibold text-ink">{{ __('registration.admin_online_reason') }}</span>
                    <span class="block text-xs text-muted">{{ __('registration.admin_online_reason_hint') }}</span></span>
            </label>
        </fieldset>

        {{-- Who may take part --}}
        <fieldset class="space-y-2">
            <legend class="text-sm font-medium text-ink">{{ __('registration.fact_eligibility') }}</legend>
            <div class="flex flex-wrap gap-2">
                @foreach (['audience_female', 'audience_male', 'audience_children'] as $a)
                    <label class="{{ $box }}">
                        <input type="checkbox" name="{{ $a }}" value="1" @checked((bool) $v($a, false)) class="rounded border-line text-brand">
                        {{ __('registration.admin_'.$a) }}
                    </label>
                @endforeach
            </div>
            <p class="text-xs text-muted">{{ __('registration.admin_audience_hint') }}</p>
            <x-ui.input name="eligibility" maxlength="150" :value="$v('eligibility')" placeholder="{{ __('registration.admin_eligibility_ph') }}" aria-label="{{ __('registration.admin_eligibility_ph') }}" />
        </fieldset>

        {{-- Seats --}}
        <fieldset class="space-y-2">
            <legend class="text-sm font-medium text-ink">{{ __('registration.admin_seats') }}</legend>
            <div class="segmented">
                <label class="segmented-item cursor-pointer" :aria-current="! byGender ? 'true' : 'false'">
                    <input type="radio" name="seats_by_gender" value="0" class="sr-only" @change="byGender = false" @checked(! $byGender)> {{ __('registration.admin_seats_total') }}</label>
                <label class="segmented-item cursor-pointer" :aria-current="byGender ? 'true' : 'false'">
                    <input type="radio" name="seats_by_gender" value="1" class="sr-only" @change="byGender = true" @checked($byGender)> {{ __('registration.admin_seats_gender') }}</label>
            </div>
            <div x-show="! byGender" class="max-w-xs">
                <x-ui.input type="number" name="seats" min="1" aria-label="{{ __('registration.admin_seats') }}" :value="$v('seats')" :placeholder="__('registration.admin_seats_ph')" />
            </div>
            <div x-show="byGender" x-cloak class="grid gap-3 grid-cols-2 max-w-md">
                <x-ui.field :label="__('registration.seats_label_male')" name="seats_male"><x-ui.input type="number" name="seats_male" min="1" :value="$v('seats_male')" /></x-ui.field>
                <x-ui.field :label="__('registration.seats_label_female')" name="seats_female"><x-ui.input type="number" name="seats_female" min="1" :value="$v('seats_female')" /></x-ui.field>
            </div>
            <p class="text-xs text-muted">{{ __('registration.admin_seats_hint') }}</p>
        </fieldset>

        {{-- Where the fee is paid --}}
        <fieldset class="space-y-2">
            <legend class="text-sm font-medium text-ink">{{ __('registration.admin_accounts') }}</legend>
            @if ($allAccounts->isEmpty())
                <p class="text-sm text-muted">{{ __('registration.admin_accounts_none') }}
                    @if (auth()->user()?->hasPermission('payments.setup'))
                        <a href="{{ route('admin.payment-accounts.index') }}" class="tap font-semibold text-brand hover:underline">{{ __('nav.payment_accounts') }}</a>
                    @endif</p>
            @else
                <div class="flex flex-wrap gap-2">
                    @foreach ($allAccounts as $acc)
                        <label class="{{ $box }} {{ $acc->is_active ? '' : 'opacity-60' }}">
                            <input type="checkbox" name="payment_account_ids[]" value="{{ $acc->id }}" @checked(in_array($acc->id, $picked, true)) class="rounded border-line text-brand">
                            <x-payment.badge :kind="$acc->kind" size="sm" :label="$acc->label" />
                            @unless ($acc->is_active)<span class="text-xs text-muted">({{ __('payments.inactive') }})</span>@endunless
                        </label>
                    @endforeach
                </div>
                <p class="text-xs text-muted">{{ __('registration.admin_accounts_hint') }}</p>
            @endif
        </fieldset>

        <x-ui.field :label="__('registration.details')" name="details" :hint="__('registration.admin_details_hint')">
            <x-ui.rich-editor name="details" :value="$course?->detailsHtml() ?? ''" :label="__('registration.details')" minHeight="min-h-[10rem]" />
        </x-ui.field>
        <x-ui.field :label="__('registration.admin_group_link')" name="group_link" :hint="__('registration.admin_group_link_hint')">
            <x-ui.input name="group_link" type="url" dir="ltr" maxlength="500" :value="$v('group_link')" placeholder="https://chat.whatsapp.com/…" />
        </x-ui.field>
        @if ($course?->requiresEnrollment())
            <p class="text-sm">
                <a href="{{ route('courses.register', $course) }}" target="_blank" class="tap font-semibold text-brand hover:underline">{{ __('registration.admin_open_page') }}</a>
                · <a href="{{ route('admin.enrollment-requests.index', ['course' => $course->id]) }}" class="tap font-semibold text-brand hover:underline">{{ __('registration.staff_open') }}</a>
            </p>
        @endif
    </div>
    </div>
</div>
