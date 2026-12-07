{{-- Admin lists: page links plus "rows per page" (App\Support\PerPage — the choice is remembered per staff
     member). Shown whenever the list is longer than the smallest choice, even if it now fits on one page,
     so a larger choice can always be switched back. --}}
@php
    $options = \App\Support\PerPage::OPTIONS;
    $showSize = $paginator->total() > min($options);
@endphp
@if ($paginator->hasPages() || $showSize)
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3 text-xs text-muted">
            <span class="tabular-nums">{{ bn($paginator->firstItem() ?? 0) }}–{{ bn($paginator->lastItem() ?? 0) }} / {{ bn($paginator->total()) }}</span>
            @if ($showSize)
                <label class="flex items-center gap-1.5">
                    <span>{{ __('ui.per_page') }}</span>
                    <select onchange="window.location = this.value" aria-label="{{ __('ui.per_page') }}"
                            class="rounded-full bg-surface-raised border border-line ps-3 py-1 text-sm text-ink outline-none focus:border-brand">
                        @foreach ($options as $n)
                            <option value="{{ request()->fullUrlWithQuery(['per_page' => $n, 'page' => null]) }}" @selected($paginator->perPage() === $n)>{{ bn($n) }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
        </div>
        @if ($paginator->hasPages())
            <nav role="navigation" aria-label="pagination" class="flex items-center gap-1">
                @if ($paginator->onFirstPage())
                    <span class="px-3 py-2 rounded-lg text-sm text-muted/50 border border-line cursor-default">{{ __('ui.previous') }}</span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="px-3 py-2 rounded-lg text-sm text-ink border border-line hover:border-brand hover:text-brand transition-colors">{{ __('ui.previous') }}</a>
                @endif

                <span class="px-3 py-2 text-sm text-muted tabular-nums">{{ bn($paginator->currentPage()) }} / {{ bn($paginator->lastPage()) }}</span>

                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="px-3 py-2 rounded-lg text-sm text-ink border border-line hover:border-brand hover:text-brand transition-colors">{{ __('ui.next') }}</a>
                @else
                    <span class="px-3 py-2 rounded-lg text-sm text-muted/50 border border-line cursor-default">{{ __('ui.next') }}</span>
                @endif
            </nav>
        @endif
    </div>
@endif
