{{-- The site logo the super admin chose (Appearance::LOGOS, owner 2026-12-10): the transparent emblem image, or the
     original line drawing (x-ui.logo-mark, which takes its colour from `currentColor`). Size it with classes — for the
     image give a height and `w-auto` (the emblem is about 6:5). Decorative: the link/text beside it names the site. --}}
@if (app(\App\Services\Settings\Appearance::class)->logoIsSvg())
    <x-ui.logo-mark {{ $attributes }} />
@else
    <img src="{{ logo_asset('mark.webp') }}" alt="" width="1162" height="962" decoding="async" {{ $attributes->merge(['class' => 'object-contain']) }}>
@endif
