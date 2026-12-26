{{-- The course part of a staff entry (owner 2026-12-25/26), shared by the new-student page and the existing-student "put on a course"
     page: course, online/offline, and the fee paid (by the student or the সমাজ কল্যাণ ফান্ড, whole or part) / part scholarship / waived. Lives inside a studentEntry() Alpine scope. --}}
<div class="grid gap-4 sm:grid-cols-2">
    <x-ui.field :label="__('nav.courses')" name="course_id" class="sm:col-span-2">
        <x-ui.select name="course_id" x-model="course" :required="! $allowNone">
            <option value="">{{ $allowNone ? __('admission.course_none') : __('admission.course_pick') }}</option>
            @foreach ($courses as $c)
                <option value="{{ $c->id }}">{{ $c->title }}{{ $c->is_free ? ' ('.__('admission.course_free').')' : ($c->hasFee() ? ' ('.__('registration.fee_amount', ['amount' => bn(number_format($c->fee))]).')' : '') }}</option>
            @endforeach
        </x-ui.select>
        @error('course')<p class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
    </x-ui.field>

    <fieldset class="contents" x-show="rule.attendance" x-cloak :disabled="! rule.attendance">
        <x-ui.field :label="__('registration.attendance')" name="attendance" required>
            <x-ui.select name="attendance" x-model="attendance">
                <option value="">—</option>
                @foreach (['offline', 'online'] as $m)<option value="{{ $m }}">{{ __('registration.attendance_'.$m) }}</option>@endforeach
            </x-ui.select>
        </x-ui.field>
        <div x-show="rule.reason && attendance === 'online'">
            <x-ui.field :label="__('registration.attendance_reason')" name="attendance_reason" required>
                <x-ui.input name="attendance_reason" maxlength="500" autocomplete="off" :value="old('attendance_reason')" />
            </x-ui.field>
        </div>
    </fieldset>

    <fieldset class="contents" x-show="rule.fee > 0" x-cloak :disabled="rule.fee <= 0">
        <x-ui.field :label="__('admission.fee')" name="fee_status" required>
            <x-ui.select name="fee_status" x-model="fee">
                <option value="paid">{{ __('admission.fee_paid') }}</option>
                <option value="fund_full">{{ __('admission.fee_fund_full') }}</option>
                <option value="fund_part">{{ __('admission.fee_fund_part') }}</option>
                <option value="scholarship">{{ __('admission.fee_scholarship') }}</option>
                <option value="waived">{{ __('admission.fee_waived') }}</option>
            </x-ui.select>
        </x-ui.field>
        <fieldset class="contents" x-show="fee === 'fund_part'" :disabled="fee !== 'fund_part'">
            <div class="space-y-1.5">
                <label for="fund_amount" class="block text-sm font-semibold text-ink">{{ __('admission.fund_amount') }} <span class="text-danger">*</span></label>
                <x-ui.input name="fund_amount" inputmode="numeric" maxlength="7" autocomplete="off" :value="old('fund_amount')" />
                <p class="text-xs text-muted">{{ __('admission.fund_amount_hint') }}</p>
                @error('fund_amount')<p id="{{ field_error_id('fund_amount') }}" class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
            </div>
        </fieldset>
        <fieldset class="contents" x-show="fee === 'scholarship'" :disabled="fee !== 'scholarship'">
            <div class="space-y-1.5">
                <label for="scholarship_percent" class="block text-sm font-semibold text-ink">{{ __('admission.percent') }} <span class="text-danger">*</span></label>
                <x-ui.input name="scholarship_percent" x-model="percent" inputmode="numeric" maxlength="3" autocomplete="off" placeholder="৫০" />
                <p x-show="due !== null" class="text-xs font-semibold text-brand" x-text="@js(__('admission.rest_amount')).replace(':amount', money(due))"></p>
                @error('scholarship_percent')<p id="{{ field_error_id('scholarship_percent') }}" class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
            </div>
            <x-ui.field :label="__('admission.rest')" name="rest" required>
                <x-ui.select name="rest" x-model="rest">
                    <option value="now">{{ __('admission.rest_now') }}</option>
                    <option value="later">{{ __('admission.rest_later') }}</option>
                </x-ui.select>
            </x-ui.field>
        </fieldset>
    </fieldset>

    <fieldset class="contents" x-show="paying" x-cloak :disabled="! paying">
        <x-ui.field :label="__('registration.method')" name="payment_method" required>
            <x-ui.select name="payment_method" x-model="method">
                @foreach ($methods as $m)<option value="{{ $m }}">{{ __('registration.method_'.$m) }}</option>@endforeach
            </x-ui.select>
        </x-ui.field>
        <fieldset class="contents" x-show="method === 'bank' || method === 'other'" :disabled="method !== 'bank' && method !== 'other'">
            <x-ui.field :label="__('admission.via')" name="payment_via" required><x-ui.input name="payment_via" maxlength="60" autocomplete="off" :value="old('payment_via')" /></x-ui.field>
        </fieldset>
        <fieldset class="contents" x-show="method !== 'cash'" :disabled="method === 'cash'">
            <div x-show="rule.accounts.length > 0">
                <x-ui.field :label="__('admission.account')" name="payment_account_id" required>
                    <x-ui.select name="payment_account_id">
                        <template x-for="a in rule.accounts" :key="a.id"><option :value="a.id" x-text="a.label" :selected="a.id == {{ (int) old('payment_account_id') }}"></option></template>
                    </x-ui.select>
                </x-ui.field>
            </div>
            <x-ui.field :label="__('admission.payer_number')" name="payer_number" required><x-ui.input name="payer_number" type="tel" inputmode="tel" autocomplete="off" maxlength="30" :value="old('payer_number')" /></x-ui.field>
        </fieldset>
        <div class="space-y-1.5">
            <label for="trx_id" class="block text-sm font-semibold text-ink"><span x-text="method === 'cash' ? @js(__('registration.receipt_no')) : @js(__('registration.trx_id'))">{{ __('registration.receipt_no') }}</span> <span class="text-danger">*</span></label>
            <x-ui.input name="trx_id" maxlength="40" autocomplete="off" :value="old('trx_id')" />
            @error('trx_id')<p id="{{ field_error_id('trx_id') }}" class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
        </div>
        <div class="space-y-1.5">
            <label for="amount" class="block text-sm font-semibold text-ink">{{ __('registration.amount') }} <span class="text-danger">*</span></label>
            <x-ui.input name="amount" inputmode="numeric" autocomplete="off" :value="old('amount')" x-bind:placeholder="due ?? rule.fee" />
            @error('amount')<p id="{{ field_error_id('amount') }}" class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
        </div>
        <x-ui.field :label="__('registration.paid_on')" name="paid_on" required>
            <x-ui.input type="date" name="paid_on" :value="old('paid_on', now()->toDateString())" max="{{ now()->toDateString() }}" required />
        </x-ui.field>
    </fieldset>
</div>
