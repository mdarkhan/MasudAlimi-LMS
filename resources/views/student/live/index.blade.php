<x-layout.student :title="__('live.heading')" :heading="__('live.heading')">
    @if ($classes->isEmpty())
        <x-ui.card><x-ui.empty :title="__('live.student_none')" /></x-ui.card>
    @else
        <ul class="space-y-3">
            @foreach ($classes as $class)
                @php $open = $class->isOpen(); @endphp
                <li>
                    <x-ui.card @class(['!p-4 sm:!p-5', 'ring-2 ring-brand/40' => $open])>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
                            <div class="min-w-0 flex-1 basis-60">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @include('live._state')
                                    <x-ui.badge color="neutral">{{ $class->audienceLabel() }}</x-ui.badge>
                                </div>
                                <p class="mt-2 font-bold text-ink"><a href="{{ route('student.live.show', $class) }}" class="hover:text-brand">{{ $class->title }}</a></p>
                                <p class="mt-1 text-sm text-muted">{{ dt_label($class->starts_at) }} · {{ $class->durationLabel() }}</p>
                            </div>
                            @if ($open && $class->url && ! $class->isAudio() && ! $class->youtubeId())
                                <x-ui.button :href="route('student.live.join', $class)" data-track="live_class_join" data-track-params='{"method":"link"}' target="_blank" rel="noopener noreferrer">{{ __('live.join') }}</x-ui.button>
                            @else
                                <x-ui.button :href="route('student.live.show', $class)" :variant="$open ? 'primary' : 'secondary'">{{ $open && $class->canJoin() ? ($class->isAudio() ? __('live.listen') : __('live.watch')) : __('live.details') }}</x-ui.button>
                            @endif
                        </div>
                    </x-ui.card>
                </li>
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
</x-layout.student>
