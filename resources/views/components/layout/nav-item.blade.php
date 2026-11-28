@props(['item'])

@php
    $label = $item['label'];
    $href = $item['href'] ?? '#';
    $icon = $item['icon'] ?? 'dot';
    $active = $item['active'] ?? false;
    $disabled = $item['disabled'] ?? false;
    $badge = $item['badge'] ?? null;

    // Current page = solid brand (the strongest mark on the menu); hover = a light brand wash.
    $cls = $active
        ? 'bg-brand text-brand-ink font-semibold shadow-sm'
        : 'text-muted hover:text-brand-strong hover:bg-brand-tint';
@endphp

{{-- nav-label / nav-badge / nav-dot are hidden or swapped by the collapsed-sidebar rail (app.css). The title
     attribute is the rail's tooltip, since the label is hidden there. --}}
@if ($disabled)
    <span class="nav-link flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm text-muted/50 cursor-not-allowed select-none" title="{{ $label }}">
        <x-ui.icon :name="$icon" class="w-5 h-5 shrink-0" />
        <span class="nav-label truncate">{{ $label }}</span>
        <span class="nav-label ml-auto text-xs font-medium px-1.5 py-0.5 rounded bg-ink/5 text-muted">{{ __('nav.later_phase') }}</span>
    </span>
@else
    <a href="{{ $href }}" @if ($active) aria-current="page" @endif title="{{ $label }}"
       class="nav-link relative flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition-colors {{ $cls }}">
        <x-ui.icon :name="$icon" class="w-5 h-5 shrink-0" />
        <span class="nav-label truncate">{{ $label }}</span>
        @if ($badge)
            {{-- Unread count. Numeric badges render in the UI locale's digits. --}}
            <span class="nav-badge ml-auto shrink-0 min-w-5 px-1.5 py-0.5 rounded-full {{ $active ? 'bg-brand-ink text-brand' : 'bg-brand text-brand-ink' }} text-xs font-bold text-center tabular-nums">{{ is_numeric($badge) ? bn($badge) : $badge }}</span>
            {{-- In the rail the count becomes a dot on the icon. --}}
            <span class="nav-dot absolute top-1.5 start-7 w-2.5 h-2.5 rounded-full bg-rose-500 ring-2 ring-surface-raised" aria-hidden="true"></span>
        @endif
    </a>
@endif
