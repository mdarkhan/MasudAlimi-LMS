{{-- Class cards: $rows = the lessons shown --}}
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    @foreach ($rows as $lesson)
        <a href="{{ route('student.courses.show', $lesson->slug) }}"
           class="group bg-card border border-line rounded-(--radius-card) shadow-(--shadow-soft) p-5 hover:border-brand/40 hover:-translate-y-0.5 transition-all">
            <div class="flex items-center justify-between mb-3">
                <div class="flex items-center gap-1.5 min-w-0">
                    @unless ($inFold ?? false)<x-ui.badge color="neutral">{{ $lesson->course->title }}</x-ui.badge>@endunless
                    @if ($live = $lesson->activeLive())
                        @include('live._state', ['class' => $live])
                    @elseif ($lesson->video_url)
                        <x-ui.badge color="brand"><x-ui.icon name="video" class="w-3 h-3" /></x-ui.badge>
                    @endif
                </div>
                <span class="text-xs text-muted flex items-center gap-1 shrink-0">
                    @if ($progressOn && $doneIds->has($lesson->id))
                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300 px-2 py-0.5 font-semibold" title="{{ __('lessons.done') }}"><x-ui.icon name="check" class="w-3 h-3" />{{ __('lessons.done') }}</span>
                    @elseif ($lesson->duration_label)
                        <x-ui.icon name="clock" class="w-3.5 h-3.5" />{{ $lesson->duration_label }}
                    @endif
                </span>
            </div>
            <h3 class="font-bold text-ink group-hover:text-brand transition-colors">{{ $lesson->title }}</h3>
            @if ($lesson->description)<p class="mt-1.5 text-sm text-muted line-clamp-2">{{ $lesson->description }}</p>@endif
            @if ($lesson->date_label)<p class="mt-3 text-xs text-muted flex items-center gap-1"><x-ui.icon name="calendar" class="w-3.5 h-3.5" />{{ $lesson->date_label }}</p>@endif
        </a>
    @endforeach
</div>
