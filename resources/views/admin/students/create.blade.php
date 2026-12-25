{{-- The one page for a new student (owner 2026-12-25): account, and if wanted course and fee, typed from a paper form or not.
     Only the fields the chosen course needs are shown; hidden groups are disabled fieldsets, so they are not sent. --}}
<x-layout.admin :title="__('students.new_student')" :heading="__('students.new_student')">
    @if ($withCourse)
        <x-slot:actions>
            <x-ui.button :href="route('admin.students.admission.paper')" variant="secondary" class="btn-outline"><x-ui.icon name="printer" class="w-4 h-4" /> {{ __('admission.print_form') }}</x-ui.button>
        </x-slot:actions>
    @endif
    @if (session('admitted')) @include('admin.students._admission-slip', ['a' => session('admitted')]) @endif

    <div>
    <div x-data="studentEntry(@js([
            'rules' => $rules, 'course' => (string) old('course_id', ''), 'fee' => old('fee_status', 'paid'), 'method' => old('payment_method', 'cash'),
            'attendance' => (string) old('attendance', ''), 'mode' => old('password_mode', 'generate'), 'roll' => (string) old('roll', ''),
            'rollUrl' => route('admin.students.roll-check'),
         ]))">
        <form method="POST" action="{{ route('admin.students.store') }}" class="space-y-6" @submit="sending = true">
            @csrf
            <x-ui.card>
                <h2 class="mb-4 font-bold text-ink">{{ __('admission.student') }}</h2>
                @error('confirm_new')
                    <div class="mb-5 rounded-xl border border-amber-400/50 bg-amber-50 dark:bg-amber-500/10 p-3 text-sm text-ink">
                        <p>{{ $message }}</p>
                        <label class="mt-2 flex items-center gap-2 font-semibold"><input type="checkbox" name="confirm_new" value="1" class="rounded border-line text-brand"> {{ __('admission.confirm_new') }}</label>
                    </div>
                @enderror

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <label for="roll" class="block text-sm font-semibold text-ink">{{ __('students.roll_number') }}</label>
                        <x-ui.input name="roll" x-model="roll" @input="rollTyped()" inputmode="numeric" maxlength="50" autocomplete="off"
                                    :placeholder="__('admission.roll_auto', ['roll' => bn($nextRoll)])" x-bind:aria-invalid="rollState === 'taken'" aria-describedby="roll-state" />
                        <p id="roll-state" role="status" x-show="rollText" x-cloak x-text="rollText" class="text-xs font-semibold" :class="rollState === 'taken' ? 'text-danger' : 'text-brand'"></p>
                        @error('roll')<p x-show="! rollText" id="{{ field_error_id('roll') }}" class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
                    </div>
                    <div class="space-y-1.5">
                        <label for="phone" class="block text-sm font-semibold text-ink">{{ __('admission.phone') }} <span x-show="rule.gated" x-cloak class="text-danger">*</span></label>
                        <x-ui.input name="phone" type="tel" inputmode="tel" autocomplete="off" :value="old('phone')" placeholder="01XXXXXXXXX" />
                        @error('phone')<p id="{{ field_error_id('phone') }}" class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
                    </div>
                    <x-ui.field :label="__('students.name')" name="name" required><x-ui.input name="name" autocomplete="off" :value="old('name')" /></x-ui.field>
                    <x-ui.field :label="__('students.name_en')" name="name_en"><x-ui.input name="name_en" autocomplete="off" lang="en" :value="old('name_en')" /></x-ui.field>
                    <x-ui.field :label="__('students.guardian_name')" name="guardian_name" required><x-ui.input name="guardian_name" autocomplete="off" :value="old('guardian_name')" /></x-ui.field>
                    <x-ui.field :label="__('students.guardian_name_en')" name="guardian_name_en"><x-ui.input name="guardian_name_en" autocomplete="off" lang="en" :value="old('guardian_name_en')" /></x-ui.field>
                    <div class="space-y-1.5">
                        <p id="gender-label" class="text-sm font-semibold text-ink">{{ __('registration.gender') }} <span class="text-danger">*</span></p>
                        <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-labelledby="gender-label">
                            @foreach (['male', 'female'] as $g)
                                <label class="gender-tile is-row press">
                                    <input type="radio" name="gender" value="{{ $g }}" required @checked(old('gender') === $g) class="sr-only">
                                    <span class="text-sm font-bold">{{ __('registration.gender_'.$g) }}</span>
                                    <span class="gender-check" aria-hidden="true"><x-ui.icon name="check" class="w-3.5 h-3.5" /></span>
                                    <x-ui.avatar :gender="$g" size="sm" class="ml-auto" />
                                </label>
                            @endforeach
                        </div>
                        @error('gender')<p id="{{ field_error_id('gender') }}" class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
                    </div>
                    <x-ui.field :label="__('students.email_optional')" name="email">
                        <x-ui.input name="email" type="email" autocomplete="off" :value="old('email')" />
                    </x-ui.field>
                </div>
            </x-ui.card>

            @if ($withCourse)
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

            @endif

            <x-ui.card>
                <h2 class="mb-4 font-bold text-ink">{{ __('students.password_heading') }}</h2>
                <div class="space-y-3">
                    @foreach (['generate', 'manual'] as $m)
                        <label class="flex items-center gap-2 text-sm text-ink"><input type="radio" name="password_mode" value="{{ $m }}" x-model="mode" class="text-brand focus:ring-brand"> {{ __('students.password_'.$m) }}</label>
                    @endforeach
                    <fieldset x-show="mode === 'manual'" x-cloak :disabled="mode !== 'manual'">
                        <x-ui.field name="password"><x-ui.input name="password" type="text" autocomplete="off" aria-label="{{ __('students.password_manual') }}" :placeholder="__('students.password_min_placeholder')" /></x-ui.field>
                    </fieldset>
                </div>
            </x-ui.card>

            <div class="flex justify-end gap-3">
                <x-ui.button :href="route('admin.students.index')" variant="ghost">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" x-bind:disabled="sending || rollState === 'taken'">{{ __('admission.save') }}</x-ui.button>
            </div>
        </form>
    </div>
    </div>
</x-layout.admin>
