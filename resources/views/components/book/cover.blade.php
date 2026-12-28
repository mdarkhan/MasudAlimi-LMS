{{-- A book's cover, filling its positioned parent. Without a cover, or when the picture cannot be loaded, the site's
     pattern with a book icon and the title. --}}
@props(['book', 'eager' => false, 'sizes' => '(min-width: 1024px) 200px, (min-width: 640px) 30vw, 45vw'])
@php
    $url = $book->coverUrl();
    // Resized WebP/AVIF copies (cdn_srcset); a copy that fails falls back to the original file first, then the drawn cover.
    $srcset = cdn_srcset($url, [160, 240, 320, 480]);
@endphp
<div class="absolute inset-0" @if ($url) hidden @endif aria-hidden="true">
    <div class="absolute inset-0 geo-accent opacity-60"></div>
    <div class="absolute inset-0 flex flex-col items-center justify-center gap-2 p-3 text-center text-brand-strong">
        <x-ui.icon name="book" class="w-9 h-9 shrink-0" />
        <span class="text-xs font-bold leading-snug line-clamp-3">{{ $book->title }}</span>
    </div>
</div>
@if ($url)
    <img src="{{ $srcset ? cdn_image($url, 320) : $url }}" @if ($srcset) srcset="{{ $srcset }}" sizes="{{ $sizes }}" data-original="{{ $url }}" @endif alt="{{ $book->title }}"
         onerror="if (this.dataset.original) { this.removeAttribute('srcset'); this.src = this.dataset.original; delete this.dataset.original } else { this.previousElementSibling.hidden = false; this.remove() }"
         class="absolute inset-0 w-full h-full object-cover" @if (! $eager) loading="lazy" @endif decoding="async">
@endif
