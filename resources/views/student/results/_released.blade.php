{{-- $rows of one course (ResultController::index) --}}
{{-- Mobile: the table's 8 columns don't fit below sm without hiding the
     score/percentage/rank behind a scroll a student might never discover,
     so it becomes a stacked card list instead — same data, no scrolling. --}}
<div class="sm:hidden space-y-3">
    @foreach ($rows as $row)
        <x-ui.card>
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="font-semibold text-ink">{{ $row['quiz']->title }}</p>
                </div>
                <x-ui.badge :color="$statusTone($row['attempt']->status)" class="shrink-0">{{ $statusLabel($row['attempt']->status) }}</x-ui.badge>
            </div>
            <div class="mt-3 grid grid-cols-2 gap-y-3 text-sm">
                <div>
                    <p class="text-xs text-muted">{{ __('results.col_score') }}</p>
                    <p class="font-semibold text-ink tabular-nums">{{ bn($row['attempt']->final_score) }} / {{ bn($row['attempt']->total_marks_snapshot) }}</p>
                </div>
                <div>
                    <p class="text-xs text-muted">{{ __('results.col_percentage') }}</p>
                    <p class="tabular-nums">{{ bn(number_format($row['percentage'], 2)) }}%</p>
                </div>
                <div>
                    <p class="text-xs text-muted">{{ __('results.col_time') }}</p>
                    <p class="tabular-nums">{{ $fmtTime($row['attempt']->time_taken_seconds) }}</p>
                </div>
                <div>
                    <p class="text-xs text-muted">{{ __('results.col_rank') }}</p>
                    <p class="tabular-nums">{{ $row['rank'] ? bn($row['rank']) : '—' }}</p>
                </div>
            </div>
            <p class="text-xs text-muted mt-3 tabular-nums">{{ dt_label($row['attempt']->submitted_at) }}</p>
            @if ($row['reviewable'])
                <x-ui.button :href="route('student.results.show', $row['attempt'])" variant="secondary" size="sm" class="w-full mt-3">{{ __('results.view_answer_sheet') }}</x-ui.button>
            @else
                <p class="text-xs text-muted mt-3">{{ __('results.legacy_no_answers') }}</p>
            @endif
        </x-ui.card>
    @endforeach
</div>

<div class="hidden sm:block overflow-x-auto rounded-2xl border border-line">
    <table class="w-full text-sm" data-sortable data-sort-hint="{{ __('ui.sort_hint') }}">
        <thead class="bg-surface-raised text-muted">
            <tr class="text-start">
                <th scope="col" class="px-4 py-2.5 text-center font-semibold" data-sort="text">{{ __('results.col_quiz') }}</th>
                <th scope="col" class="px-4 py-2.5 text-center font-semibold" data-sort="num" data-sort-first="desc">{{ __('results.col_date') }}</th>
                <th scope="col" class="px-4 py-2.5 text-center font-semibold">{{ __('results.col_status') }}</th>
                <th scope="col" class="px-4 py-2.5 text-center font-semibold" data-sort="num" data-sort-first="desc">{{ __('results.col_score') }}</th>
                <th scope="col" class="px-4 py-2.5 text-center font-semibold">{{ __('results.col_percentage') }}</th>
                <th scope="col" class="px-4 py-2.5 text-center font-semibold">{{ __('results.col_time') }}</th>
                <th scope="col" class="px-4 py-2.5 text-center font-semibold" data-sort="num">{{ __('results.col_rank') }}</th>
                <th scope="col" class="px-4 py-2.5 print:hidden"><span class="sr-only">{{ __('results.view_answer_sheet') }}</span></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-line">
            @foreach ($rows as $row)
                <tr class="hover:bg-surface-raised/50">
                    <td class="px-4 py-3 text-center">
                        <div class="font-semibold text-ink">{{ $row['quiz']->title }}</div>
                    </td>
                    <td class="px-4 py-3 text-center text-muted tabular-nums whitespace-nowrap" data-sort-value="{{ $row['attempt']->submitted_at?->getTimestamp() }}">{{ dt_label($row['attempt']->submitted_at) }}</td>
                    <td class="px-4 py-3 text-center"><x-ui.badge :color="$statusTone($row['attempt']->status)">{{ $statusLabel($row['attempt']->status) }}</x-ui.badge></td>
                    <td class="px-4 py-3 text-center font-semibold text-ink tabular-nums whitespace-nowrap" data-sort-value="{{ $row['attempt']->final_score }}">{{ bn($row['attempt']->final_score) }} / {{ bn($row['attempt']->total_marks_snapshot) }}</td>
                    <td class="px-4 py-3 text-center tabular-nums">{{ bn(number_format($row['percentage'], 2)) }}%</td>
                    <td class="px-4 py-3 text-center text-muted tabular-nums whitespace-nowrap" data-sort-value="{{ $row['attempt']->time_taken_seconds }}">{{ $fmtTime($row['attempt']->time_taken_seconds) }}</td>
                    <td class="px-4 py-3 text-center tabular-nums">{{ $row['rank'] ? bn($row['rank']) : '—' }}</td>
                    <td class="px-4 py-3 text-center print:hidden">
                        @if ($row['reviewable'])
                            <x-ui.button :href="route('student.results.show', $row['attempt'])" variant="secondary" size="sm">{{ __('results.view_answer_sheet') }}</x-ui.button>
                        @else
                            <span class="text-xs text-muted">{{ __('results.legacy_no_answers') }}</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
