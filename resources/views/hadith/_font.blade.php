{{-- Amiri (OFL) for the Arabic hadith text, from our own server (the same files Google Fonts serves), only on the hadith
     pages; the text itself comes from jsDelivr. A changed file needs a new name (public/fonts is cached for a year). --}}
@push('head')
    <link rel="preload" as="font" type="font/woff2" href="{{ asset('fonts/arabic/amiri-v30-400-arabic.woff2') }}" crossorigin>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <style>
        @@font-face { font-family: 'Amiri'; font-style: normal; font-weight: 400; font-display: swap; src: url('{{ asset('fonts/arabic/amiri-v30-400-arabic.woff2') }}') format('woff2'); unicode-range: U+0600-06FF, U+0750-077F, U+0870-0891, U+0897-08E1, U+08E3-08FF, U+200C-200E, U+2010-2011, U+204F, U+2E41, U+FB50-FDFF, U+FE70-FE74, U+FE76-FEFC; }
        @@font-face { font-family: 'Amiri'; font-style: normal; font-weight: 400; font-display: swap; src: url('{{ asset('fonts/arabic/amiri-v30-400-latin.woff2') }}') format('woff2'); unicode-range: U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD; }
    </style>
@endpush
