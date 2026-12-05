@props(['name', 'title' => null])
<div x-data="{ open: false }"
     x-on:open-modal.window="if ($event.detail === '{{ $name }}') open = true"
     x-on:close-modal.window="open = false"
     x-on:keydown.escape.window="open = false"
     style="display:none" x-show="open" x-cloak
     class="fixed inset-0 z-50 grid place-items-center p-4">
    <div x-show="open" x-transition.opacity class="absolute inset-0 bg-black/35 backdrop-blur-[2px]" @click="open = false"></div>
    <div x-show="open"
         x-transition:enter="menu-enter" x-transition:enter-start="menu-from" x-transition:enter-end="menu-to"
         x-transition:leave="menu-leave" x-transition:leave-start="menu-to" x-transition:leave-end="menu-from"
         role="dialog" aria-modal="true" @if ($title) aria-label="{{ $title }}" @endif
         class="glass-panel relative w-full max-w-lg rounded-[1.75rem] p-6 [--menu-origin:center]">
        @if ($title)
            <h2 class="text-lg font-bold text-ink mb-4">{{ $title }}</h2>
        @endif
        {{ $slot }}
    </div>
</div>
