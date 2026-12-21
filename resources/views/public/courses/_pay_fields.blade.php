{{-- The fee payment fields (owner 2026-12-21): where to pay (the course's accounts, QR on top) and what was sent.
     Shared by the registration form and the "pay the rest after a scholarship" step. Needs $accounts, $firstAccount,
     $methods, $due and an Alpine scope with `account` and `method`. --}}
<div class="space-y-5">
    @if ($accounts->isNotEmpty())
        {{-- Cash handed to the ustaz needs no account / QR. --}}
        <div x-show="method !== 'cash'">
            <p class="text-sm font-semibold text-ink mb-1">{{ __('registration.pay_step_1') }}</p>
            <p class="text-xs text-muted mb-3">{{ $accounts->count() > 1 ? __('registration.pay_step_1_pick') : __('registration.pay_step_1_one') }}</p>
            @if ($accounts->count() > 1)
                {{-- Several ways to pay (owner 2026-12-21): one button each; only the chosen one's details and QR show. --}}
                <div class="flex flex-wrap gap-2 mb-3" role="radiogroup" aria-label="{{ __('registration.pay_channel') }}">
                    @foreach ($accounts as $a)
                        <label class="press cursor-pointer rounded-xl border p-1 transition-colors"
                               :class="account == {{ $a->id }} ? 'border-brand ring-2 ring-brand/30 bg-brand-tint/50' : 'border-line bg-card hover:border-brand/40'">
                            <input type="radio" name="payment_account_id" value="{{ $a->id }}" x-model="account" class="sr-only"
                                   @checked((int) old('payment_account_id', $firstAccount) === $a->id)>
                            <x-payment.badge :kind="$a->kind" :label="$a->label" />
                        </label>
                    @endforeach
                </div>
            @endif
            @foreach ($accounts as $a)
                <div @if ($accounts->count() > 1) x-show="account == {{ $a->id }}" @unless ((int) old('payment_account_id', $firstAccount) === $a->id) x-cloak @endunless @endif>
                    <x-payment.account-card :account="$a" />
                </div>
            @endforeach
            @if ($accounts->count() === 1)<input type="hidden" name="payment_account_id" value="{{ $firstAccount }}">@endif
            @error('payment_account_id')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
        </div>
    @endif

    <div>
        <p class="text-sm font-semibold text-ink mb-3">{{ __('registration.pay_step_2') }}</p>
        <fieldset class="mb-4">
            <legend class="text-sm font-medium text-ink mb-2">{{ __('registration.method') }}</legend>
            <div class="flex flex-wrap gap-2">
                @foreach ($methods as $m)
                    <label class="press cursor-pointer rounded-xl border p-1 transition-colors"
                           :class="method === '{{ $m }}' ? 'border-brand ring-2 ring-brand/30 bg-brand-tint/50' : 'border-line bg-card hover:border-brand/40'">
                        <input type="radio" name="payment_method" value="{{ $m }}" x-model="method" class="sr-only">
                        <x-payment.badge :kind="$m" :label="__('registration.method_'.$m)" />
                    </label>
                @endforeach
            </div>
            @error('payment_method')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
        </fieldset>
        <p x-show="method === 'cash'" x-cloak class="mb-3 rounded-xl border border-emerald-500/30 bg-emerald-50/70 dark:bg-emerald-500/10 px-3 py-2 text-sm text-ink">{{ __('registration.cash_note') }}</p>
        <div class="grid gap-3 sm:grid-cols-2">
            {{-- Paid through an app: sender number + transaction id. Cash: the receipt number only. Hidden fields are
                 disabled so they are not sent. --}}
            <fieldset x-show="method !== 'cash'" :disabled="method === 'cash'" class="contents">
                <x-ui.field :label="__('registration.payer_number')" name="payer_number" :hint="__('registration.payer_number_hint')">
                    <x-ui.input name="payer_number" type="tel" inputmode="tel" dir="ltr" maxlength="30" :value="old('payer_number')" placeholder="01XXXXXXXXX" />
                </x-ui.field>
                <x-ui.field :label="__('registration.trx_id')" name="trx_id" :hint="__('registration.trx_hint')">
                    <x-ui.input name="trx_id" dir="ltr" maxlength="40" autocapitalize="characters" :value="old('trx_id')" class="uppercase tracking-wide font-mono" placeholder="AB12CD34EF" />
                </x-ui.field>
            </fieldset>
            <fieldset x-show="method === 'cash'" x-cloak :disabled="method !== 'cash'" class="contents">
                <x-ui.field :label="__('registration.receipt_no')" name="trx_id" :hint="__('registration.receipt_hint')" class="sm:col-span-2">
                    <x-ui.input name="trx_id" dir="ltr" maxlength="40" :value="old('trx_id')" class="tracking-wide font-mono max-w-xs" placeholder="১২৩৪" />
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
