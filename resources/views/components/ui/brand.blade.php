@props(['sub' => true, 'compact' => false])
{{-- compact: the mark only (the phone app header) --}}
{{-- The mark itself is x-ui.logo-mark (also the favicon's drawing). --}}
<a href="{{ url('/') }}" {{ $attributes->merge(['class' => 'flex items-center gap-2.5']) }} aria-label="মাসউদ আলিমী">
    <span class="grid place-items-center w-10 h-10 rounded-xl bg-gradient-to-br from-panel-2 to-panel text-white shadow-sm shrink-0" aria-hidden="true">
        <x-ui.logo-mark class="w-7 h-7" />
    </span>
    @unless ($compact)<span class="font-black text-ink text-lg leading-none whitespace-nowrap">মাসউদ আলিমী</span>@endunless
</a>
