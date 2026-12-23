{{--
    The sidebar menu, shared by the desktop sidebar and the phone drawer. Items are grouped into
    sections (nav item 'group'); each section gets a small coloured caption, iOS grouped-list style, and
    every row leads with a coloured icon tile (nav-item), like the iOS Settings app.
    "main" items (the dashboard) sit on top with no header.

    In the desktop sidebar's collapsed "rail" mode (html.sidebar-collapsed, see app.css) the labels hide,
    section headers shrink to a short coloured bar, and only the icons remain (with tooltips).
--}}
{{-- $prefix keeps the caption ids apart: the menu is on the page twice (desktop sidebar + phone drawer). --}}
@props(['nav' => [], 'context' => null, 'prefix' => 'side'])

@php
    // Section look: a header icon and a colour. Static class strings so Tailwind keeps them.
    $sections = [
        'academic' => ['icon' => 'class', 'tone' => 'emerald'],
        'learning' => ['icon' => 'book', 'tone' => 'emerald'],
        'progress' => ['icon' => 'trend-up', 'tone' => 'amber'],
        'content' => ['icon' => 'message', 'tone' => 'sky'],
        'connect' => ['icon' => 'message', 'tone' => 'sky'],
        'system' => ['icon' => 'settings', 'tone' => 'violet'],
        'account' => ['icon' => 'profile', 'tone' => 'violet'],
    ];
    $tones = [
        'emerald' => ['tile' => 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400', 'label' => 'text-emerald-700 dark:text-emerald-400', 'rail' => 'border-emerald-500/35', 'bar' => 'bg-emerald-500/60', 'rule' => 'from-emerald-500/40'],
        'amber' => ['tile' => 'bg-amber-500/15 text-amber-700 dark:text-amber-400', 'label' => 'text-amber-700 dark:text-amber-400', 'rail' => 'border-amber-500/35', 'bar' => 'bg-amber-500/60', 'rule' => 'from-amber-500/40'],
        'sky' => ['tile' => 'bg-sky-500/15 text-sky-600 dark:text-sky-400', 'label' => 'text-sky-700 dark:text-sky-400', 'rail' => 'border-sky-500/35', 'bar' => 'bg-sky-500/60', 'rule' => 'from-sky-500/40'],
        'violet' => ['tile' => 'bg-violet-500/15 text-violet-600 dark:text-violet-400', 'label' => 'text-violet-700 dark:text-violet-400', 'rail' => 'border-violet-500/35', 'bar' => 'bg-violet-500/60', 'rule' => 'from-violet-500/40'],
    ];

    // Keep the given order; consecutive items of one group form one section.
    $blocks = [];
    foreach ($nav as $item) {
        $g = $item['group'] ?? 'main';
        $last = array_key_last($blocks);
        if ($last !== null && $blocks[$last]['group'] === $g) {
            $blocks[$last]['items'][] = $item;
        } else {
            $blocks[] = ['group' => $g, 'items' => [$item]];
        }
    }
@endphp

<div {{ $attributes->merge(['class' => 'space-y-1']) }}>
    @if ($context)
        <p class="nav-label px-3 pt-1 pb-2 text-xs font-semibold text-muted">{{ $context }}</p>
    @endif

    @foreach ($blocks as $block)
        @if ($block['group'] === 'main')
            <div class="space-y-0.5">
                @foreach ($block['items'] as $item)<x-layout.nav-item :item="$item" />@endforeach
            </div>
        @else
            @php
                $meta = $sections[$block['group']] ?? ['icon' => 'dot', 'tone' => 'violet'];
                $t = $tones[$meta['tone']];
            @endphp
            <section class="nav-section pt-4" aria-labelledby="nav-{{ $prefix }}-{{ $block['group'] }}-{{ $loop->index }}">
                {{-- iOS grouped-list header: a small caption above the rows. In the rail it becomes a short coloured bar. --}}
                <div class="nav-section-head flex items-center px-3 pb-1">
                    <span id="nav-{{ $prefix }}-{{ $block['group'] }}-{{ $loop->index }}" class="nav-label text-xs font-semibold whitespace-nowrap {{ $t['label'] }}">{{ __('nav.group_'.$block['group']) }}</span>
                    <span class="nav-rail-only mx-auto h-1 w-7 rounded-full {{ $t['bar'] }}" aria-hidden="true"></span>
                </div>
                <div class="nav-section-items space-y-0.5">
                    @foreach ($block['items'] as $item)<x-layout.nav-item :item="$item" />@endforeach
                </div>
            </section>
        @endif
    @endforeach
</div>
