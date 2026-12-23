{{-- A course's background layer (homepage card, public course page): the staff-uploaded image, or — until one is
     set — the palette's deep panel colours with the site's geometric pattern and the course's icon. Fills its
     positioned parent; the dark gradient on top keeps white text readable on any photo. $backdrop (the page heroes)
     darkens an uploaded picture behind the title; $blur also softens it, for a hero with a lot of text, because such
     pictures often carry their own lettering. --}}
@props(['course', 'eager' => false, 'backdrop' => false, 'blur' => false])
<div {{ $attributes->merge(['class' => 'absolute inset-0 overflow-hidden']) }} aria-hidden="true">
    {{-- The drawn background also stands in when the picture cannot be loaded. --}}
    <div @if ($course->coverUrl()) hidden @endif>
        <div class="absolute inset-0 bg-gradient-to-br from-panel to-panel-2"></div>
        <div class="absolute inset-0 geo-accent opacity-70"></div>
        <x-ui.icon :name="$course->icon()" class="absolute -right-6 -bottom-8 w-44 h-44 text-white/10" />
    </div>
    @if ($course->coverUrl())
        <img src="{{ $course->coverUrl() }}" alt="" decoding="async" onerror="this.previousElementSibling.hidden = false; this.remove()" @if (! $eager) loading="lazy" @endif
             @class(['absolute inset-0 w-full h-full object-cover', 'scale-110 blur-xl' => $blur && $course->cover_path])>
    @endif
    @if ($backdrop && $course->cover_path)<div class="absolute inset-0 bg-black/45"></div>@endif
    <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/35 to-black/5"></div>
</div>
