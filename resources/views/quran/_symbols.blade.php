{{-- Shared Quran-page symbols: the gold gradient every ornament uses (#qs-gold) and the Makki / Madani icons. The
     surah/juz number badge on /quran is the rosette from quran/_marks (#am-rosette-plain). --}}
<svg width="0" height="0" class="absolute" aria-hidden="true">
    <defs>
        <linearGradient id="qs-gold" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" class="qs-gold-a"/><stop offset="1" class="qs-gold-b"/>
        </linearGradient>
        {{-- Makki: the Kaaba (black cube, gold band, door) --}}
        <symbol id="ic-kaaba" viewBox="0 0 24 24">
            <path class="kb-side" d="M3.2 8.2 12 4.6l8.8 3.6v10.6L12 22.4l-8.8-3.6z"/>
            <path class="kb-top" d="M3.2 8.2 12 11.8l8.8-3.6L12 4.6z"/>
            <path class="kb-band" d="M3.2 10.1 12 13.7l8.8-3.6v1.7L12 15.4l-8.8-3.6z"/>
            <path class="kb-band" d="M15 15.1l2.6-1.1v4.4L15 19.5z"/>
            <path class="kb-edge" d="M12 11.8v10.6" />
        </symbol>
        {{-- Madani: the Prophet's Mosque — green dome with a crescent finial, and a minaret --}}
        <symbol id="ic-madina" viewBox="0 0 24 24">
            <path class="md-tower" d="M18.6 21V8.6l1.2-2.4 1.2 2.4V21z"/>
            <path class="md-tower" d="M18.2 11h3.2v1.1h-3.2z"/>
            <path class="md-dome" d="M3.5 21v-5.3c0-4 2.9-6.9 6.5-7.7 3.6.8 6.5 3.7 6.5 7.7V21z"/>
            <path class="md-tower" d="M9.6 8.2V5.4h.8v2.8z"/>
            <path class="md-moon" d="M10 1.8a1.75 1.75 0 1 0 1.3 2.9 1.4 1.4 0 1 1-.6-2.7 1.8 1.8 0 0 0-.7-.2z"/>
            <path class="md-base" d="M2.5 20.2h19v1.6h-19z"/>
        </symbol>
    </defs>
</svg>
