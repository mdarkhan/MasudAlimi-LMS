{{-- One page to enter a filled-in paper form (owner 2026-12-25): account, course and fee together. Only the fields the
     chosen course needs are shown; hidden groups are disabled fieldsets, so they are not sent. --}}
<x-layout.admin :title="__('admission.title')" :heading="__('admission.title')">
    @if (session('admitted')) @include('admin.students._admission-slip', ['a' => session('admitted')]) @endif

    <div class="max-w-3xl" x-data="{
            rules: @js($rules), who: @js(old('who', 'new')), course: @js((string) old('course_id', '')), fee: @js(old('fee_status', 'paid')),
            method: @js(old('payment_method', 'cash')), attendance: @js(old('attendance', '')), sending: false,
            get rule() { return this.rules[this.course] || { fee: 0, attendance: false, reason: false, accounts: [] }; },
            get paying() { return this.rule.fee > 0 && this.fee === 'paid'; },
         }">
        <div class="mb-4 flex justify-end">
            <x-ui.button :href="route('admin.students.admission.paper')" variant="secondary"><x-ui.icon name="document" class="w-4 h-4" /> {{ __('admission.print_form') }}</x-ui.button>
        </div>

        <form method="POST" action="{{ route('admin.students.admission.store') }}" class="space-y-6" @submit="sending = true">
            @csrf
            <x-ui.card>
                <h2 class="mb-4 font-bold text-ink">{{ __('admission.student') }}</h2>
                <div class="mb-5 flex flex-wrap gap-2" role="radiogroup" aria-label="{{ __('admission.who') }}">
                    @foreach (['new', 'existing'] as $w)
                        <label class="pay-choice press" :class="{ 'is-on': who === '{{ $w }}' }">
                            <input type="radio" name="who" value="{{ $w }}" x-model="who" class="sr-only"><span class="pl-2 text-sm font-semibold">{{ __('admission.who_'.$w) }}</span>
                        </label>
                    @endforeach
                </div>

                @error('confirm_new')
                    <div class="mb-5 rounded-xl border border-amber-400/50 bg-amber-50 dark:bg-amber-500/10 p-3 text-sm text-ink">
                        <p>{{ $message }}</p>
                        <label class="mt-2 flex items-center gap-2 font-semibold"><input type="checkbox" name="confirm_new" value="1" class="rounded border-line text-brand"> {{ __('admission.confirm_new') }}</label>
                    </div>
                @enderror

                <div class="grid gap-4 sm:grid-cols-2">
                    <fieldset class="contents" x-show="who === 'existing'" x-cloak :disabled="who !== 'existing'">
                        <x-ui.field :label="__('students.roll_number')" name="roll" required>
                            <x-ui.input name="roll" :value="old('roll')" inputmode="numeric" autocomplete="off" />
                        </x-ui.field>
                    </fieldset>
                    <fieldset class="contents" x-show="who === 'new'" :disabled="who !== 'new'">
                        <x-ui.field :label="__('students.name')" name="name" required><x-ui.input name="name" autocomplete="off" :value="old('name')" /></x-ui.field>
                        <x-ui.field :label="__('students.name_en')" name="name_en"><x-ui.input name="name_en" autocomplete="off" lang="en" :value="old('name_en')" /></x-ui.field>
                        <x-ui.field :label="__('students.guardian_name')" name="guardian_name" required><x-ui.input name="guardian_name" autocomplete="off" :value="old('guardian_name')" /></x-ui.field>
                        <x-ui.field :label="__('students.guardian_name_en')" name="guardian_name_en"><x-ui.input name="guardian_name_en" autocomplete="off" lang="en" :value="old('guardian_name_en')" /></x-ui.field>
                        <x-ui.field :label="__('admission.phone')" name="phone" required><x-ui.input name="phone" type="tel" inputmode="tel" autocomplete="off" :value="old('phone')" placeholder="01XXXXXXXXX" /></x-ui.field>
                    </fieldset>
                    <div class="space-y-1.5">
                        <label for="gender" class="block text-sm font-semibold text-ink">{{ __('registration.gender') }} <span x-show="who === 'new'" class="text-danger">*</span></label>
                        <x-ui.select name="gender">
                            <option value="">—</option>
                            @foreach (['male', 'female'] as $g)<option value="{{ $g }}" @selected(old('gender') === $g)>{{ __('registration.gender_'.$g) }}</option>@endforeach
                        </x-ui.select>
                        <p x-show="who === 'existing'" x-cloak class="text-xs text-muted">{{ __('admission.gender_if_missing') }}</p>
                        @error('gender')<p id="{{ field_error_id('gender') }}" class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card>
                <h2 class="mb-4 font-bold text-ink">{{ __('admission.course') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.field :label="__('nav.courses')" name="course_id" class="sm:col-span-2">
                        <x-ui.select name="course_id" x-model="course">
                            <option value="">{{ __('admission.course_none') }}</option>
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
                                <option value="waived">{{ __('admission.fee_waived') }}</option>
                            </x-ui.select>
                        </x-ui.field>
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
                            <x-ui.input name="amount" inputmode="numeric" autocomplete="off" :value="old('amount')" x-bind:placeholder="rule.fee" />
                            @error('amount')<p id="{{ field_error_id('amount') }}" class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
                        </div>
                        <x-ui.field :label="__('registration.paid_on')" name="paid_on" required>
                            <x-ui.input type="date" name="paid_on" :value="old('paid_on', now()->toDateString())" max="{{ now()->toDateString() }}" required />
                        </x-ui.field>
                    </fieldset>
                </div>
            </x-ui.card>

            <div class="flex justify-end"><x-ui.button type="submit" x-bind:disabled="sending">{{ __('admission.save') }}</x-ui.button></div>
        </form>
    </div>
</x-layout.admin>
