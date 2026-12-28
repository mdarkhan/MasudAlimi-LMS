{{-- Arabic fonts of the Quran pages (and the games and the admin colour preview), from our own server so nothing waits for
     Google: Amiri Quran (Uthmani / Tajweed) and Scheherazade New (IndoPak), the same files Google Fonts serves, plus two
     tiny cuts of Scheherazade New: "Quran Digits" (bold ٠-٩ of the verse marker) and "Quran Bismillah" (the ﷽ sign).
     Declared here, not in app.css, so other pages stay as they are. All OFL (licences beside the files).
     public/fonts is cached for a year: a changed file needs a new name.
     `preload` = the files this page certainly shows first. --}}
@php
    $arabicRange = 'U+0600-06FF, U+0750-077F, U+0870-0891, U+0897-08E1, U+08E3-08FF, U+200C-200E, U+2010-2011, U+204F, U+2E41, U+FB50-FDFF, U+FE70-FE74, U+FE76-FEFC';
    $latinRange = 'U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD';
@endphp
@push('head')
    @foreach ($preload ?? [] as $file)
        <link rel="preload" as="font" type="font/woff2" href="{{ asset("fonts/arabic/{$file}.woff2") }}" crossorigin>
    @endforeach
    <link rel="preconnect" href="https://api.alquran.cloud" crossorigin>
    <style>
        @foreach ([
            ['Amiri Quran', 400, 'amiri-quran-v19-arabic', $arabicRange],
            ['Amiri Quran', 400, 'amiri-quran-v19-latin', $latinRange],
            ['Scheherazade New', 400, 'scheherazade-new-v21-400-arabic', $arabicRange],
            ['Scheherazade New', 400, 'scheherazade-new-v21-400-latin', $latinRange],
            ['Quran Digits', 700, 'quran-digits-v1', 'U+0660-0669'],
            ['Quran Bismillah', 400, 'quran-bismillah-v1', 'U+FDFD'],
        ] as [$family, $weight, $file, $range])
        @@font-face { font-family: '{{ $family }}'; font-style: normal; font-weight: {{ $weight }}; font-display: swap; src: url('{{ asset("fonts/arabic/{$file}.woff2") }}') format('woff2'); unicode-range: {{ $range }}; }
        @endforeach
    </style>
@endpush
