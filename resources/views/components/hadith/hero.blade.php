{{-- Header of /hadith and every collection page (owner 2026-12-09): the night-sky artwork of Masjid an-Nabawi supplied by
     the owner (public/images/hadith/masjid-nabawi-night.webp, cropped from the original) on the end side, fading into
     the night colour; the text sits at the start on wide screens and in the middle over a dimmed picture on phones.
     ONE height for all of them (.hadith-hero, app.css). Night colours are fixed — the same in light and dark mode.
     Also used by /quran (owner 2026-12-09) with its own picture: `image` = path under public/, `art` = extra img classes. --}}
@props(['image' => 'images/hadith/masjid-nabawi-night.webp', 'art' => ''])
<section {{ $attributes->merge(['class' => 'hadith-night relative overflow-hidden']) }}>
    <img src="{{ asset($image) }}" alt="" aria-hidden="true" decoding="async" fetchpriority="high"
         class="hadith-night-art {{ $art }} absolute inset-y-0 end-0 h-full w-full lg:w-[52%] object-cover">
    <div class="hadith-hero relative max-w-6xl mx-auto px-4 sm:px-6 py-6 text-center lg:text-start">
        <div class="lg:max-w-xl">
            {{ $slot }}
        </div>
    </div>
</section>
