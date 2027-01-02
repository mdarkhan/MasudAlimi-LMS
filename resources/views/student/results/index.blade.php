@php
    $fmtTime = fn ($seconds) => duration_label($seconds === null ? null : (int) $seconds);
    $statusLabel = fn ($status) => $status === \App\Models\QuizAttempt::STATUS_EXPIRED
        ? __('results.status_expired') : __('results.status_submitted');
    $statusTone = fn ($status) => $status === \App\Models\QuizAttempt::STATUS_EXPIRED ? 'warning' : 'success';
    $anything = collect($groups)->flatten(1)->isNotEmpty();
    // The folder with the newest result is open, the others wait for a press (owner 2027-01-02).
    $only = $folds['released']->count() + $folds['legacy']->count() === 1;
@endphp

<x-layout.student :title="__('results.heading')" :heading="__('results.heading')">

    @php $waiting = collect([...$groups['expired'], ...$groups['pending']])->pluck('quiz'); @endphp
    <x-ui.on-time name="results" :watch="$waiting" :every="$waiting->isNotEmpty() ? 60 : null">
    {{-- Overall standing strip --}}
    @if ($overall)
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-6">
            <x-ui.card class="text-center">
                <p class="text-xs text-muted">{{ __('results.overall_rank') }}</p>
                <p class="text-2xl font-black text-brand tabular-nums mt-1">{{ bn($overall['rank']) }}</p>
            </x-ui.card>
            <x-ui.card class="text-center">
                <p class="text-xs text-muted">{{ __('results.exams_counted') }}</p>
                <p class="text-2xl font-black text-ink tabular-nums mt-1">{{ bn($overall['exams_counted']) }}</p>
            </x-ui.card>
            <x-ui.card class="text-center">
                <p class="text-xs text-muted">{{ __('results.total_obtained') }}</p>
                <p class="text-2xl font-black text-ink tabular-nums mt-1">{{ bn($overall['obtained']) }}<span class="text-sm text-muted font-normal"> / {{ bn($overall['possible']) }}</span></p>
            </x-ui.card>
            <x-ui.card class="text-center">
                <p class="text-xs text-muted">{{ __('results.overall_percentage') }}</p>
                <p class="text-2xl font-black text-ink tabular-nums mt-1">{{ bn(number_format($overall['percentage'], 2)) }}%</p>
            </x-ui.card>
        </div>
    @endif

    @unless ($anything)
        <x-ui.card><x-ui.empty :title="__('results.none_yet')">{{ __('results.none_hint') }}</x-ui.empty></x-ui.card>
    @endunless

    {{-- Released --}}
    @if (! empty($groups['released']))
        <section class="mb-8">
            <h2 class="text-sm font-bold uppercase tracking-wider text-muted mb-3">{{ __('results.group_released') }}</h2>
            @foreach ($folds['released'] as $fold)
                <x-course.fold level="h3" name="released-" :course="$fold['course']" :note="__('results.fold_count', ['n' => bn($fold['items']->count())])"
                               :open="$only || $fold['items']->contains(fn ($row) => $row['attempt']->is($newest))">
                    @include('student.results._released', ['rows' => $fold['items']])
                </x-course.fold>
            @endforeach
        </section>
    @endif

    {{-- Expired, awaiting release --}}
    @foreach (['expired' => __('results.group_expired'), 'pending' => __('results.group_pending')] as $key => $title)
        @if (! empty($groups[$key]))
            <section class="mb-8">
                <h2 class="text-sm font-bold uppercase tracking-wider text-muted mb-3">{{ $title }}</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($groups[$key] as $row)
                        <x-ui.card>
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-semibold text-ink">{{ $row['quiz']->title }}</div>
                                    @if ($row['quiz']->course)<div class="text-xs text-muted">{{ $row['quiz']->course->title }}</div>@endif
                                </div>
                                <x-ui.badge :color="$statusTone($row['attempt']->status)">{{ $statusLabel($row['attempt']->status) }}</x-ui.badge>
                            </div>
                            <p class="text-xs text-muted mt-2 tabular-nums">{{ dt_label($row['attempt']->submitted_at) }}</p>
                            <p class="text-sm text-muted mt-2">{{ $row['quiz']->resultsDueAt() ? __('exams.result_due', ['date' => dt_label($row['quiz']->resultsDueAt())]) : __('results.pending_note') }}</p>
                        </x-ui.card>
                    @endforeach
                </div>
            </section>
        @endif
    @endforeach

    {{-- Legacy records --}}
    @if (! empty($groups['legacy']))
        <section class="mb-8">
            <h2 class="text-sm font-bold uppercase tracking-wider text-muted mb-3">{{ __('results.group_legacy') }}</h2>
            @foreach ($folds['legacy'] as $fold)
                <x-course.fold level="h3" name="legacy-" :course="$fold['course']" :note="__('results.fold_count', ['n' => bn($fold['items']->count())])"
                               :open="$only || $fold['items']->contains(fn ($row) => $row['attempt']->is($newest))">
                    @include('student.results._legacy', ['rows' => $fold['items']])
                </x-course.fold>
            @endforeach
        </section>
    @endif
    </x-ui.on-time>
</x-layout.student>
