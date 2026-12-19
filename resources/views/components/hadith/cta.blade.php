{{-- The Al-Hadith button beside Al-Quran on the homepage (owner 2026-12-09): the login button's green style (brand gradient,
     light sweep — .hero-cta-primary; no arrow, owner 2026-12-09), with the SAME dome as the hadith number badges (hadith/_dome, follows
     the super admin's choice) on a light tile so its greens and gold read on the green button. The dome gently rises and a
     light passes over it now and then. Styles: .hero-cta-hadith / .hero-dome* in app.css. Hidden when hadith is switched off. --}}
@if (\App\Support\Features::on('hadith'))
    @include('hadith._dome', ['id' => 'hero-hd'])
    <a href="{{ route('hadith.index') }}" {{ $attributes->merge(['class' => 'hero-cta hero-cta-primary hero-cta-hadith press']) }}>
        <span class="hero-cta-icon">
            <svg class="hero-dome" viewBox="0 0 100 100" aria-hidden="true"><use href="#hero-hd" width="100" height="100"/></svg>
        </span>
        <span class="hero-cta-label">{{ __('nav.al_hadith') }}</span>
    </a>
@endif
