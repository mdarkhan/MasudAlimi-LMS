{{-- Verse-end marker designs (owner's models, 2026-12-07) — chosen by the super admin (ডিজাইন ও রং → আয়াত চিহ্ন,
     `quran_ayah_mark`). Gold = the #qs-gold gradient from quran/_symbols, green = .amf, cream = .amc. The number is laid
     over the symbol by .ayah-mark.am-svg (see app.css); "classic" needs no symbol (it is the font's U+06DD ornament). --}}
<svg width="0" height="0" class="absolute" aria-hidden="true">
    <defs>
        {{-- Medallion: tall ornate diamond with fleur finials, a double gold ring, cream centre. The outline is drawn on a
             60-wide grid and stretched to 76 so the cream circle (r 23) holds three digits. --}}
        <symbol id="am-medallion" viewBox="0 0 76 100">
            <g transform="translate(38 0) scale(1.27 1) translate(-30 0)">
                <path class="amf" stroke="url(#qs-gold)" stroke-width="1.7" stroke-linejoin="round"
                      d="M30 6C32.5 13 36 17 40 21C44 25 46 30 44.5 34C50 36.5 54 42.5 57 50C54 57.5 50 63.5 44.5 66C46 70 44 75 40 79C36 83 32.5 87 30 94C27.5 87 24 83 20 79C16 75 14 70 15.5 66C10 63.5 6 57.5 3 50C6 42.5 10 36.5 15.5 34C14 30 16 25 20 21C24 17 27.5 13 30 6Z"/>
                <path class="amg" d="M30 0 31.4 6.5 30 9 28.6 6.5Z"/>
                <path class="amg" d="M30 100 31.4 93.5 30 91 28.6 93.5Z"/>
                <g class="amg">
                    <path d="M30 12.5C32.4 16 32.6 19.5 30 23C27.4 19.5 27.6 16 30 12.5Z"/>
                    <path d="M30 87.5C32.4 84 32.6 80.5 30 77C27.4 80.5 27.6 84 30 87.5Z"/>
                    <path d="M5 50 8.5 47 12 50 8.5 53Z"/>
                    <path d="M55 50 51.5 47 48 50 51.5 53Z"/>
                </g>
            </g>
            <circle cx="38" cy="50" r="26.5" class="ams" stroke-width="2.4"/>
            <circle cx="38" cy="50" r="23" class="amc" stroke="url(#qs-gold)" stroke-width="1.2"/>
        </symbol>

        {{-- Rosette (owner's model): a wide diamond of four ogee lobes and four round diagonal lobes, a double gold ring,
             and a large plain cream centre — only the number inside (owner: no flourishes). Drawn twice under two ids:
             am-rosette (verse markers) and am-rosette-plain (the surah / juz badges on /quran). --}}
        @foreach (['am-rosette', 'am-rosette-plain'] as $rosetteId)
        <symbol id="{{ $rosetteId }}" viewBox="0 0 100 100">
            @foreach ([45, 135, 225, 315] as $r)
                <g transform="rotate({{ $r }} 50 50)">
                    <circle cx="50" cy="16" r="13" class="amf" stroke="url(#qs-gold)" stroke-width="1.8"/>
                    <path class="amg" d="M50 6.5C52.4 9.5 52.6 12.5 50 15.5C47.4 12.5 47.6 9.5 50 6.5Z"/>
                </g>
            @endforeach
            @foreach ([0, 90, 180, 270] as $r)
                <g transform="rotate({{ $r }} 50 50)">
                    <path class="amf" stroke="url(#qs-gold)" stroke-width="1.8" stroke-linejoin="round"
                          d="M50 1.5C53.5 8 59.5 11.5 65.5 15C70.5 18 70.5 25 64 30L36 30C29.5 25 29.5 18 34.5 15C40.5 11.5 46.5 8 50 1.5Z"/>
                    @if ($r % 180 === 0)
                        {{-- top/bottom: a fleur --}}
                        <path class="amg" d="M50 6C53 10 53.4 14 50 18.5C46.6 14 47 10 50 6Z"/>
                        <path class="ams" stroke-width="1.3" stroke-linecap="round" d="M50 18.5C46 16 41.5 16.5 40 19.5M50 18.5C54 16 58.5 16.5 60 19.5"/>
                    @else
                        {{-- sides: a diamond --}}
                        <path class="amg" d="M50 5.5 55 11.5 50 17.5 45 11.5Z"/>
                        <path class="amf" d="M50 9 52.1 11.5 50 14 47.9 11.5Z"/>
                    @endif
                </g>
            @endforeach
            <circle cx="50" cy="50" r="33.5" class="amf" stroke="url(#qs-gold)" stroke-width="2.4"/>
            <circle cx="50" cy="50" r="30" class="ams" stroke-width="2.2"/>
            <circle cx="50" cy="50" r="26.5" class="amc" stroke="url(#qs-gold)" stroke-width="1.2"/>
        </symbol>
        @endforeach

        {{-- Ring: gold ring, pointed crest top and bottom, diamonds at the sides --}}
        <symbol id="am-ring" viewBox="0 0 100 110">
            <circle cx="50" cy="55" r="33" class="amf" stroke="url(#qs-gold)" stroke-width="5.5"/>
            <circle cx="50" cy="55" r="27.5" class="ams" stroke-width="1.4"/>
            @foreach ([0, 180] as $r)
                <g transform="rotate({{ $r }} 50 55)">
                    <path class="amg" d="M50 3C54 9.5 60 13 65.5 17C60.5 20.5 56 23 50 29.5C44 23 39.5 20.5 34.5 17C40 13 46 9.5 50 3Z"/>
                    <path class="amf" d="M50 10.5C52.6 14.5 53 18.5 50 22.5C47 18.5 47.4 14.5 50 10.5Z"/>
                </g>
            @endforeach
            @foreach ([0, 180] as $r)
                <g transform="rotate({{ $r }} 50 55)">
                    <path class="amg" d="M4 55 12.5 48 21 55 12.5 62Z"/>
                    <path class="amf" d="M8.6 55 12.5 51.8 16.4 55 12.5 58.2Z"/>
                </g>
            @endforeach
        </symbol>

        {{-- Square: double frame, round knobs at the corners, small crest top and bottom --}}
        <symbol id="am-square" viewBox="0 0 100 100">
            <rect x="14" y="14" width="72" height="72" rx="5" class="amf" stroke="url(#qs-gold)" stroke-width="4.5"/>
            <rect x="20" y="20" width="60" height="60" rx="3" class="ams" stroke-width="1.3"/>
            @foreach ([[14, 14], [86, 14], [14, 86], [86, 86]] as [$x, $y])
                <circle cx="{{ $x }}" cy="{{ $y }}" r="7.5" class="amf" stroke="url(#qs-gold)" stroke-width="3.2"/>
            @endforeach
            @foreach ([0, 180] as $r)
                <g transform="rotate({{ $r }} 50 50)">
                    <path class="amg" d="M50 3C53 7.5 57.5 10 62 12C57.5 14.5 54 16.5 50 21C46 16.5 42.5 14.5 38 12C42.5 10 47 7.5 50 3Z"/>
                    <path class="amf" d="M50 8.5C52 11 52.2 13.6 50 16.3C47.8 13.6 48 11 50 8.5Z"/>
                </g>
            @endforeach
        </symbol>

        {{-- Cartouche: a long rounded frame, crest top and bottom, diamonds at the ends — roomy for 3-digit numbers --}}
        <symbol id="am-cartouche" viewBox="0 0 160 90">
            <rect x="24" y="20" width="112" height="50" rx="25" class="amf" stroke="url(#qs-gold)" stroke-width="4.5"/>
            <rect x="30" y="26" width="100" height="38" rx="19" class="ams" stroke-width="1.3"/>
            @foreach ([0, 180] as $r)
                <g transform="rotate({{ $r }} 80 45)">
                    <path class="amg" d="M80 2C84 8.5 91 12 99 15C92.5 18 86.5 19.5 80 25C73.5 19.5 67.5 18 61 15C69 12 76 8.5 80 2Z"/>
                    <path class="amf" d="M80 8.5C82.6 12 83 15.4 80 19C77 15.4 77.4 12 80 8.5Z"/>
                    <path class="amg" d="M3 45 12.5 37.5 22 45 12.5 52.5Z"/>
                    <path class="amf" d="M7.8 45 12.5 41.3 17.2 45 12.5 48.7Z"/>
                </g>
            @endforeach
        </symbol>

        {{-- Cloud: scalloped frame, crest top and bottom, diamonds at the ends --}}
        <symbol id="am-cloud" viewBox="0 0 160 96">
            <path class="amf" stroke="url(#qs-gold)" stroke-width="4.5" stroke-linejoin="round"
                  d="M42 26C50 16 63 18 67 24C71 18 76 17 80 17C84 17 89 18 93 24C97 18 110 16 118 26C130 24 140 34 136 48C140 62 130 72 118 70C110 80 97 78 93 72C89 78 84 79 80 79C76 79 71 78 67 72C63 78 50 80 42 70C30 72 20 62 24 48C20 34 30 24 42 26Z"/>
            <path class="ams" stroke-width="1.3" transform="translate(80 48) scale(.84) translate(-80 -48)"
                  d="M42 26C50 16 63 18 67 24C71 18 76 17 80 17C84 17 89 18 93 24C97 18 110 16 118 26C130 24 140 34 136 48C140 62 130 72 118 70C110 80 97 78 93 72C89 78 84 79 80 79C76 79 71 78 67 72C63 78 50 80 42 70C30 72 20 62 24 48C20 34 30 24 42 26Z"/>
            @foreach ([0, 180] as $r)
                <g transform="rotate({{ $r }} 80 48)">
                    <path class="amg" d="M80 1C84 7.5 90.5 11 98 14C91.5 17 86 18.5 80 23.5C74 18.5 68.5 17 62 14C69.5 11 76 7.5 80 1Z"/>
                    <path class="amf" d="M80 7.5C82.6 11 83 14.4 80 18C77 14.4 77.4 11 80 7.5Z"/>
                    <path class="amg" d="M2 48 11.5 40.5 21 48 11.5 55.5Z"/>
                    <path class="amf" d="M6.8 48 11.5 44.3 16.2 48 11.5 51.7Z"/>
                </g>
            @endforeach
        </symbol>
    </defs>
</svg>
