{{-- Number badge for the hadith pages: the Green Dome over the Prophet's ﷺ resting place. Two designs, chosen by the
     super admin (ডিজাইন ও রং → হাদীসের গম্বুজ, `hadith_dome`, Appearance::HADITH_DOMES):
       classic — a plain onion dome in the logo green with a crescent finial (owner 2026-12-09);
       nabawi  — drawn from the owner's photo of the real dome: a ribbed green dome on a two-tier drum with arched
                 windows and a gold finial with a crescent, in the photo's greens and gold.
     The white number is laid over it by .hadith-dome (app.css); `.hd-{design}` on a wrapper sets where it sits.
     $dome = which design (default: the setting); $id = the symbol id (default hd-dome; the admin preview passes its own). --}}
@php
    $dome ??= app(\App\Services\Settings\Appearance::class)->hadithDome();
    $id ??= 'hd-dome';
@endphp
<svg width="0" height="0" class="absolute" aria-hidden="true">
    <defs>
        @if ($dome === 'nabawi')
            <linearGradient id="{{ $id }}-g" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#3fa06a"/><stop offset=".55" stop-color="#237a48"/><stop offset="1" stop-color="#145a33"/>
            </linearGradient>
            <linearGradient id="{{ $id }}-d" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#2b8752"/><stop offset="1" stop-color="#1a6a3d"/>
            </linearGradient>
            <linearGradient id="{{ $id }}-au" x1="0" y1="0" x2="1" y2="0">
                <stop offset="0" stop-color="#f3d27a"/><stop offset=".5" stop-color="#d4a33c"/><stop offset="1" stop-color="#9c6f1e"/>
            </linearGradient>
            <symbol id="{{ $id }}" viewBox="0 0 100 100">
                {{-- gold finial: crescent, spire, two beads, a cone on the apex --}}
                <g fill="url(#{{ $id }}-au)">
                    <path d="M50 .4a3.4 3.4 0 1 0 2.9 5.2 2.6 2.6 0 1 1-1.2-4.8A3.5 3.5 0 0 0 50 .4z"/>
                    <path d="M49.2 6.5h1.6v11h-1.6z"/>
                    <ellipse cx="50" cy="10" rx="1.7" ry="1.4"/>
                    <ellipse cx="50" cy="14" rx="2.2" ry="1.7"/>
                    <path d="M45.5 21.5 50 16.4l4.5 5.1z"/>
                </g>
                {{-- the dome, with its ribs and a soft highlight --}}
                <path fill="url(#{{ $id }}-g)" d="M17.5 63C16.5 46.5 24 33.5 36 27C42.5 23.4 47.5 22 50 19.5C52.5 22 57.5 23.4 64 27C76 33.5 83.5 46.5 82.5 63Z"/>
                <g fill="none" stroke="#0f4a2a" stroke-opacity=".38" stroke-width=".9">
                    @foreach ([-28, -19, -10, 0, 10, 19, 28] as $dx)
                        <path d="M50 20.5Q{{ 50 + $dx * 1.35 }} 40 {{ 50 + $dx * 1.12 }} 63"/>
                    @endforeach
                </g>
                <path fill="#fff" fill-opacity=".13" d="M27 50C28 40 34 32.5 43 28.5C37 34.5 33 42 32 52Z"/>
                {{-- upper drum: a band of small arched windows --}}
                <rect x="15.5" y="62" width="69" height="12" rx="1" fill="url(#{{ $id }}-d)"/>
                <g fill="#0b3a20" fill-opacity=".75">
                    @foreach ([21, 28.5, 36, 43.5, 56.5, 64, 71.5, 79] as $x)
                        <path d="M{{ $x - 1.7 }} 72.2v-5.2a1.7 1.7 0 0 1 3.4 0v5.2z"/>
                    @endforeach
                </g>
                <path d="M15.5 62.4h69M15 74h70" stroke="#0f4a2a" stroke-opacity=".55" stroke-width="1"/>
                {{-- lower drum: wider, with larger arches --}}
                <rect x="10" y="74" width="80" height="16" rx="1" fill="url(#{{ $id }}-d)"/>
                <g fill="#0b3a20" fill-opacity=".72">
                    @foreach ([17, 28, 39, 50, 61, 72, 83] as $x)
                        <path d="M{{ $x - 2.6 }} 88v-7.4a2.6 2.6 0 0 1 5.2 0V88z"/>
                    @endforeach
                </g>
                {{-- white stone ledge it stands on --}}
                <rect x="7" y="89.5" width="86" height="5" rx="1.2" fill="#e9e4d6"/>
                <path d="M7 90h86" stroke="#1a6a3d" stroke-width="1.4"/>
            </symbol>
        @else
            <linearGradient id="{{ $id }}-g" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#0f6b4f"/><stop offset="1" stop-color="#0b3a2c"/>
            </linearGradient>
            <symbol id="{{ $id }}" viewBox="0 0 100 100">
                <g fill="url(#{{ $id }}-g)">
                    {{-- finial: pole, ball, crescent --}}
                    <path d="M48.8 17V9h2.4v8z"/>
                    <circle cx="50" cy="12.5" r="2.8"/>
                    <path d="M50 .8a4.3 4.3 0 1 0 3.6 6.7 3.4 3.4 0 1 1-1.4-6.2A4.4 4.4 0 0 0 50 .8z"/>
                    {{-- dome --}}
                    <path d="M23 84C14 76 9 66 11 55.5C13 44 25 36 37 31C44.5 28 49 23 50 15.5C51 23 55.5 28 63 31C75 36 87 44 89 55.5C91 66 86 76 77 84Z"/>
                    {{-- drum --}}
                    <rect x="13" y="82" width="74" height="13" rx="2.5"/>
                </g>
                {{-- fine light lines on the drum --}}
                <path fill="none" stroke="#fff" stroke-opacity=".28" stroke-width="1.2" d="M13 82.5H87M17 88.5H83"/>
            </symbol>
        @endif
    </defs>
</svg>
