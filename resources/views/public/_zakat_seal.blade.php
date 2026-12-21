{{-- A round rubber-stamp date seal (owner 2026-12-21): the site name along the top, "Zakat statement" along the bottom,
     the date in the middle. Used on the printed statement (the date is the day it is printed, filled by Alpine —
     pass $alpine = true) and as a preview in admin → যাকাত. Ink colour is fixed hex: it is paper, not theme. --}}
@php
    $alpine = $alpine ?? false;
    $sid = $sealId ?? 'zp-seal';
@endphp
<svg viewBox="0 0 100 100" class="{{ $sealClass ?? '' }}" role="img" aria-label="{{ __('zakat.p_sign_date') }}" style="color:#1D4F91">
    <defs>
        <path id="{{ $sid }}-top" d="M 13,50 A 37,37 0 0 1 87,50" />
        <path id="{{ $sid }}-bot" d="M 9.5,50 A 40.5,40.5 0 0 0 90.5,50" />
    </defs>
    {{-- paper under the ink, so the date line it is stamped over does not run through its lettering --}}
    <circle cx="50" cy="50" r="48" fill="#fff" fill-opacity=".94" />
    <g fill="none" stroke="currentColor">
        <circle cx="50" cy="50" r="47" stroke-width="2.2" />
        <circle cx="50" cy="50" r="44.6" stroke-width=".6" />
        <circle cx="50" cy="50" r="31" stroke-width=".9" />
    </g>
    <g fill="currentColor" font-weight="700" text-anchor="middle">
        <text font-size="8.6" letter-spacing=".4"><textPath href="#{{ $sid }}-top" startOffset="50%">মাসউদ আলিমী</textPath></text>
        <text font-size="7.4" letter-spacing=".3"><textPath href="#{{ $sid }}-bot" startOffset="50%">{{ __('zakat.seal_bottom') }}</textPath></text>
        <text x="7.6" y="52.6" font-size="6">★</text>
        <text x="92.4" y="52.6" font-size="6">★</text>
        <text x="50" y="40" font-size="5.6" font-weight="600">{{ __('zakat.p_sign_date') }}</text>
        <line x1="30" y1="42.6" x2="70" y2="42.6" stroke="currentColor" stroke-width=".5" />
        <text x="50" y="53.2" font-size="9.6" @if ($alpine) x-text="sealDay()" @endif>{{ $sealDay }}</text>
        <text x="50" y="64.6" font-size="10.4" letter-spacing=".6" @if ($alpine) x-text="sealYear()" @endif>{{ $sealYear }}</text>
    </g>
</svg>
