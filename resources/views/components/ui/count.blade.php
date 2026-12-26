{{-- A count beside a tab or filter label (owner 2026-12-26): its own small pill (on a brand chip it is inverted: brand-ink pill, brand number), so "অনুমোদিত ৩" never reads as one run of text.
     Zero is quieter than a real count; `on-brand` for a chip whose background is the brand colour. --}}
@props(['n' => 0, 'onBrand' => false])
@php
    $n = (int) $n;
    $tone = match (true) {
        $onBrand => 'bg-brand-ink text-brand',
        $n === 0 => 'bg-ink/[0.06] text-muted',
        default => 'bg-brand/15 text-brand-strong dark:text-brand',
    };
@endphp
<span {{ $attributes->merge(['class' => "inline-flex h-5 min-w-5 items-center justify-center rounded-full px-1.5 text-xs font-bold leading-none tabular-nums $tone"]) }}>{{ bn($n) }}</span>
