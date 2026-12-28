{{-- The scrolling line under the public header (owner 2026-12-20): live public notices with "show_ticker" on.
     Pauses on hover/focus and stands still under prefers-reduced-motion. A visitor cannot close it (owner 2026-12-24).
     Its speed is set in admin → notices (`notice_ticker_speed`). --}}
@php
    try {
        $items = \App\Models\Notice::ticker();
        $speed = (int) app(\App\Services\Settings\SettingService::class)->get('notice_ticker_speed');
    } catch (\Throwable) {
        $items = collect();   // error pages render this layout too, maybe with the database down
    }
    $round = \App\Models\Notice::tickerRound($items->map->tickerText());
    $link = $items->first(fn ($n) => filled($n->link_url));
@endphp

@if ($items->isNotEmpty())
    <div class="notice-ticker relative bg-panel text-white" role="region" aria-label="{{ __('notices.ticker_label') }}">
        <div class="max-w-6xl 2xl:max-w-[88rem] mx-auto flex items-center gap-2 sm:gap-3 px-3 sm:px-6 h-10">
            <span class="shrink-0 inline-flex items-center gap-1.5 rounded-full bg-white/15 ring-1 ring-white/20 px-2.5 py-0.5 text-xs font-bold">
                <x-ui.icon name="megaphone" class="w-3.5 h-3.5" />
                <span class="hidden sm:inline">{{ __('notices.ticker_badge') }}</span>
            </span>

            <div class="notice-ticker-viewport relative min-w-0 flex-1 overflow-hidden" style="--ticker-duration: {{ round($round['length'] / (2 * max(1, $speed)), 1) }}s">
                <div class="notice-ticker-track flex w-max">
                    @foreach (range(1, $round['repeat'] * 2) as $nth)
                        @php $copy = $nth > 1; @endphp
                        <ul class="flex shrink-0 items-center" @if ($copy) aria-hidden="true" @endif>
                            @foreach ($items as $n)
                                <li class="flex items-center whitespace-nowrap text-sm font-semibold">
                                    @if ($n->link_url)
                                        <a href="{{ $n->link_url }}" @if ($copy) tabindex="-1" @endif class="inline-flex h-10 items-center hover:underline underline-offset-4">{{ $n->tickerText() }}</a>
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
        </div>
    </div>
@endif
