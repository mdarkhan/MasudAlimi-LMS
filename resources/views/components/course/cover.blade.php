{{-- A course's background layer (homepage card, public course page): the staff-uploaded image, or — until one is
     set — the palette's deep panel colours with the site's geometric pattern and the course's icon. Fills its
     positioned parent; the dark gradient on top keeps white text readable on any photo. --}}
@props(['course', 'zoom' => false, 'eager' => false])
<div {{ $attributes->merge(['class' => 'absolute inset-0 overflow-hidden']) }} aria-hidden="true">
    @if ($course->coverUrl())
        <img src="{{ $course->coverUrl() }}" alt="" decoding="async" @if (! $eager) loading="lazy" @endif
             class="absolute inset-0 w-full h-full object-cover {{ $zoom ? 'transition-transform duration-700 ease-out group-hover:scale-105' : '' }}">
    @else
        <div class="absolute inset-0 bg-gradient-to-br from-panel to-panel-2"></div>
        <div class="absolute inset-0 geo-accent opacity-70"></div>
        <x-ui.icon :name="$course->icon()" class="absolute -right-6 -bottom-8 w-44 h-44 text-white/10 {{ $zoom ? 'transition-transform duration-700 group-hover:scale-110 group-hover:-rotate-6' : '' }}" />
    @endif
    <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/35 to-black/5"></div>
</div>
