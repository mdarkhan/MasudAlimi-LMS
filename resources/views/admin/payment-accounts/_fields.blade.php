{{-- Payment account fields (owner 2026-12-21), shared by "add" and each account's edit form. $a = account or null. --}}
@php $fid = 'account-'.($a?->id ?? 'new').'-'; $v = fn ($f, $d = null) => old($f, $a?->{$f} ?? $d); $kindNow = $v('kind', 'bangla_qr'); $cols = ($wide ?? false) ? 'sm:grid-cols-2' : ''; @endphp
<div class="space-y-3" x-data="{ kind: @js($kindNow) }">
    <fieldset>
        <legend class="text-sm font-medium text-ink mb-2">{{ __('payments.kind') }}</legend>
        <div class="flex flex-wrap gap-2">
            @foreach (\App\Models\PaymentAccount::KINDS as $k)
                <label class="pay-choice press" :class="{ 'is-on': kind === '{{ $k }}' }">
                    <input type="radio" name="kind" value="{{ $k }}" x-model="kind" class="sr-only">
                    <x-payment.badge :kind="$k" :label="__('payments.kind_'.$k)" bare />
                </label>
            @endforeach
        </div>
    </fieldset>
    <div class="grid gap-3 {{ $cols }}">
        <x-ui.field :label="__('payments.label')" name="label" :for="$fid.'label'" :required="true" :hint="__('payments.label_hint')">
            <x-ui.input name="label" :id="$fid.'label'" maxlength="100" required :value="$v('label')" />
        </x-ui.field>
        <x-ui.field :label="__('payments.account_name')" name="account_name" :for="$fid.'account_name'">
            <x-ui.input name="account_name" :id="$fid.'account_name'" maxlength="120" :value="$v('account_name')" placeholder="AJKA SHOP" />
        </x-ui.field>
        <x-ui.field :label="__('payments.number')" name="number" :for="$fid.'number'" :hint="__('payments.number_hint')">
            <x-ui.input name="number" :id="$fid.'number'" maxlength="40" dir="ltr" inputmode="tel" :value="$v('number')" />
        </x-ui.field>
        <div class="grid grid-cols-2 gap-3" x-show="kind === 'bangla_qr'" x-cloak>
            <x-ui.field :label="__('payments.merchant_id')" name="merchant_id" :for="$fid.'merchant_id'">
                <x-ui.input name="merchant_id" :id="$fid.'merchant_id'" maxlength="40" dir="ltr" :value="$v('merchant_id')" />
            </x-ui.field>
            <x-ui.field :label="__('payments.terminal_id')" name="terminal_id" :for="$fid.'terminal_id'">
                <x-ui.input name="terminal_id" :id="$fid.'terminal_id'" maxlength="40" dir="ltr" :value="$v('terminal_id')" />
            </x-ui.field>
        </div>
    </div>
    <x-ui.field :label="__('payments.qr')" name="qr" :for="$fid.'qr'" :hint="__('payments.qr_hint')">
        <input type="file" name="qr" id="{{ $fid }}qr" accept="image/png,image/jpeg,image/webp"
               class="block w-full text-sm text-muted file:mr-3 file:rounded-lg file:border-0 file:bg-brand-tint file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-brand-strong">
    </x-ui.field>
    @if ($a?->qr_path)
        <label class="flex items-center gap-2 text-sm text-muted"><input type="checkbox" name="remove_qr" value="1" class="rounded border-line"> {{ __('payments.remove_qr') }}</label>
    @endif
    <x-ui.field :label="__('payments.instructions')" name="instructions" :for="$fid.'instructions'" :hint="__('payments.instructions_hint')">
        <x-ui.textarea name="instructions" :id="$fid.'instructions'" rows="2" maxlength="1000">{{ $v('instructions') }}</x-ui.textarea>
    </x-ui.field>
    <div class="flex flex-wrap items-center gap-4">
        <label class="flex items-center gap-2 text-sm text-ink"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($v('is_active', true)) class="rounded border-line text-brand"> {{ __('payments.active') }}</label>
        <label class="flex items-center gap-2 text-sm text-muted">{{ __('payments.order') }}
            <input type="number" name="sort_order" min="0" max="999" value="{{ $v('sort_order', 0) }}" class="w-20 rounded-lg border border-line bg-surface-raised px-2 py-1 text-sm text-ink"></label>
    </div>
</div>
