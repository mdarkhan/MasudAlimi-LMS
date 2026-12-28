{{-- The site logo the super admin chose (Appearance::LOGOS, owner 2026-12-10): the transparent emblem image, or the
     original line drawing (x-ui.logo-mark, which takes its colour from `currentColor`). Size it with classes — for the
     image give a height and `w-auto` (the emblem is about 6:5). Decorative: the link/text beside it names the site. --}}
@if (app(\App\Services\Settings\Appearance::class)->logoIsSvg())
    <x-ui.logo-mark {{ $attributes }} />
@else
    {{-- Shown at most ~70px wide, so resized copies (cdn_srcset) instead of the 1162px file; the original if one fails. --}}
    @php $logo = logo_asset('mark.webp'); $logoSet = cdn_srcset($logo, [80, 160, 240]); @endphp
    <img src="{{ $logoSet ? cdn_image($logo, 160) : $logo }}" @if ($logoSet) srcset="{{ $logoSet }}" sizes="72px" onerror="this.removeAttribute('srcset'); this.onerror = null; this.src = '{{ $logo }}'" @endif
         alt="" width="1162" height="962" decoding="async" {{ $attributes->merge(['class' => 'object-contain']) }}>
@endif
