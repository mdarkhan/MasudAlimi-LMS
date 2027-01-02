<x-layout.student :title="__('live.heading')" :heading="__('live.heading')">
    <x-ui.on-time name="live-list" :watch="$classes" :every="$classes->contains->isAwaited() ? 60 : null">
    @if ($classes->isEmpty())
        <x-ui.card><x-ui.empty :title="__('live.student_none')" /></x-ui.card>
    @else
        <ul class="space-y-3">
            @foreach ($classes as $class)
                <li>@include('live._card')</li>
            @endforeach
        </ul>
    @endif

    @if ($recordings->isNotEmpty())
        <h2 class="mb-3 mt-8 font-bold text-ink">{{ __('live.recordings') }}</h2>
        <x-ui.card :padded="false">
            <ul class="divide-y divide-line">
                @foreach ($recordings as $class)
                    <li><a href="{{ route('student.live.show', $class) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-brand-tint/40">
                        <x-ui.icon name="video" class="w-5 h-5 shrink-0 text-brand" />
                        <span class="min-w-0 flex-1"><span class="block font-semibold text-ink">{{ $class->title }}</span>
                            <span class="block text-xs text-muted">{{ $class->audienceLabel() }} · {{ date_label($class->starts_at) }}</span></span>
                        <x-ui.icon name="chevron" class="w-4 h-4 shrink-0 text-muted" />
                    </a></li>
                @endforeach
            </ul>
        </x-ui.card>
    @endif
    </x-ui.on-time>
</x-layout.student>
