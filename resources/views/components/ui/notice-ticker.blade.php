{{-- The scrolling line under the public header (owner 2026-12-20): live public notices with "show_ticker" on.
     Pauses on hover/focus, stands still under prefers-reduced-motion, and × hides it in this browser
     (localStorage `notice-ticker:hidden` keeps the ids + edit time, so an edited notice comes back). --}}
@php
    try {
        $items = \App\Models\Notice::ticker();
    } catch (\Throwable) {
        $items = collect();   // error pages render this layout too, maybe with the database down
    }
    $key = $items->map(fn ($n) => $n->id.'-'.$n->updated_at?->timestamp)->implode(',');
    $link = $items->first(fn ($n) => filled($n->link_url));
    $chars = $items->sum(fn ($n) => mb_strlen($n->tickerText()));
@endphp

@if ($items->isNotEmpty())
    <div x-data="{ hidden: (localStorage.getItem('notice-ticker:hidden') || '') === @js($key) }" x-show="! hidden" x-cloak
         class="notice-ticker relative bg-panel text-white" role="region" aria-label="{{ __('notices.ticker_label') }}">
        <div class="max-w-6xl 2xl:max-w-[88rem] mx-auto flex items-center gap-2 sm:gap-3 px-3 sm:px-6 h-10">
            <span class="shrink-0 inline-flex items-center gap-1.5 rounded-full bg-white/15 ring-1 ring-white/20 px-2.5 py-0.5 text-xs font-bold">
                <x-ui.icon name="megaphone" class="w-3.5 h-3.5" />
                <span class="hidden sm:inline">{{ __('notices.ticker_badge') }}</span>
            </span>

            <div class="notice-ticker-viewport relative min-w-0 flex-1 overflow-hidden" style="--ticker-duration: {{ max(18, (int) round($chars / 4)) }}s">
                <div class="notice-ticker-track flex w-max">
                    @foreach ([false, true] as $copy)
                        <ul class="flex shrink-0 items-center" @if ($copy) aria-hidden="true" @endif>
                            @foreach ($items as $n)
                                <li class="flex items-center whitespace-nowrap text-sm font-semibold">
                                    @if ($n->link_url)
                                        <a href="{{ $n->link_url }}" @if ($copy) tabindex="-1" @endif class="hover:underline underline-offset-4">{{ $n->tickerText() }}</a>
                                    @else
                                        <span>{{ $n->tickerText() }}</span>
                                    @endif
                                    <span class="mx-6 text-white/50" aria-hidden="true">✦</span>
                                </li>
                            @endforeach
                        </ul>
                    @endforeach
                </div>
            </div>

            @if ($link)
                <a href="{{ $link->link_url }}"
                   class="press shrink-0 hidden sm:inline-flex items-center gap-1 rounded-full bg-white px-3 py-1 text-xs font-bold text-panel hover:bg-white/90">
                    {{ $link->link_label ?: __('notices.ticker_more') }} <x-ui.icon name="chevron" class="w-3.5 h-3.5" />
                </a>
            @endif
            <button type="button" class="shrink-0 grid place-items-center w-7 h-7 rounded-full text-white/80 hover:text-white hover:bg-white/15"
                    x-on:click="localStorage.setItem('notice-ticker:hidden', @js($key)); hidden = true"
                    aria-label="{{ __('notices.ticker_close') }}">
                <x-ui.icon name="close" class="w-4 h-4" />
            </button>
        </div>
    </div>
@endif
