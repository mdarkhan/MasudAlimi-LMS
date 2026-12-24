@props(['item'])

@php
    $label = $item['label'];
    $href = $item['href'] ?? '#';
    $icon = $item['icon'] ?? 'dot';
    $active = $item['active'] ?? false;
    $disabled = $item['disabled'] ?? false;
    $badge = $item['badge'] ?? null;

    // iOS Settings look: every row leads with a small coloured tile holding a white glyph. One colour per
    // kind of destination (static strings so Tailwind keeps them).
    $tiles = [
        'home' => 'from-emerald-500 to-emerald-700', 'dashboard' => 'from-emerald-500 to-emerald-700',
        'book' => 'from-orange-400 to-orange-600', 'courses' => 'from-orange-400 to-orange-600', 'class' => 'from-orange-400 to-orange-600',
        'lessons' => 'from-violet-400 to-violet-600', 'exam' => 'from-sky-400 to-blue-600',
        'results' => 'from-indigo-400 to-indigo-600', 'practice' => 'from-pink-400 to-rose-600',
        'certificate' => 'from-yellow-500 to-amber-600', 'review' => 'from-rose-400 to-red-600',
        'leaderboard' => 'from-amber-400 to-amber-600', 'points' => 'from-yellow-400 to-amber-500',
        'message' => 'from-green-400 to-green-600', 'inbox' => 'from-blue-400 to-blue-600',
        'checklist' => 'from-teal-400 to-teal-600', 'profile' => 'from-slate-400 to-slate-600',
        'students' => 'from-cyan-400 to-sky-600', 'user-plus' => 'from-cyan-400 to-sky-600', 'group' => 'from-cyan-400 to-sky-600',
        'settings' => 'from-zinc-400 to-zinc-600', 'audit' => 'from-stone-400 to-stone-600',
        'mail' => 'from-blue-400 to-blue-600', 'palette' => 'from-pink-400 to-fuchsia-600', 'key' => 'from-amber-500 to-orange-600', 'code' => 'from-slate-500 to-slate-700',
        'megaphone' => 'from-red-400 to-red-600', 'calendar' => 'from-red-400 to-rose-600',
        'document' => 'from-sky-400 to-sky-600', 'pen' => 'from-orange-400 to-red-500', 'edit' => 'from-orange-400 to-red-500',
        'import' => 'from-teal-400 to-cyan-600', 'share' => 'from-blue-400 to-blue-600', 'shield' => 'from-emerald-500 to-teal-700',
        'volume' => 'from-orange-400 to-amber-600', 'video' => 'from-rose-400 to-red-600',
        'quran' => 'from-emerald-400 to-teal-600', 'sparkles' => 'from-amber-400 to-orange-500', 'game' => 'from-fuchsia-400 to-purple-600',
        'send' => 'from-violet-400 to-indigo-600', 'gauge' => 'from-indigo-400 to-blue-600',
    ];
    $tile = $tiles[$icon] ?? 'from-slate-400 to-slate-600';

    // Current page = a brand-tinted row (the tile keeps its colour, as on iPadOS); hover = a light wash.
    $cls = $active
        ? 'bg-brand-tint text-brand-strong font-semibold ring-1 ring-inset ring-brand/15 icon-fill'
        : 'text-ink/80 hover:text-ink hover:bg-ink/[0.05]';
@endphp

{{-- nav-label / nav-badge / nav-dot are hidden or swapped by the collapsed-sidebar rail (app.css). The title
     attribute is the rail's tooltip, since the label is hidden there. --}}
@if ($disabled)
    <span class="nav-link flex items-center gap-3 px-2 py-1.5 rounded-xl text-sm text-muted/60 cursor-not-allowed select-none" title="{{ $label }}">
        <span class="grid place-items-center size-7 shrink-0 rounded-[0.55rem] bg-ink/10 text-muted"><x-ui.icon :name="$icon" class="w-4 h-4" /></span>
        <span class="nav-label truncate">{{ $label }}</span>
        <span class="nav-label ml-auto text-xs font-medium px-1.5 py-0.5 rounded-full bg-ink/5 text-muted">{{ __('nav.later_phase') }}</span>
    </span>
@else
    <a href="{{ $href }}" @if ($active) aria-current="page" @endif title="{{ $label }}"
       class="nav-link group/nav relative flex items-center gap-3 px-2 py-1.5 rounded-xl text-sm transition-colors {{ $cls }}">
        <span class="grid place-items-center size-7 shrink-0 rounded-[0.55rem] bg-linear-to-b {{ $tile }} text-white shadow-[inset_0_1px_0_rgb(255_255_255/0.25),0_1px_2px_rgb(0_0_0/0.15)] transition-transform group-active/nav:scale-95">
            <x-ui.icon :name="$icon" class="w-[1.05rem] h-[1.05rem]" stroke-width="2" />
        </span>
        <span class="nav-label truncate">{{ $label }}</span>
        @if ($badge)
            {{-- Unread count, iOS red badge. Numeric badges render in the UI locale's digits. --}}
            <span class="nav-badge ml-auto shrink-0 min-w-5 h-5 px-1.5 rounded-full bg-rose-600 text-white text-xs font-bold grid place-items-center tabular-nums">{{ is_numeric($badge) ? bn($badge) : $badge }}</span>
            {{-- In the rail the count becomes a dot on the tile. --}}
            <span class="nav-dot absolute top-0.5 start-7 w-2.5 h-2.5 rounded-full bg-rose-500 ring-2 ring-surface-raised" aria-hidden="true"></span>
        @endif
    </a>
@endif
