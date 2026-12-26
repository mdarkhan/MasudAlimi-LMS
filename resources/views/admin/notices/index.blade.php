@php
    $now = now();
    $statusOf = function ($n) use ($now) {
        if (! $n->is_active) return ['status_inactive', 'neutral'];
        if ($n->starts_at && $now->lt($n->starts_at)) return ['status_scheduled', 'info'];
        if ($n->ends_at && $now->gt($n->ends_at)) return ['status_expired', 'warning'];
        return ['status_live', 'success'];
    };
@endphp

<x-layout.admin :title="__('notices.heading')" :heading="__('notices.heading')">
    <p class="text-xs text-muted mb-3">{{ __('notices.window_hint') }}</p>

    {{-- Add --}}
    <x-ui.card class="mb-5">
        <form method="POST" action="{{ route('admin.notices.store') }}" class="space-y-3">
            @csrf
            @error('show_card')<x-ui.alert type="error">{{ $message }}</x-ui.alert>@enderror
            @include('admin.notices._fields', ['n' => null])
            <div class="flex justify-end">
                <x-ui.button type="submit">{{ __('notices.add') }}</x-ui.button>
            </div>
        </form>
    </x-ui.card>

    {{-- Speed of the scrolling line, with a live sample (owner 2026-12-24) --}}
    @php
        [$slowest, $fastest] = \App\Models\Notice::TICKER_SPEEDS;
        $sample = $ticker->isNotEmpty() ? $ticker->map->tickerText() : collect([__('notices.speed_sample')]);
        $round = \App\Models\Notice::tickerRound($sample);
    @endphp
    <x-ui.card class="mb-5">
        <form method="POST" action="{{ route('admin.notices.ticker-speed') }}" x-data="{ speed: {{ (int) old('speed', $tickerSpeed) }} }">
            @csrf @method('PUT')
            <h2 class="font-bold text-ink">{{ __('notices.speed') }}</h2>
            <div class="notice-ticker mt-3 rounded-xl bg-panel text-white px-3 h-10 flex items-center" aria-hidden="true">
                <div class="notice-ticker-viewport min-w-0 flex-1 overflow-hidden" :style="`--ticker-duration: ${ {{ $round['length'] }} / (2 * speed) }s`">
                    <div class="notice-ticker-track flex w-max">
                        @foreach (range(1, $round['repeat'] * 2) as $nth)
                            <span class="flex shrink-0 whitespace-nowrap text-sm font-semibold">@foreach ($sample as $text)<span>{{ $text }}</span><span class="mx-6 text-white/50">✦</span>@endforeach</span>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="mt-4 flex flex-wrap items-center gap-3">
                <span class="text-sm text-muted">{{ __('notices.speed_slow') }}</span>
                <input type="range" name="speed" min="{{ $slowest }}" max="{{ $fastest }}" step="1" x-model.number="speed" value="{{ (int) old('speed', $tickerSpeed) }}"
                       class="flex-1 min-w-32 h-9 accent-[var(--brand)]" aria-label="{{ __('notices.speed') }}">
                <span class="text-sm text-muted">{{ __('notices.speed_fast') }}</span>
                <x-ui.button type="submit" size="sm">{{ __('notices.speed_save') }}</x-ui.button>
            </div>
            @error('speed')<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror
        </form>
    </x-ui.card>

    @if ($notices->isEmpty())
        <x-ui.card><x-ui.empty :title="__('notices.none')" /></x-ui.card>
    @else
        <div class="space-y-2">
            @foreach ($notices as $notice)
                @php [$statusKey, $tone] = $statusOf($notice); @endphp
                <x-ui.card class="!p-4">
                    <div class="flex items-center justify-between gap-3 mb-3">
                        <x-ui.badge :color="$tone">{{ __('notices.'.$statusKey) }}</x-ui.badge>
                        <div class="flex items-center gap-1.5">
                            <form method="POST" action="{{ route('admin.notices.toggle', $notice) }}">@csrf @method('PUT')
                                <x-ui.button type="submit" variant="secondary" size="sm">{{ $notice->is_active ? __('notices.deactivate') : __('notices.activate') }}</x-ui.button>
                            </form>
                            <form method="POST" action="{{ route('admin.notices.destroy', $notice) }}" data-confirm="{{ __('notices.delete_confirm') }}">
                                @csrf @method('DELETE')
                                <x-ui.button type="submit" variant="danger-outline" size="sm">{{ __('notices.delete') }}</x-ui.button>
                            </form>
                        </div>
                    </div>
                    <h2 class="font-bold text-ink">{{ $notice->title ?: \Illuminate\Support\Str::limit($notice->body, 90) }}</h2>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        <x-ui.badge color="neutral">{{ __('notices.tone_'.$notice->tone) }}</x-ui.badge>
                        @if ($notice->show_card)<x-ui.badge color="brand">{{ __('notices.shows_card') }}</x-ui.badge>@endif
                        @if ($notice->show_ticker)<x-ui.badge color="brand">{{ __('notices.shows_ticker') }}</x-ui.badge>@endif
                        <x-ui.badge color="neutral">{{ __('notices.audience_'.$notice->audience) }}</x-ui.badge>
                    </div>
                    <details class="mt-3 group">
                        <summary class="cursor-pointer py-1 text-sm font-semibold text-brand hover:underline underline-offset-4">{{ __('ui.edit') }}</summary>
                        <form method="POST" action="{{ route('admin.notices.update', $notice) }}" class="space-y-3 mt-3">
                            @csrf @method('PUT')
                            @include('admin.notices._fields', ['n' => $notice])
                            <div class="flex justify-end">
                                <x-ui.button type="submit" variant="secondary" size="sm">{{ __('notices.save') }}</x-ui.button>
                            </div>
                        </form>
                    </details>
                </x-ui.card>
            @endforeach
        </div>
        <div class="mt-4">{{ $notices->links('components.pagination-admin') }}</div>
    @endif
</x-layout.admin>
