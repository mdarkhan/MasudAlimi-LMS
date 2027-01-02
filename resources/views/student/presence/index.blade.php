{{-- The student's courses where হাজিরা is on, each with its own count (owner 2027-01-01). --}}
<x-layout.student :title="__('presence.my_title')" :heading="__('presence.my_title')">
    @if ($courses->isEmpty())
        <x-ui.card><x-ui.empty icon="checklist" :title="__('presence.index_empty')" /></x-ui.card>
    @else
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($courses as ['course' => $course, 'row' => $row])
                <a href="{{ route('student.presence.show', $course->slug) }}" class="group rounded-2xl border border-line bg-card p-5 transition-colors hover:border-brand/50 focus-visible:outline-2 focus-visible:outline-brand">
                    <p class="font-bold text-ink">{{ $course->title }}</p>
                    <p class="mt-3 text-3xl font-black tabular-nums text-ink">{{ $row['percent'] === null ? '–' : bn($row['percent']).'%' }}</p>
                    <p class="mt-1 text-sm text-muted">{{ __('presence.summary', ['present' => bn($row['present']), 'absent' => bn($row['absent'])]) }}</p>
                    @if ($row['pending'] > 0)<p class="mt-1 text-sm font-semibold text-amber-700 dark:text-amber-400">{{ __('presence.pending_count', ['n' => bn($row['pending'])]) }}</p>@endif
                </a>
            @endforeach
        </div>
    @endif
</x-layout.student>
