@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'type' => 'button',
])

@php
    // iOS-style capsule with a slight dip while pressed (.press in app.css).
    $base = 'press inline-flex items-center justify-center gap-2 font-semibold rounded-full transition-[background-color,border-color,color,transform] '
        . 'disabled:opacity-50 disabled:pointer-events-none whitespace-nowrap select-none';

    $variants = [
        'primary'   => 'bg-brand text-brand-ink hover:bg-brand-strong shadow-sm',
        'secondary' => 'bg-card text-ink border border-line shadow-[0_1px_2px_rgb(0_0_0/0.04)] hover:bg-brand-tint hover:border-brand/30 hover:text-brand-strong',
        'ghost'     => 'text-muted hover:text-ink hover:bg-ink/5',
        'danger'    => 'bg-rose-600 text-white hover:bg-rose-700 shadow-sm',
        // A negative action that is not the final confirm (delete, remove, reject, suspend…), owner 2026-12-27: red outline, solid red on hover.
        'danger-outline' => 'bg-card text-danger border border-rose-500/50 hover:bg-rose-600 hover:border-rose-600 hover:text-white',
        'subtle'    => 'bg-brand-tint text-brand-strong hover:bg-brand/15',
    ];

    $sizes = [
        'sm' => 'text-sm px-3.5 py-1.5',
        'md' => 'text-sm px-5 py-2.5',
        'lg' => 'text-base px-6 py-3',
    ];

    $classes = trim($base . ' ' . ($variants[$variant] ?? $variants['primary']) . ' ' . ($sizes[$size] ?? $sizes['md']));
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</button>
@endif
