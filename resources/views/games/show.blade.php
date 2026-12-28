@php $title = __('games.'.$game); @endphp
@if ($game === 'ayah')
    @include('quran._font')
@endif
@if (auth()->user()?->isStudent())
    <x-layout.student :title="$title" :heading="$title">
        <div class="max-w-2xl">@include('games._play')</div>
    </x-layout.student>
@else
    <x-layout.public :title="$title" :description="\Illuminate\Support\Facades\Lang::has('games.'.$game.'_seo') ? __('games.'.$game.'_seo') : __('games.'.$game.'_desc')" :canonical="route('games.show', $game)">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 py-8 sm:py-12">
            <a href="{{ route('games.index') }}" class="tap text-sm text-brand font-semibold">← {{ __('games.back') }}</a>
            <h1 class="text-2xl sm:text-3xl font-black text-ink mt-2 mb-5">{{ $title }}</h1>
            @include('games._play')
        </div>
    </x-layout.public>
@endif
