{{-- One verse-end marker, the same markup resources/js/quran.js medal() builds. $style: a key of
     Appearance::AYAH_MARKS; $n: the verse number. Needs quran/_symbols (+ quran/_marks for the drawn designs) on the page. --}}
@php
    $digits = strtr((string) $n, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']);
    $three = mb_strlen($digits) > 2 ? ' is-3' : '';
@endphp
@if ($style === 'classic')
    <span class="ayah-mark{{ $three }}"><i></i><span class="am-o" aria-hidden="true">۝</span><b><s>{{ $digits }}</s></b></span>
@else
    <span class="ayah-mark am-svg am-{{ $style }}{{ $three }}"><svg aria-hidden="true"><use href="#am-{{ $style }}" width="100%" height="100%"/></svg><b><s>{{ $digits }}</s></b></span>
@endif
