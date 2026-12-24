{{-- The fee payment fields (owner 2026-12-21): STEP 1 — how the fee was paid: one button per payment account (its QR and
     details below) or "ক্যাশ / অফলাইন" (handed to the ustaz); STEP 2 — the details: for an account, the app used,
     sender number and TrxID (a channel not listed = "অন্যান্য" + its name); for cash, only the receipt number. Amount
     and date always. Shared by the registration form and the "pay the rest after a scholarship" step.
     Needs $accounts, $firstAccount, $methods, $due and an Alpine scope with `account` and `method`. --}}
@php
    $appMethods = array_values(array_diff($methods, [\App\Models\CourseEnrollmentRequest::CASH]));
    $check = '<span class="pay-check" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" class="w-3 h-3"><path d="M4.5 10.5l3.5 3.5 7.5-8"/></svg></span>';
@endphp
<div class="space-y-4">
    {{-- Step 1 --}}
    <div>
        <p class="text-sm font-semibold text-ink mb-1">{{ __('registration.pay_step_1') }}</p>
        <p class="text-xs text-muted mb-2">{{ __('registration.pay_step_1_pick') }}</p>
        <div class="flex flex-wrap gap-2 mb-3" role="radiogroup" aria-label="{{ __('registration.pay_channel') }}">
            @foreach ($accounts as $a)
                @php $appOf = in_array($a->kind, $appMethods, true) ? "'".$a->kind."'" : "(method === 'cash' ? 'bkash' : method)"; @endphp
                <label class="pay-choice press" :class="{ 'is-on': method !== 'cash' && account == {{ $a->id }} }"
                       @click="account = {{ $a->id }}; method = {{ $appOf }}">
                    <input type="radio" name="payment_account_id" value="{{ $a->id }}" x-model="account" class="sr-only"
                           :disabled="method === 'cash'" @checked((int) old('payment_account_id', $firstAccount) === $a->id)>
                    <x-payment.badge :kind="$a->kind" :label="$a->label" bare />{!! $check !!}
                </label>
            @endforeach
            <button type="button" class="pay-choice press" :class="{ 'is-on': method === 'cash' }" @click="method = 'cash'"
                    :aria-pressed="method === 'cash' ? 'true' : 'false'">
                <x-payment.badge kind="cash" :label="__('registration.method_cash')" bare />{!! $check !!}
            </button>
        </div>
        @foreach ($accounts as $a)
            <div x-show="method !== 'cash' && account == {{ $a->id }}" @unless ((int) old('payment_account_id', $firstAccount) === $a->id && old('payment_method') !== 'cash') x-cloak @endunless>
                <x-payment.account-card :account="$a" />
            </div>
        @endforeach
        <p x-show="method === 'cash'" x-cloak class="rounded-xl border border-emerald-500/30 bg-emerald-50/70 dark:bg-emerald-500/10 px-3 py-2 text-sm text-ink">{{ __('registration.cash_note') }}</p>
        @error('payment_account_id')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
    </div>

    {{-- Step 2 --}}
    <div>
        <p class="text-sm font-semibold text-ink mb-2">{{ __('registration.pay_step_2') }}</p>
        <input type="hidden" name="payment_method" value="cash" :disabled="method !== 'cash'" @disabled(old('payment_method') !== 'cash')>
        <fieldset class="mb-3" x-show="method !== 'cash'" :disabled="method === 'cash'">
            <legend class="text-sm font-medium text-ink mb-2">{{ __('registration.method') }}</legend>
            <div class="flex flex-wrap gap-2">
                @foreach ($appMethods as $m)
                    <label class="pay-choice press" :class="{ 'is-on': method === '{{ $m }}' }">
                        <input type="radio" name="payment_method" value="{{ $m }}" x-model="method" class="sr-only">
                        <x-payment.badge :kind="$m" :label="__('registration.method_'.$m)" bare />{!! $check !!}
                    </label>
                @endforeach
            </div>
            @error('payment_method')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
            {{-- A bank app: which bank. "অন্যান্য": which channel. One field (payment_via), label by method. --}}
            <div x-show="method === 'bank' || method === 'other'" x-cloak class="mt-3 max-w-sm">
                <label for="payment_via" class="block text-sm font-medium text-ink mb-1.5">
                    <span x-show="method === 'bank'">{{ __('registration.bank_name') }}</span><span x-show="method !== 'bank'">{{ __('registration.via') }}</span>
                </label>
                {{-- A plain input: @js inside an <x-…> tag breaks the Alpine expression (see CLAUDE.md). Same look as x-ui.input. --}}
                @php $viaRing = $errors->has('payment_via') ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-500/15' : 'border-line focus:border-brand focus:ring-brand/15'; @endphp
                <input id="payment_via" name="payment_via" maxlength="60" value="{{ old('payment_via') }}"
                       x-bind:required="method === 'bank' || method === 'other'"
                       x-bind:placeholder="method === 'bank' ? @js(__('registration.bank_ph')) : @js(__('registration.via_ph'))"
                       class="w-full rounded-xl bg-surface-raised text-ink placeholder-muted/70 border {{ $viaRing }} focus:ring-4 px-4 py-2.5 text-base sm:text-sm outline-none transition-colors">
                <p class="mt-1 text-xs text-muted" x-text="method === 'bank' ? @js(__('registration.bank_hint')) : @js(__('registration.via_hint'))"></p>
                @error('payment_via')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
            </div>
        </fieldset>
        <div class="grid gap-3 sm:grid-cols-2">
            {{-- Paid through an app: sender number + transaction id. Cash: the receipt number only. Hidden fields are
                 disabled so they are not sent. --}}
            <fieldset x-show="method !== 'cash'" :disabled="method === 'cash'" class="contents">
                <x-ui.field :label="__('registration.payer_number')" name="payer_number" :hint="__('registration.payer_number_hint')">
                    <x-ui.input name="payer_number" type="tel" autocomplete="tel" inputmode="tel" dir="ltr" maxlength="30" :value="old('payer_number')" placeholder="01XXXXXXXXX" />
                </x-ui.field>
                <x-ui.field :label="__('registration.trx_id')" name="trx_id" :hint="__('registration.trx_hint')">
                    <x-ui.input name="trx_id" dir="ltr" maxlength="40" autocapitalize="characters" :value="old('trx_id')" class="uppercase tracking-wide font-mono" placeholder="AB12CD34EF" />
                </x-ui.field>
            </fieldset>
            <fieldset x-show="method === 'cash'" x-cloak :disabled="method !== 'cash'" class="contents">
                <x-ui.field :label="__('registration.receipt_no')" name="trx_id" for="receipt_no" :hint="__('registration.receipt_hint')" class="sm:col-span-2">
                    <x-ui.input name="trx_id" id="receipt_no" dir="ltr" maxlength="40" :value="old('trx_id')" class="tracking-wide font-mono max-w-xs" placeholder="১২৩৪" />
                </x-ui.field>
            </fieldset>
            <x-ui.field :label="__('registration.amount')" name="amount" :hint="__('registration.amount_hint')">
                <x-ui.input type="number" name="amount" min="1" inputmode="numeric" :value="old('amount')" :placeholder="$due" />
            </x-ui.field>
            <x-ui.field :label="__('registration.paid_on')" name="paid_on">
                <x-ui.input type="date" name="paid_on" :value="old('paid_on', now()->toDateString())" max="{{ now()->toDateString() }}" />
            </x-ui.field>
        </div>
    </div>
</div>
