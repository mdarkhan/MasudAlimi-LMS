@props([
    'notices' => [],   // collection of active Notice models
])

{{-- Notice cards (owner 2026-12-20): a coloured header per tone (announcement = the palette's panel green with a
     megaphone, info = blue, urgent = red), the title, then the body split by Notice::contentBlocks() —
     paragraphs, a numbered list (two columns on wide screens, first six shown, "show all" for the rest) — and an
     optional button. Plain text, always escaped. --}}
@if (count($notices) > 0)
    <div class="space-y-4" role="region" aria-label="{{ __('notices.heading') }}">
        @foreach ($notices as $notice)
            @php
                $tone = in_array($notice->tone, \App\Models\Notice::TONES, true) ? $notice->tone : 'info';
                $blocks = $notice->contentBlocks();
                $extra = max(0, count($blocks['items']) - 6);
                $head = [
                    'announcement' => 'bg-gradient-to-br from-panel to-panel-2 text-white',
                    'info' => 'bg-lapis-tint text-lapis',
                    'urgent' => 'bg-rose-50 text-rose-800 dark:bg-rose-500/15 dark:text-rose-200',
                ][$tone];
                $tile = [
                    'announcement' => 'bg-white/15 ring-1 ring-white/25',
                    'info' => 'bg-lapis/10',
                    'urgent' => 'bg-rose-500/15',
                ][$tone];
                $icon = ['announcement' => 'megaphone', 'info' => 'bell', 'urgent' => 'flag'][$tone];
            @endphp
            <article x-data="{ all: false }" @class([
                'notice-card relative overflow-hidden rounded-(--radius-card) border bg-card shadow-(--shadow-soft)',
                'border-line' => $tone === 'announcement',
                'border-lapis/25' => $tone === 'info',
                'border-rose-300 dark:border-rose-500/40' => $tone === 'urgent',
            ])>
                <header class="relative flex items-center gap-3 px-4 py-3.5 sm:px-6 sm:py-4 {{ $head }}">
                    @if ($tone === 'announcement')
                        <div class="absolute inset-0 geo-accent opacity-50" aria-hidden="true"></div>
                    @endif
                    <span class="relative grid place-items-center w-10 h-10 shrink-0 rounded-xl {{ $tile }}">
                        <x-ui.icon :name="$icon" class="w-5 h-5" />
                    </span>
                    <div class="relative min-w-0 wrap-anywhere">
                        <p class="text-xs font-bold opacity-80">{{ __('notices.tone_'.$tone) }}</p>
                        <h2 class="text-base sm:text-lg font-black leading-snug">{{ $notice->title ?: __('notices.tone_'.$tone) }}</h2>
                    </div>
                </header>

                <div class="px-4 py-4 sm:px-6 sm:py-5 space-y-4 wrap-anywhere text-sm sm:text-[0.95rem] text-ink">
                    @foreach ($blocks['intro'] as $p)
                        <p class="leading-relaxed">{{ $p }}</p>
                    @endforeach

                    @if ($blocks['items'] !== [])
                        <ol class="grid gap-x-8 gap-y-3 md:grid-cols-2">
                            @foreach ($blocks['items'] as $i => $item)
                                <li class="flex items-start gap-3" @if ($i >= 6) x-show="all" x-cloak @endif>
                                    <span class="mt-0.5 grid place-items-center w-6 h-6 shrink-0 rounded-full bg-brand-tint text-brand-strong text-xs font-bold tabular-nums">{{ bn($i + 1) }}</span>
                                    <span class="min-w-0 leading-relaxed">
                                        @if ($item['label'])<strong class="font-bold text-ink">{{ $item['label'] }}:</strong>@endif
                                        <span class="{{ $item['label'] ? 'text-muted' : '' }}">{{ $item['text'] }}</span>
                                    </span>
                                </li>
                            @endforeach
                        </ol>
                        @if ($extra > 0)
                            <button type="button" x-show="! all" x-on:click="all = true"
                                    class="tap gap-1 text-sm font-semibold text-brand hover:underline underline-offset-4">
                                {{ __('notices.show_all', ['count' => bn($extra)]) }} <x-ui.icon name="chevron-down" class="w-4 h-4" />
                            </button>
                        @endif
                    @endif

                    @foreach ($blocks['outro'] as $p)
                        <p class="leading-relaxed">{{ $p }}</p>
                    @endforeach

                    @if ($notice->link_url)
                        <div class="pt-1">
                            <x-ui.button :href="$notice->link_url">
                                {{ $notice->link_label ?: __('notices.ticker_more') }} <x-ui.icon name="chevron" class="w-4 h-4" />
                            </x-ui.button>
                        </div>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
@endif
