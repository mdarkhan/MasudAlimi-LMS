@php
    $sections = [
        'open' => [__('exams.group_open'), 'success'],
        'upcoming' => [__('exams.group_upcoming'), 'info'],
        'completed' => [__('exams.group_completed'), 'neutral'],
        'previous' => [__('exams.group_previous'), 'warning'],
    ];
@endphp
<x-layout.student :title="__('exams.heading')" :heading="__('exams.heading')">
    <div class="mb-6 flex flex-col lg:flex-row lg:items-center gap-3">
        <div class="inline-flex items-center gap-3 self-start rounded-2xl border border-brand/30 bg-brand-tint/40 pl-3 pr-5 py-2.5">
            <span class="w-9 h-9 rounded-full bg-brand text-brand-ink grid place-items-center"><x-ui.icon name="points" class="w-5 h-5" /></span>
            <span class="text-sm font-semibold text-muted">{{ __('exams.your_points') }}</span>
            <span class="text-2xl font-black text-brand tabular-nums leading-none">{{ bn($user->points_balance) }}</span>
        </div>

        {{-- Search by name (Bengali or Latin digits both work) and narrow to one course; the course picker
             applies as soon as it changes. Plain GET, so a search is a shareable, back-button-friendly URL. --}}
        <form method="GET" action="{{ route('student.exams.index') }}" role="search" class="flex flex-col sm:flex-row gap-2 lg:ml-auto lg:w-[34rem]">
            <label class="relative flex-1">
                <span class="sr-only">{{ __('exams.search_label') }}</span>
                <x-ui.icon name="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-muted pointer-events-none" />
                <input type="search" enterkeyhint="search" name="q" value="{{ $search }}" placeholder="{{ __('exams.search_placeholder') }}"
                       class="w-full rounded-xl bg-card border border-line pl-10 pr-3 py-2.5 text-base sm:text-sm text-ink placeholder-muted outline-none focus:border-brand focus:ring-4 focus:ring-brand/10">
            </label>
            @if ($courses->isNotEmpty())
                <select name="course" onchange="this.form.submit()" aria-label="{{ __('exams.search_course') }}"
                        class="sm:w-48 rounded-xl bg-card border border-line px-3 py-2.5 text-base sm:text-sm text-ink outline-none focus:border-brand">
                    <option value="">{{ __('exams.search_all_courses') }}</option>
                    @foreach ($courses as $c)
                        <option value="{{ $c->id }}" @selected((string) $courseId === (string) $c->id)>{{ $c->title }}</option>
                    @endforeach
                </select>
            @endif
            <x-ui.button type="submit" class="shrink-0"><x-ui.icon name="search" class="w-4 h-4" /> {{ __('exams.search_button') }}</x-ui.button>
        </form>
    </div>

    @if ($filtered)
        <div class="mb-5 flex flex-wrap items-center gap-2 text-sm text-muted">
            <span>{{ __('exams.search_showing', ['count' => bn(collect($groups)->flatten(1)->count())]) }}</span>
            <a href="{{ route('student.exams.index') }}" class="tap font-semibold text-brand hover:underline">{{ __('exams.search_clear') }}</a>
        </div>
    @endif

    @php $cards = collect($groups)->flatten(1); @endphp
    <x-ui.on-time name="exams" :watch="$cards->pluck('quiz')" :every="$cards->contains('results_pending', true) ? 60 : null">
    @php $anything = collect($groups)->flatten(1)->isNotEmpty(); @endphp
    @unless ($anything)
        @if ($filtered)
            <x-ui.card><x-ui.empty :title="__('exams.search_none')">{{ __('exams.search_none_hint') }}</x-ui.empty></x-ui.card>
        @else
            <x-ui.card><x-ui.empty :title="__('exams.none_yet')">{{ __('exams.none_yet_hint') }}</x-ui.empty></x-ui.card>
        @endif
    @endunless

    @foreach ($sections as $key => [$title, $tone])
        @if (! empty($groups[$key]))
            <section class="mb-8">
                <h2 class="text-sm font-bold uppercase tracking-wider text-muted mb-3">{{ $title }}</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($groups[$key] as $card)
                        @php $quiz = $card['quiz']; @endphp
                        <x-ui.card class="flex flex-col">
                            {{-- Name on the left, the figures stacked on the right. --}}
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <x-ui.badge :color="$tone">{{ $title }}</x-ui.badge>
                                    <h3 class="mt-1.5 font-bold text-ink">{{ $quiz->title }}</h3>
                                    @if ($quiz->course)<p class="text-xs text-muted mt-0.5">{{ $quiz->course->title }}</p>@endif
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
                    @endforeach
                </div>
            </section>
        @endif
    @endforeach
    </x-ui.on-time>
</x-layout.student>
