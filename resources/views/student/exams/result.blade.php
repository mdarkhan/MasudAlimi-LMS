{{-- Right after an exam (owner 2026-12-30): a coloured head with the score, or the countdown to the results while they are
     still waiting; below it the facts as two equal tiles. The score never reaches the page before it is released. --}}
@php
    $statusLabel = match ($attempt->status) {
        \App\Models\QuizAttempt::STATUS_SUBMITTED => __('exams.result_status_submitted'),
        \App\Models\QuizAttempt::STATUS_EXPIRED => __('exams.result_status_expired'),
        \App\Models\QuizAttempt::STATUS_VOIDED => __('exams.result_status_voided'),
        default => $attempt->status,
    };
    $expired = $attempt->status === \App\Models\QuizAttempt::STATUS_EXPIRED;
    $total = (int) $attempt->total_marks_snapshot;
    $percentage = $released && $total > 0 ? max(0, min(100, $attempt->final_score / $total * 100)) : 0;
    $due = $released ? null : $quiz->resultsDueAt();
    $facts = array_filter([
        $attempt->submitted_at ? ['calendar', __('exams.result_submitted_at'), dt_label($attempt->submitted_at), 'bg-lapis-tint', 'bg-lapis'] : null,
        $attempt->time_taken_seconds !== null ? ['clock', __('exams.result_time_taken'), duration_label((int) $attempt->time_taken_seconds), 'bg-brand-tint', 'bg-brand'] : null,
    ]);
@endphp

<x-layout.student :title="__('exams.result_heading')" :heading="__('exams.result_heading')">
    <x-ui.on-time name="result" :at="$due" :every="$released ? null : 30" class="max-w-2xl mx-auto">
        <x-ui.card :padded="false" class="overflow-hidden text-center">
            <div class="relative overflow-hidden bg-gradient-to-br from-panel to-panel-2 px-5 py-7 sm:px-8 text-white">
                <div class="absolute inset-0 geo-accent opacity-60" aria-hidden="true"></div>
                <div class="relative">
                    <h2 class="text-xl font-black leading-snug">{{ $quiz->title }}</h2>
                    @if ($quiz->course)<p class="mt-1 text-sm text-white/80">{{ $quiz->course->title }}</p>@endif
                    <p class="mt-3 inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-semibold {{ $expired ? 'bg-amber-300 text-amber-950' : 'bg-white/15 ring-1 ring-white/25' }}">
                        <x-ui.icon :name="$expired ? 'clock' : 'check'" class="w-4 h-4" /> {{ $statusLabel }}
                    </p>

                    @if ($released)
                        <div class="relative mx-auto mt-6 size-44">
                            <svg viewBox="0 0 120 120" class="size-full -rotate-90" aria-hidden="true">
                                <circle cx="60" cy="60" r="53" fill="none" stroke="currentColor" stroke-width="8" class="text-white/20" />
                                @if ($percentage > 0)
                                    <circle cx="60" cy="60" r="53" fill="none" stroke="currentColor" stroke-width="8" stroke-linecap="round" pathLength="100"
                                            stroke-dasharray="{{ round($percentage, 2) }} 100" class="text-amber-300" />
                                @endif
                            </svg>
                            <div class="absolute inset-0 flex flex-col items-center justify-center">
                                <p class="text-3xl font-black leading-tight tabular-nums">{{ __('exams.result_score', ['score' => bn($attempt->final_score), 'total' => bn($total)]) }}</p>
                                <p class="mt-1 text-sm font-semibold text-white/85 tabular-nums">{{ bn(round($percentage)) }}%</p>
                            </div>
                        </div>
                    @else
                        <p class="mt-5 text-lg font-bold">{{ __('exams.result_pending_title') }}</p>
                        @if ($due)
                            <div class="mx-auto max-w-sm">
                                @include('public.courses._countdown', ['until' => $due, 'label' => __('exams.result_due', ['date' => dt_label($due)])])
                            </div>
                        @endif
                    @endif
                </div>
            </div>

            <div class="p-5 sm:p-6">
                @if ($facts)
                    <dl class="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2">
                        @foreach ($facts as [$icon, $label, $value, $tint, $disc])
                            <div class="{{ $tint }} flex items-center gap-3 rounded-2xl p-4 text-start min-[420px]:flex-col min-[420px]:gap-2 min-[420px]:text-center {{ $loop->count === 1 ? 'min-[420px]:col-span-2' : '' }}">
                                <span class="{{ $disc }} grid size-10 shrink-0 place-items-center rounded-full text-card" aria-hidden="true"><x-ui.icon :name="$icon" class="w-5 h-5" /></span>
                                <div class="min-w-0">
                                    <dt class="text-sm text-muted">{{ $label }}</dt>
                                    <dd class="font-bold text-ink tabular-nums">{{ $value }}</dd>
                                </div>
                            </div>
                        @endforeach
                    </dl>
                @endif

                @if ($expired)
                    <p class="mt-3 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:bg-amber-400/10 dark:text-amber-200">{{ __('exams.result_expired_note') }}</p>
                @endif

                <div class="mt-5 flex flex-col-reverse gap-3 min-[420px]:flex-row min-[420px]:justify-center">
                    <x-ui.button :href="route('student.exams.index')" variant="secondary" class="btn-outline">{{ __('exams.result_back') }}</x-ui.button>
                    @if ($released && $attempt->answer_details_available)
                        <x-ui.button :href="route('student.results.show', $attempt)">{{ __('results.view_answer_sheet') }}</x-ui.button>
                    @endif
                </div>
            </div>
        </x-ui.card>
    </x-ui.on-time>
</x-layout.student>
