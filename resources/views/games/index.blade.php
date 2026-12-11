{{-- খেলাঘর hub. Students see it inside their own panel; guests and staff in the public layout. --}}
@if (auth()->user()?->isStudent())
    <x-layout.student :title="__('games.title')" :heading="__('games.title')">
        <div class="max-w-4xl">@include('games._hub')</div>
    </x-layout.student>
@else
    <x-layout.public :title="__('games.title')" :description="__('games.intro')" :canonical="route('games.index')">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 py-8 sm:py-12">
            <h1 class="text-2xl sm:text-3xl font-black text-ink">{{ __('games.title') }}</h1>
            @include('games._hub')
        </div>
    </x-layout.public>
@endif
