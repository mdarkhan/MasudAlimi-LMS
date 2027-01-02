{{-- $rows of one course (ResultController::index) --}}
<div class="sm:hidden space-y-3">
    @foreach ($rows as $row)
        <x-ui.card>
            <p class="font-semibold text-ink">{{ $row['quiz']->title }}</p>
            <div class="mt-3 grid grid-cols-2 gap-y-3 text-sm">
                <div>
                    <p class="text-xs text-muted">{{ __('results.col_score') }}</p>
                    <p class="font-semibold text-ink tabular-nums">{{ bn($row['attempt']->final_score) }} / {{ bn($row['attempt']->total_marks_snapshot) }}</p>
                </div>
                <div>
                    <p class="text-xs text-muted">{{ __('results.col_percentage') }}</p>
                    <p class="tabular-nums">{{ $row['percentage'] !== null ? bn(number_format($row['percentage'], 2)).'%' : '—' }}</p>
                </div>
                <div>
                    <p class="text-xs text-muted">{{ __('results.col_time') }}</p>
                    <p class="tabular-nums">{{ $fmtTime($row['attempt']->time_taken_seconds) }}</p>
                </div>
                <div>
                    <p class="text-xs text-muted">{{ __('results.col_date') }}</p>
                    <p class="tabular-nums">{{ date_label($row['attempt']->submitted_at) }}</p>
                </div>
            </div>
            {{-- no answer sheet for legacy results, but the result page still offers the share card --}}
            @if ($row['quiz']->resultsReleasedAt(now()))
                <x-ui.button :href="route('student.results.show', $row['attempt'])" variant="secondary" size="sm" class="w-full mt-3"><x-ui.icon name="share" class="w-4 h-4" /> {{ __('results.share_card_link') }}</x-ui.button>
            @endif
        </x-ui.card>
    @endforeach
</div>

<div class="hidden sm:block overflow-x-auto rounded-2xl border border-line">
    <table class="w-full text-sm" data-sortable data-sort-hint="{{ __('ui.sort_hint') }}">
        <thead class="bg-surface-raised text-muted">
            <tr>
                <th scope="col" class="px-4 py-2.5 text-center font-semibold" data-sort="text">{{ __('results.col_quiz') }}</th>
                <th scope="col" class="px-4 py-2.5 text-center font-semibold" data-sort="num" data-sort-first="desc">{{ __('results.col_date') }}</th>
                <th scope="col" class="px-4 py-2.5 text-center font-semibold" data-sort="num" data-sort-first="desc">{{ __('results.col_score') }}</th>
                <th scope="col" class="px-4 py-2.5 text-center font-semibold">{{ __('results.col_percentage') }}</th>
                <th scope="col" class="px-4 py-2.5 text-center font-semibold">{{ __('results.col_time') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-line">
            @foreach ($rows as $row)
                <tr>
                    <td class="px-4 py-3 text-center font-semibold text-ink">
                        {{ $row['quiz']->title }}
                        @if ($row['quiz']->resultsReleasedAt(now()))
                            <a href="{{ route('student.results.show', $row['attempt']) }}" class="mt-0.5 flex items-center justify-center gap-1 text-xs font-semibold text-brand hover:underline"><x-ui.icon name="share" class="w-3.5 h-3.5" /> {{ __('results.share_card_link') }}</a>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-center text-muted tabular-nums whitespace-nowrap" data-sort-value="{{ $row['attempt']->submitted_at?->getTimestamp() }}">{{ date_label($row['attempt']->submitted_at) }}</td>
                    <td class="px-4 py-3 text-center font-semibold text-ink tabular-nums" data-sort-value="{{ $row['attempt']->final_score }}">{{ bn($row['attempt']->final_score) }} / {{ bn($row['attempt']->total_marks_snapshot) }}</td>
                    <td class="px-4 py-3 text-center tabular-nums">{{ $row['percentage'] !== null ? bn(number_format($row['percentage'], 2)).'%' : '—' }}</td>
                    <td class="px-4 py-3 text-center text-muted tabular-nums" data-sort-value="{{ $row['attempt']->time_taken_seconds }}">{{ $fmtTime($row['attempt']->time_taken_seconds) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<p class="text-xs text-muted mt-2">{{ __('results.legacy_no_answers') }}</p>
