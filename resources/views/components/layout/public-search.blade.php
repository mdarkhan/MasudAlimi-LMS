@props(['shape' => 'rounded-full'])
{{-- The header's search (owner 2026-12-29): the button opens the field right under the header, over the page; tapping
     outside or Escape closes it and the page never moves. Without JavaScript it is a plain link to the search page.
     Both designs use this file; only the corner shape differs. The panel is placed by the sticky header, so nothing
     between the two may be `relative`. --}}
<div x-data="{ find: false }" @keydown.escape.window="if (find) { find = false; $refs.findButton.focus() }">
    {{-- The field is shown and focused inside the tap itself: an iPhone opens its keyboard only then. --}}
    <a href="{{ route('search.index') }}" x-ref="findButton" role="button" aria-haspopup="dialog" aria-expanded="false" :aria-expanded="find.toString()"
       @click.prevent="find = ! find; if (find) { $refs.findPanel.style.display = ''; $refs.findPanel.querySelector('input').focus({ preventScroll: true }) }"
       class="press block p-1.5 sm:p-2 {{ $shape }} text-muted hover:text-brand-strong hover:bg-brand-tint" :class="find && 'text-brand-strong bg-brand-tint'"
       aria-label="{{ __('public.search_heading') }}">
        <x-ui.icon name="search" class="w-5 h-5" />
    </a>

    <div x-show="find" x-transition.opacity.duration.150ms class="absolute inset-x-0 top-full h-dvh bg-black/30 backdrop-blur-[2px]" style="display:none" aria-hidden="true"></div>
    <div x-ref="findPanel" x-show="find" x-transition:enter="menu-enter" x-transition:enter-start="menu-from" x-transition:enter-end="menu-to"
         x-transition:leave="menu-leave" x-transition:leave-start="menu-to" x-transition:leave-end="menu-from"
         class="absolute inset-x-0 top-full pt-3 pointer-events-none" style="display:none">
        <div class="max-w-6xl 2xl:max-w-[88rem] mx-auto px-3 sm:px-6">
            <div @click.outside="if (! $refs.findButton.contains($event.target)) find = false" role="dialog" aria-label="{{ __('public.search_heading') }}"
                 class="pointer-events-auto ms-auto w-full sm:w-[28rem]">
                <x-ui.search-box />
            </div>
        </div>
    </div>
</div>
