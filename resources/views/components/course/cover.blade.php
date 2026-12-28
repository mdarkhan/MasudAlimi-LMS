{{-- A course's background layer (homepage card, public course page): the staff-uploaded image, or — until one is
     set — the palette's deep panel colours with the site's geometric pattern and the course's icon. Fills its
     positioned parent; the dark gradient on top keeps white text readable on any photo. $backdrop (the page heroes)
     darkens an uploaded picture behind the title; $blur also softens it, for a hero with a lot of text, because such
     pictures often carry their own lettering. --}}
@props(['course', 'eager' => false, 'backdrop' => false, 'blur' => false, 'sizes' => '100vw'])
@php
    $url = $course->coverUrl();
    // Resized WebP/AVIF copies (cdn_srcset); a copy that fails falls back to the original file first, then the drawn background.
    $srcset = cdn_srcset($url, [400, 640, 960, 1280, 1600]);
@endphp
<div {{ $attributes->merge(['class' => 'absolute inset-0 overflow-hidden']) }} aria-hidden="true">
    {{-- The drawn background also stands in when the picture cannot be loaded. --}}
    <div @if ($url) hidden @endif>
        <div class="absolute inset-0 bg-gradient-to-br from-panel to-panel-2"></div>
        <div class="absolute inset-0 geo-accent opacity-70"></div>
        <x-ui.icon :name="$course->icon()" class="absolute -right-6 -bottom-8 w-44 h-44 text-white/10" />
    </div>
    @if ($url)
        <img src="{{ $srcset ? cdn_image($url, 960) : $url }}" @if ($srcset) srcset="{{ $srcset }}" sizes="{{ $sizes }}" data-original="{{ $url }}" @endif alt="" decoding="async"
             onerror="if (this.dataset.original) { this.removeAttribute('srcset'); this.src = this.dataset.original; delete this.dataset.original } else { this.previousElementSibling.hidden = false; this.remove() }"
             @if (! $eager) loading="lazy" @endif
             @class(['absolute inset-0 w-full h-full object-cover', 'scale-110 blur-xl' => $blur && $course->cover_path])>
    @endif
    @if ($backdrop && $course->cover_path)<div class="absolute inset-0 bg-black/45"></div>@endif
    <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/35 to-black/5"></div>
</div>
