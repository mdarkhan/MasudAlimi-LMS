@props(['kind', 'label' => null, 'size' => 'md'])
{{-- A payment brand chip (owner 2026-12-21): the brand's logo — bKash / Bangla QR cropped from the owner's QR card,
     Nagad (emblem) and Upay from their official websites, Rocket from the owner's file (tagline removed) — or, for bank
     and other, a coloured label. $kind = an account kind or an app. --}}
@php
    $h = $size === 'sm' ? 'h-6' : 'h-8';
    $text = $label ?? __('payments.kind_'.$kind);
    $logo = [
        'bkash' => 'images/payments/bkash.webp',
        'bangla_qr' => 'images/payments/bangla-qr.webp',
        'nagad' => 'images/payments/nagad.webp',
        'upay' => 'images/payments/upay.webp',
        'rocket' => 'images/payments/rocket.webp',
    ][$kind] ?? null;
    $tone = [
        'nagad' => 'bg-[#F6921E] text-white',
        'rocket' => 'bg-[#8C3494] text-white',
        'upay' => 'bg-[#FFC20E] text-[#003E7E]',
        'bank' => 'bg-lapis text-white',
        'cash' => 'bg-emerald-700 text-white',
    ][$kind] ?? 'bg-surface-raised text-ink border border-line';
@endphp
@if ($logo)
    <span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 rounded-lg bg-white ring-1 ring-black/10 pl-1 pr-2 $h"]) }} title="{{ $text }}">
        <img src="{{ asset($logo) }}" alt="" class="h-[78%] w-auto" loading="lazy">
        @if (! in_array($kind, ['bkash', 'rocket'], true) || $label)<span class="text-xs font-bold text-[#1F2A26] whitespace-nowrap">{{ $text }}</span>@endif
        <span class="sr-only">{{ $text }}</span>
    </span>
@else
    <span {{ $attributes->merge(['class' => "inline-flex items-center rounded-lg px-2.5 text-xs font-bold whitespace-nowrap $h $tone"]) }}>{{ $text }}</span>
@endif
