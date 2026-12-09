{{-- The glowing gold Al-Quran button (homepage hero, My Quran). Styles: .hero-cta-quran in app.css. --}}
<a href="{{ route('quran.index') }}" {{ $attributes->merge(['class' => 'hero-cta hero-cta-quran press']) }}>
    <span class="hero-cta-icon">
        {{-- a book that keeps opening and closing on its rehal, light rising from the open pages --}}
        <svg class="hero-book" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <g class="hero-book-rays"><path d="M12 1.6v1.8M7.6 3.2l.9 1.4M16.4 3.2l-.9 1.4"/></g>
            <g class="hero-book-left"><path d="M12 7.4C10 6 7.3 5.5 4.2 6v10.4c3.1-.5 5.8 0 7.8 1.4"/><path d="M6.6 9c1.4 0 2.5.3 3.4.8M6.6 11.8c1.4 0 2.5.3 3.4.8"/></g>
            <g class="hero-book-right"><path d="M12 7.4c2-1.4 4.7-1.9 7.8-1.4v10.4c-3.1-.5-5.8 0-7.8 1.4"/><path d="M17.4 9c-1.4 0-2.5.3-3.4.8M17.4 11.8c-1.4 0-2.5.3-3.4.8"/></g>
            <path d="M12 7.4v10.4"/>
            <path d="M6.8 21.6 17.2 18.6M17.2 21.6 6.8 18.6"/>
        </svg>
    </span>
    <span class="hero-cta-label">{{ __('nav.quran') }}</span>
</a>
