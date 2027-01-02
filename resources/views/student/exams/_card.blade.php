{{-- One exam on the student's list. $card comes from ExamController::card(). --}}
@php
    $quiz = $card['quiz'];
    $key = $card['group'];
    [$title, $tone] = $sections[$key];
@endphp
<x-ui.card class="flex flex-col">
    {{-- Name on the left, the figures stacked on the right. --}}
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <x-ui.badge :color="$tone">{{ $title }}</x-ui.badge>
            <h3 class="mt-1.5 font-bold text-ink">{{ $quiz->title }}</h3>
            @if ($quiz->course && ! ($inFold ?? false))<p class="text-xs text-muted mt-0.5">{{ $quiz->course->title }}</p>@endif
        </div>
        <ul class="shrink-0 space-y-1.5 text-sm text-muted whitespace-nowrap tabular-nums">
            <li class="flex items-center gap-1.5"><x-ui.icon name="results" class="w-4 h-4" /> {{ __('exams.marks', ['count' => bn($quiz->total_marks)]) }}</li>
            @if ($card['cost'] > 0)<li class="flex items-center gap-1.5"><x-ui.icon name="points" class="w-4 h-4" /> {{ __('exams.points', ['count' => bn($card['cost'])]) }}</li>@endif
            @if ($quiz->duration_seconds)<li class="flex items-center gap-1.5"><x-ui.icon name="clock" class="w-4 h-4" /> {{ __('exams.minutes', ['count' => bn(intdiv($quiz->duration_seconds, 60))]) }}</li>@endif
        </ul>
    </div>
    @if ($quiz->starts_at)
        <p class="mt-2 flex items-center gap-1.5 text-sm text-muted"><x-ui.icon name="calendar" class="w-4 h-4 shrink-0" /> {{ dt_label($quiz->starts_at) }}</p>
    @endif

    {{-- A past exam not sat: its state and the practice button share one row. --}}
    @php $oneRow = $key === 'previous'; @endphp
    <div class="mt-auto"><div @class(['mt-3 pt-3 border-t border-line text-sm', 'flex flex-wrap items-center justify-between gap-2' => $oneRow])>
        @if ($card['completed'])
            <div class="flex items-center justify-between gap-2">
                @if ($card['results_pending'])
                    <span class="text-muted">{{ $quiz->resultsDueAt() ? __('exams.result_due', ['date' => dt_label($quiz->resultsDueAt())]) : __('exams.results_pending') }}</span>
                @else
                    <span class="font-semibold text-brand">{{ __('exams.obtained', ['score' => bn($card['score']), 'total' => bn($quiz->total_marks)]) }}</span>
                @endif
                <x-ui.button :href="route('student.attempts.result', $card['attempt_id'])" variant="secondary" size="sm">{{ __('exams.view_result') }}</x-ui.button>
            </div>
        @elseif ($card['resume'])
            <x-ui.button :href="route('student.attempts.show', $card['attempt_id'])" size="sm" class="w-full">
                <x-ui.icon name="exam" class="w-4 h-4" /> {{ __('exams.resume') }}
            </x-ui.button>
        @elseif ($card['locked'] && in_array($key, ['open', 'upcoming'], true))
            <x-ui.button :href="route('student.courses.index', ['enroll' => $quiz->course_id])" variant="secondary" size="sm" class="w-full">
                <x-ui.icon name="lock" class="w-4 h-4" /> {{ __('enrollment.apply_to_sit') }}
            </x-ui.button>
        @elseif ($card['startable'])
            @if ($card['enough_points'])
                <form method="POST" action="{{ route('student.exams.start', $quiz) }}">
                    @csrf
                    <x-ui.button type="submit" size="sm" class="w-full">
                        <x-ui.icon name="exam" class="w-4 h-4" /> {{ __('exams.start') }}
                    </x-ui.button>
                    @if ($card['cost'] > 0)<p class="text-xs text-muted text-center mt-1.5">{{ __('exams.start_cost_note', ['count' => bn($card['cost'])]) }}</p>@endif
                </form>
            @else
                <span class="text-danger">{{ __('exams.insufficient_points') }}</span>
            @endif
        @elseif ($key === 'open' && ! $card['has_questions'])
            <span class="text-muted">{{ __('exams.no_questions') }}</span>
        @elseif ($key === 'upcoming')
            <p x-data="liveCountdown(@js($quiz->clock()))" class="flex items-center gap-1.5 font-semibold text-brand-strong tabular-nums"><x-ui.icon name="clock" class="w-4 h-4 shrink-0" />
                <span x-text="left > 0 ? @js(__('live.starts_in_short')).replace(':t', short()) : @js(__('exams.opening_now'))">{{ __('exams.awaiting_start') }}</span></p>
        @else
            <span class="text-muted">{{ $card['state'] === 'archived' ? __('exams.archived') : __('exams.finished') }}</span>
        @endif
        {{-- Past exam whose key is already safe to show (Quiz::practiceAvailableAt); a practice
             left half-way is continued, because starting again would discard it. --}}
        @if ($card['practice_attempt_id'])
            <x-ui.button :href="route('student.practice.show', $card['practice_attempt_id'])" variant="subtle" size="sm" :class="$oneRow ? '' : 'w-full mt-3'">
                <x-ui.icon name="practice" class="w-4 h-4" /> {{ __('exams.practice_resume') }}
            </x-ui.button>
        @elseif ($card['practice_available'])
            <form method="POST" action="{{ route('student.practice.start', $quiz) }}" @class(['mt-3' => ! $oneRow])>
                @csrf
                <x-ui.button type="submit" variant="subtle" size="sm" :class="$oneRow ? '' : 'w-full'">
                    <x-ui.icon name="practice" class="w-4 h-4" /> {{ __('exams.practice_go') }}
                </x-ui.button>
            </form>
        @endif
    </div></div>
</x-ui.card>
