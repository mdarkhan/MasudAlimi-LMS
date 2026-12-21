@props(['account', 'selectable' => false, 'name' => 'payment_account_id', 'checked' => false, 'stacked' => false])
{{-- One place a fee can be paid (owner 2026-12-21): a Bangla QR card (wordmark, QR, merchant name / ID / terminal ID)
     or a wallet / bank number with a copy button. $selectable puts a radio on it (the registration form). --}}
@php
    $qr = $account->kind === 'bangla_qr';
    $rows = array_filter([
        [__('payments.account_name'), $account->account_name, false],
        [__('payments.number_'.($account->kind === 'bank' ? 'bank' : 'wallet')), $account->number, true],
        [__('payments.merchant_id'), $account->merchant_id, true],
        [__('payments.terminal_id'), $account->terminal_id, true],
    ], fn ($r) => filled($r[1]));
@endphp
<div {{ $attributes->merge(['class' => 'pay-card relative flex flex-col rounded-2xl border bg-card overflow-hidden transition-colors'.($selectable ? '' : ' border-line')]) }}
     @if ($selectable) :class="account == {{ $account->id }} ? 'border-brand ring-2 ring-brand/30' : 'border-line hover:border-brand/40'" @endif>
    <div @class(['flex items-center justify-between gap-3 px-4 py-3 border-b',
        'bg-gradient-to-r from-[#fff5f8] to-[#f3fbf6] border-[#E2136E]/15' => $qr || $account->kind === 'bkash',
        'bg-surface-raised border-line' => ! ($qr || $account->kind === 'bkash')])>
        <label class="min-w-0 flex items-center gap-2.5 {{ $selectable ? 'cursor-pointer' : '' }}">
            @if ($selectable)
                <input type="radio" name="{{ $name }}" value="{{ $account->id }}" x-model="account" @checked($checked) class="shrink-0 text-brand border-line" aria-label="{{ $account->label }}">
            @endif
            @if ($qr)
                <img src="{{ asset('images/payments/bangla-qr-wordmark.webp') }}" alt="Bangla QR" class="h-4 w-auto">
            @else
                <x-payment.badge :kind="$account->kind" size="sm" />
            @endif
        </label>
        <span class="text-xs font-bold text-[#1F2A26]/80 truncate">{{ $account->label }}</span>
    </div>

    <div class="p-4 flex-1 flex flex-col gap-4 {{ $account->qrUrl() && ! $stacked ? 'sm:flex-row sm:items-center' : '' }}">
        @if ($account->qrUrl())
            {{-- Tap the QR: it opens large over a frosted-glass backdrop (same tab), easy to scan from another phone. --}}
            <div x-data="{ zoom: false }" class="shrink-0 self-center">
                <button type="button" @click="zoom = true" class="group block rounded-2xl bg-white p-2.5 ring-1 ring-black/10 shadow-sm transition-transform hover:scale-[1.02] focus-visible:outline-2 focus-visible:outline-brand"
                        aria-label="{{ __('payments.qr_zoom', ['name' => $account->label]) }}">
                    <img src="{{ $account->qrUrl() }}" alt="{{ __('payments.qr_alt', ['name' => $account->label]) }}" class="{{ $stacked ? 'w-52 h-52' : 'w-56 h-56' }} object-contain" loading="lazy">
                    <span class="sr-only">{{ __('payments.qr_zoom', ['name' => $account->label]) }}</span>
                </button>
                <template x-teleport="body">
                    <div x-show="zoom" x-cloak @keydown.escape.window="zoom = false" @click.self="zoom = false"
                         x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                         x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                         class="fixed inset-0 z-[90] grid place-items-center p-4 bg-black/35 backdrop-blur-xl backdrop-saturate-150"
                         role="dialog" aria-modal="true" aria-label="{{ $account->label }}">
                        <div x-show="zoom" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                             class="relative w-full max-w-md rounded-[2rem] bg-white/80 backdrop-blur-2xl ring-1 ring-white/70 shadow-2xl p-5 sm:p-6 text-center text-[#1F2A26]">
                            <button type="button" @click="zoom = false" class="absolute right-3 top-3 grid place-items-center w-9 h-9 rounded-full bg-black/5 hover:bg-black/10 text-xl leading-none" aria-label="{{ __('ui.close') }}">&times;</button>
                            <div class="flex items-center justify-center gap-2 mb-4">
                                @if ($qr)<img src="{{ asset('images/payments/bangla-qr-wordmark.webp') }}" alt="Bangla QR" class="h-5 w-auto">@else<x-payment.badge :kind="$account->kind" size="sm" />@endif
                                <span class="text-sm font-bold">{{ $account->label }}</span>
                            </div>
                            <img src="{{ $account->qrUrl() }}" alt="{{ __('payments.qr_alt', ['name' => $account->label]) }}" class="mx-auto w-full max-w-[22rem] aspect-square object-contain rounded-2xl bg-white p-3 ring-1 ring-black/5">
                            @if ($account->account_name || $account->number)
                                <p class="mt-4 font-bold tabular-nums tracking-wide" dir="ltr">{{ $account->account_name ?: $account->number }}</p>
                            @endif
                            <p class="mt-1 text-xs text-[#1F2A26]/70">{{ __('payments.qr_scan_hint') }}</p>
                        </div>
                    </div>
                </template>
            </div>
        @endif
        <div class="min-w-0 flex-1 space-y-1.5 {{ $account->qrUrl() && ! $stacked ? 'sm:max-w-[15rem]' : '' }}">
            @foreach ($rows as [$label, $value, $copy])
                <div class="flex items-center justify-between gap-2 rounded-lg bg-surface-raised border border-line px-2.5 py-1.5">
                    <div class="min-w-0">
                        <p class="text-[10px] leading-tight text-muted">{{ $label }}</p>
                        <p class="text-sm font-bold text-ink tabular-nums [overflow-wrap:anywhere]" dir="ltr">{{ $value }}</p>
                    </div>
                    @if ($copy)
                        <button type="button" x-data="{ done: false }" @click="navigator.clipboard?.writeText(@js($value)); done = true; setTimeout(() => done = false, 1500)"
                                class="press shrink-0 inline-flex items-center gap-1 rounded-md border border-line bg-card px-1.5 py-0.5 text-[10px] font-semibold text-muted hover:text-brand"
                                :aria-label="done ? @js(__('payments.copied')) : @js(__('payments.copy'))">
                            <x-ui.icon name="copy" class="w-3 h-3" /><span x-text="done ? @js(__('payments.copied')) : @js(__('payments.copy'))">{{ __('payments.copy') }}</span>
                        </button>
                    @endif
                </div>
            @endforeach
            @if ($account->instructions)
                <p class="pt-1 text-xs text-muted leading-relaxed whitespace-pre-line">{{ $account->instructions }}</p>
            @elseif ($qr)
                <p class="pt-1 text-xs text-muted leading-relaxed">{{ __('payments.qr_default_hint') }}</p>
            @endif
        </div>
    </div>
</div>
