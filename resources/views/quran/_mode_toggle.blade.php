{{-- Reading-view switch (owner 2026-12-07). The mode in use opens into its own choices, right where its button was;
     the other mode stays a single button:
       verse by verse (default) → [আরবি ও অর্থ | শুধু আরবি | শুধু অর্থ | পড়ার মোড]
       reading                  → [আয়াত ধরে | আরবি | অর্থ]
     $wide: stretch to the container (phone row, settings drawer). --}}
@php $item = ($wide ?? false) ? 'segmented-item flex-1' : 'segmented-item px-3!'; @endphp
@php $in = 'x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="opacity-0 scale-90" x-transition:enter-end="opacity-100 scale-100"'; @endphp
<div class="segmented {{ ($wide ?? false) ? 'w-full' : '' }}" role="group" aria-label="{{ __('quran.reading_view') }}">
    {{-- verse by verse --}}
    <button type="button" class="{{ $item }}" x-show="prefs.mode !== 'translation'" x-cloak @click="setMode('translation')">{{ __('quran.mode_translation') }}</button>
    @foreach (['both' => 'show_both', 'arabic' => 'show_arabic', 'translation' => 'show_meaning'] as $value => $label)
        <button type="button" class="{{ $item }} quran-read-opt" x-show="prefs.mode === 'translation'" {!! $in !!}
                :aria-current="prefs.verseShow === @js($value)" @click="setVerseShow(@js($value))">{{ __('quran.'.$label) }}</button>
    @endforeach

    {{-- reading --}}
    <button type="button" class="{{ $item }}" x-show="prefs.mode !== 'reading'" @click="setMode('reading')">{{ __('quran.mode_reading') }}</button>
    @foreach (['arabic' => 'show_arabic_reading', 'translation' => 'show_meaning_reading'] as $value => $label)
        <button type="button" class="{{ $item }} quran-read-opt" x-show="prefs.mode === 'reading'" x-cloak {!! $in !!}
                :aria-current="prefs.readShow === @js($value)" @click="setReadShow(@js($value))">{{ __('quran.'.$label) }}</button>
    @endforeach
</div>
