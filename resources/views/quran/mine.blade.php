@php
    $en = app()->getLocale() === 'en';
    $doneSurahs = collect($hifz)->filter(fn ($n, $s) => $n >= $ayahs[$s])->count();
    $percent = round($memorized / \App\Support\QuranMeta::TOTAL_AYAHS * 100, 1);
@endphp
{{-- Students see it inside their own panel (sidebar → আমার কুরআন); staff get the public layout. --}}
@if (auth()->user()->isStudent())
    <x-layout.student :title="__('quran.my_quran')" :heading="__('quran.my_quran')">
        {{-- Header card: intro + the homepage's glowing Al-Quran button (owner 2026-12-08). --}}
        <div class="max-w-4xl relative overflow-hidden rounded-2xl border border-line bg-card p-5 sm:p-6 mb-6">
            <div class="absolute inset-0 geo-accent opacity-50" aria-hidden="true"></div>
            <div class="relative flex flex-col sm:flex-row sm:items-center gap-4 sm:gap-6">
                <p class="flex-1 text-sm text-muted leading-relaxed">{{ __('quran.my_quran_intro') }}</p>
                <x-quran.cta class="self-start sm:self-center shrink-0" />
            </div>
        </div>
        <div class="max-w-4xl">@include('quran._mine_body')</div>
    </x-layout.student>
@else
    <x-layout.public :title="__('quran.my_quran')" :canonical="route('quran.mine')">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 py-8 sm:py-12">
            <a href="{{ route('quran.index') }}" class="tap text-sm text-brand font-semibold">← {{ __('quran.title') }}</a>
            <h1 class="text-2xl sm:text-3xl font-black text-ink mt-2">{{ __('quran.my_quran') }}</h1>
            <p class="text-muted mt-1 text-sm">{{ __('quran.my_quran_intro') }}</p>
            @include('quran._mine_body')
        </div>
    </x-layout.public>
@endif
