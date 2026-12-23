@props(['items', 'shape' => 'rounded-full'])
{{-- Public header menu on a laptop / PC (lg and up). Items marked `main` are always in the bar; the others sit
     under "More", and join the bar on a very wide screen (2xl) where everything fits. Below lg the ☰ menu lists
     them all. Both designs use this file; only the corner shape differs. --}}
@php
    [$main, $rest] = collect($items)->partition(fn ($item) => $item['main'] ?? false);
    $restActive = $rest->contains(fn ($item) => $item['active'] ?? false);
    $link = 'px-2.5 xl:px-3 py-2 text-sm font-medium whitespace-nowrap transition-colors '.$shape;
    $on = 'text-brand-strong bg-brand-tint';
    $off = 'text-muted hover:text-brand-ink hover:bg-brand';
@endphp
<nav class="hidden lg:flex items-center gap-0.5 xl:gap-1" aria-label="{{ __('nav.bottom_nav') }}">
    @foreach ($main as $item)
        <a href="{{ $item['href'] }}" @if ($item['active'] ?? false) aria-current="page" @endif
           class="{{ $link }} {{ ($item['active'] ?? false) ? $on : $off }}">{{ $item['label'] }}</a>
    @endforeach
    @foreach ($rest as $item)
        <a href="{{ $item['href'] }}" @if ($item['active'] ?? false) aria-current="page" @endif
           class="hidden 2xl:block {{ $link }} {{ ($item['active'] ?? false) ? $on : $off }}">{{ $item['label'] }}</a>
    @endforeach

    <div class="relative 2xl:hidden" x-data="{ more: false }" @keydown.escape="if (more) { more = false; $refs.moreButton.focus() }"
         @focusout="if ($event.relatedTarget && ! $el.contains($event.relatedTarget)) more = false">
        <button type="button" x-ref="moreButton" @click="more = ! more" :aria-expanded="more.toString()" aria-expanded="false" aria-controls="more-menu"
                class="inline-flex items-center gap-1 {{ $link }} {{ $restActive ? $on : $off }}">
            {{ __('nav.more') }}
            <span class="inline-flex transition-transform" :class="more && 'rotate-180'"><x-ui.icon name="chevron" class="w-3.5 h-3.5 rotate-90" /></span>
        </button>
        <div id="more-menu" x-show="more" x-cloak @click.outside="more = false"
             x-transition:enter="menu-enter" x-transition:enter-start="menu-from" x-transition:enter-end="menu-to"
             x-transition:leave="menu-leave" x-transition:leave-start="menu-to" x-transition:leave-end="menu-from"
             class="glass-panel menu-panel absolute right-0 top-full mt-2 w-60 z-30" style="display:none">
            @foreach ($rest as $item)
                <a href="{{ $item['href'] }}" @click="more = false" @if ($item['active'] ?? false) aria-current="page" @endif
                   class="menu-item {{ ($item['active'] ?? false) ? '!text-brand-strong font-semibold' : '' }}">{{ $item['label'] }}</a>
            @endforeach
        </div>
    </div>
</nav>
