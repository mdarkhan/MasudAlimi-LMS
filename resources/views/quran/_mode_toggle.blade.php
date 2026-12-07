{{-- Reading-view switch (owner 2026-12-07): [আয়াত ধরে | পড়ার মোড]. Choosing পড়ার মোড turns that button into the reading
     choices right where it was — [আয়াত ধরে | আরবি | অর্থ]; tapping আয়াত ধরে brings the single পড়ার মোড button back.
     $wide: stretch to the container (phone row, settings drawer). --}}
@php $item = ($wide ?? false) ? 'segmented-item flex-1' : 'segmented-item px-3!'; @endphp
<div class="segmented {{ ($wide ?? false) ? 'w-full' : '' }}" role="group" aria-label="{{ __('quran.reading_view') }}">
    <button type="button" class="{{ $item }}" :aria-current="prefs.mode === 'translation'" @click="setMode('translation')">{{ __('quran.mode_translation') }}</button>
    <button type="button" class="{{ $item }}" x-show="prefs.mode !== 'reading'" @click="setMode('reading')">{{ __('quran.mode_reading') }}</button>
    <button type="button" class="{{ $item }} quran-read-opt" x-show="prefs.mode === 'reading'" x-cloak
            x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="opacity-0 scale-90" x-transition:enter-end="opacity-100 scale-100"
            :aria-current="prefs.readShow === 'arabic'" @click="setReadShow('arabic')">{{ __('quran.show_arabic_reading') }}</button>
    <button type="button" class="{{ $item }} quran-read-opt" x-show="prefs.mode === 'reading'" x-cloak
            x-transition:enter="transition duration-200 ease-out delay-75" x-transition:enter-start="opacity-0 scale-90" x-transition:enter-end="opacity-100 scale-100"
            :aria-current="prefs.readShow === 'translation'" @click="setReadShow('translation')">{{ __('quran.show_meaning_reading') }}</button>
</div>
