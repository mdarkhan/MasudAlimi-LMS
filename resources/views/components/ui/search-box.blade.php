@props(['value' => ''])
{{-- The site search field (courses, books, articles): homepage hero from `sm`, the header's pop-up, the search page.
     One look everywhere; colours in app.css (.search-box) so dark mode lifts it off the page. Attributes go on the input. --}}
<form method="GET" action="{{ route('search.index') }}" role="search" class="relative flex items-center">
    <input type="search" name="q" value="{{ $value }}" enterkeyhint="search" autocomplete="off"
           placeholder="{{ __('public.search_placeholder') }}" aria-label="{{ __('public.search_placeholder') }}"
           {{ $attributes->merge(['class' => 'search-box w-full pl-5 pr-14 py-3.5 rounded-2xl text-base text-ink placeholder-muted outline-none']) }}>
    <button type="submit" aria-label="{{ __('ui.search') }}"
            class="absolute right-2 bg-brand hover:bg-brand-strong text-brand-ink p-2.5 rounded-xl transition-colors">
        <x-ui.icon name="search" class="w-5 h-5" />
    </button>
</form>
