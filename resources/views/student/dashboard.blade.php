<x-layout.student :title="__('nav.dashboard')" :heading="__('nav.dashboard')">
    {{-- Welcome: always the first thing on the page (owner 2026-12-08). --}}
    <x-ui.card class="relative overflow-hidden mb-6">
        <div class="absolute inset-0 geo-accent opacity-50" aria-hidden="true"></div>
        <div class="relative flex items-center gap-4 sm:gap-5">
            {{-- Roll number: the number a student logs in with, so it gets the biggest, most recognisable shape. --}}
            <div class="shrink-0 grid place-items-center size-20 sm:size-24 rounded-full bg-gradient-to-br from-brand to-brand-strong text-brand-ink shadow-md ring-4 ring-brand-tint text-center leading-none">
                <div>
                    <span class="block text-xs sm:text-xs font-semibold opacity-90">{{ __('dashboard.roll') }}</span>
                    <span class="block font-black tabular-nums mt-1 {{ mb_strlen((string) $user->roll) > 3 ? 'text-xl sm:text-2xl' : 'text-3xl sm:text-4xl' }}">{{ bn($user->roll) }}</span>
                </div>
            </div>
            <div class="min-w-0">
                <p class="text-sm text-muted">{{ __('dashboard.greeting') }}</p>
                <h2 class="text-2xl font-black text-ink mt-0.5 leading-snug pl-1.5 -ml-1.5">{{ $user->display_name }}</h2>
                @if ($user->guardian_display_name)
                    <p class="text-sm text-muted leading-snug pl-1.5 -ml-1.5">{{ $user->guardian_display_name }}</p>
                @endif
                <div class="mt-2">
                    <x-ui.badge color="success">{{ __('dashboard.active') }}</x-ui.badge>
                </div>
            </div>
        </div>
    </x-ui.card>
    {{-- Just signed up: say hello once, with the roll and the one next step (enrol in a course). --}}
    @if (session('signup_welcome'))
        <div class="mb-6 rounded-(--radius-card) border border-brand/40 bg-brand-tint/50 p-5 flex flex-col sm:flex-row sm:items-center gap-4">
            <div class="w-12 h-12 rounded-2xl bg-brand text-brand-ink grid place-items-center shrink-0"><x-ui.icon name="check" class="w-6 h-6" /></div>
            <div class="flex-1 min-w-0">
                <p class="font-bold text-ink">{{ __('signup.welcome_title') }}</p>
                <p class="text-sm text-muted mt-0.5">{{ __('signup.welcome_body', ['roll' => bn(session('signup_welcome'))]) }}</p>
            </div>
            @if ($user->course_access === \App\Models\User::ACCESS_ENROLLMENT)
                <x-ui.button :href="route('student.courses.index')" class="shrink-0">{{ __('signup.welcome_cta') }}</x-ui.button>
            @endif
        </div>
    @endif

    {{-- Today, right under the welcome (owner 2026-12-23): one focus card (the single next step) + three small facts. Everything here is a link. --}}
    @php
        $focusLabel = $focus ? match ($focus['kind']) {
            'resume' => __('dashboard.resume_heading'),
            'live_open', 'live_upcoming' => $focus['label'],
            'exam_open' => __('dashboard.exam_open_title'),
            'exam_upcoming' => __('dashboard.exam_upcoming_title'),
            'lesson' => $focus['meta'],   // "continue where you left off" / "up next"
        } : null;
        $focusIcon = $focus ? ['resume' => 'clock', 'live_open' => $focus['icon'] ?? '', 'live_upcoming' => $focus['icon'] ?? '', 'exam_open' => 'exam', 'exam_upcoming' => 'calendar', 'lesson' => 'lessons'][$focus['kind']] : null;
        $amolToday = $today['amol'];
        $amolPct = $amolToday['total'] > 0 ? (int) round($amolToday['done'] * 100 / $amolToday['total']) : 0;
        $latest = $today['result'];
        $fullMarks = $latest && $latest->final_score >= $latest->total_marks_snapshot && $latest->total_marks_snapshot > 0;
    @endphp
    <x-ui.on-time name="today" :watch="$watch" :every="$watchEvery">
    <section class="mb-6" aria-labelledby="today-heading">
        <div class="flex items-baseline justify-between gap-3 mb-3">
            <h2 id="today-heading" class="text-lg font-bold text-ink">{{ __('dashboard.today') }}</h2>
            <span class="text-sm text-muted">{{ date_label($today['date']) }}</span>
        </div>

        @if ($focus)
            <a href="{{ $focus['href'] }}"
               class="group relative block overflow-hidden rounded-2xl bg-gradient-to-br from-panel to-panel-2 text-white dark:from-brand dark:to-brand-strong dark:text-brand-ink p-4 sm:p-6 mb-4 shadow-md ring-1 ring-white/10 dark:ring-0">
                <div class="absolute inset-0 geo-accent opacity-20" aria-hidden="true"></div>
                {{-- One row on every screen: on a phone the icon moves beside the label so the button fits on the right. --}}
                <div class="relative flex items-center gap-3 sm:gap-4">
                    <span class="hidden sm:grid shrink-0 place-items-center size-12 rounded-xl bg-white/15 dark:bg-brand-ink/10"><x-ui.icon :name="$focusIcon" class="w-6 h-6" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="flex items-center gap-1.5 text-sm font-semibold opacity-90"><x-ui.icon :name="$focusIcon" class="w-4 h-4 shrink-0 sm:hidden" /> {{ $focusLabel }}</p>
                        <p class="text-lg sm:text-2xl font-black leading-snug mt-0.5">{{ $focus['title'] }}</p>
                        @if ($focus['meta'] && $focus['kind'] !== 'lesson')
                            <p class="text-sm opacity-90 mt-1">{{ $focus['meta'] }}</p>
                        @endif
                        @if ($focus['clock'] ?? null)
                            <p x-data="liveCountdown(@js($focus['clock']))" x-show="left > 0" x-cloak class="text-sm font-bold mt-1 tabular-nums" x-text="@js(__('live.starts_in_short')).replace(':t', short())"></p>
                        @endif
                    </div>
                    <span class="shrink-0 inline-flex items-center justify-center gap-1 sm:gap-1.5 rounded-xl bg-white text-panel text-sm sm:text-base font-bold whitespace-nowrap px-3 sm:px-4 py-2.5 shadow-sm group-hover:shadow-md transition-shadow">
                        {{ $focus['cta'] }} <x-ui.icon name="chevron" class="w-4 h-4" />
                    </span>
                </div>
            </a>
        @endif

        <div class="grid gap-3 sm:grid-cols-3">
            {{-- today's amol --}}
            <a href="{{ route('student.amol.index') }}" class="flex items-center gap-4 rounded-2xl border border-line bg-card p-4 hover:border-brand/40 transition-colors">
                <span class="relative shrink-0 size-14" aria-hidden="true">
                    <svg viewBox="0 0 36 36" class="size-14 -rotate-90">
                        <circle cx="18" cy="18" r="15.5" fill="none" stroke="var(--color-line)" stroke-width="3.5"/>
                        @if ($amolPct > 0)
                            <circle cx="18" cy="18" r="15.5" fill="none" stroke="var(--color-brand)" stroke-width="3.5" stroke-linecap="round"
                                    stroke-dasharray="{{ round(97.4 * $amolPct / 100, 1) }} 97.4"/>
                        @endif
                    </svg>
                    <span class="absolute inset-0 grid place-items-center text-xs font-bold text-ink tabular-nums">{{ bn($amolPct) }}%</span>
                </span>
                <div class="min-w-0">
                    <p class="text-sm text-muted">{{ __('dashboard.today_amol') }}</p>
                    <p class="font-bold text-ink tabular-nums">{{ __('dashboard.today_amol_done', ['done' => bn($amolToday['done']), 'total' => bn($amolToday['total'])]) }}</p>
                    @if ($today['streak'] > 0)
                        <p class="text-xs font-semibold text-gold-ink">{{ __('dashboard.today_streak', ['count' => bn($today['streak'])]) }}</p>
                    @endif
                </div>
            </a>

            {{-- next prayer --}}
            <a href="{{ route('student.amol.index') }}" class="flex items-center gap-4 rounded-2xl border border-line bg-card p-4 hover:border-brand/40 transition-colors">
                <x-ui.live-clock :now="$today['date']" class="shrink-0 size-14 text-brand-strong" />
                <div class="min-w-0">
                    <p class="text-sm text-muted">{{ __('amol.next_prayer') }}</p>
                    <p class="font-bold text-ink">{{ __('amol.group_'.$today['prayer']['next']) }}</p>
                    <p class="text-sm text-brand-strong font-semibold tabular-nums">{{ bn($today['prayer']['next_at']->format('g:i')) }} {{ $today['prayer']['next_at']->format('A') }}</p>
                </div>
            </a>

            {{-- latest released result --}}
            <a href="{{ $latest && $latest->answer_details_available ? route('student.results.show', $latest) : route('student.results.index') }}"
               class="flex items-center gap-4 rounded-2xl border bg-card p-4 transition-colors {{ $fullMarks ? 'border-gold/60 hover:border-gold' : 'border-line hover:border-brand/40' }}">
                <span class="shrink-0 grid place-items-center size-14 rounded-full {{ $fullMarks ? 'bg-gold-tint text-gold-ink' : 'bg-brand-tint text-brand' }}"><x-ui.icon :name="$fullMarks ? 'leaderboard' : 'results'" class="w-6 h-6" /></span>
                <div class="min-w-0">
                    <p class="text-sm text-muted">{{ __('dashboard.today_latest_result') }}</p>
                    @if ($latest)
                        <p class="font-bold text-ink truncate">{{ $latest->quiz->title }}</p>
                        <p class="text-sm font-semibold tabular-nums {{ $fullMarks ? 'text-gold-ink' : 'text-brand' }}">
                            {{ bn($latest->final_score) }}/{{ bn($latest->total_marks_snapshot) }}@if ($fullMarks) · {{ __('dashboard.today_full_marks') }}@endif
                        </p>
                    @else
                        <p class="font-semibold text-muted">{{ __('dashboard.today_no_result') }}</p>
                    @endif
                </div>
            </a>
        </div>
    </section>
    </x-ui.on-time>

    @if ($notices->isNotEmpty())
        <div class="mb-6"><x-ui.notice-banner :notices="$notices" /></div>
    @endif

    @if (\App\Support\Features::on('review'))
        @php $reviewService = app(\App\Services\Review\ReviewService::class); $reviewService->sync(auth()->user()); $reviewDue = $reviewService->counts(auth()->user())['due']; @endphp
        @if ($reviewDue > 0)
            <a href="{{ route('student.review.index') }}" class="mb-6 flex items-center gap-4 rounded-2xl border border-lapis/30 bg-lapis-tint/50 p-4 hover:border-lapis/60 transition-colors">
                <span class="w-11 h-11 rounded-xl bg-lapis text-white grid place-items-center shrink-0"><x-ui.icon name="review" class="w-5 h-5" /></span>
                <span class="flex-1 min-w-0">
                    <span class="block font-bold text-ink">{{ __('review.card_title', ['n' => bn($reviewDue)]) }}</span>
                    <span class="block text-xs text-muted mt-0.5">{{ __('review.card_body') }}</span>
                </span>
                <x-ui.icon name="chevron" class="w-5 h-5 text-lapis shrink-0" />
            </a>
        @endif
    @endif


    {{-- Classes whose online হাজিরা is still open (owner 2027-01-01): nearest deadline first. --}}
    @if ($presencePending->isNotEmpty())
        <section class="mb-6" aria-labelledby="presence-heading">
            <div class="rounded-(--radius-card) border-2 border-amber-500/40 bg-amber-50 dark:bg-amber-500/10 p-4 sm:p-5">
                <div class="flex items-center gap-3 mb-3">
                    <span class="shrink-0 grid place-items-center w-10 h-10 rounded-xl bg-amber-500 text-white shadow-sm"><x-ui.icon name="checklist" class="w-5 h-5" /></span>
                    <div class="min-w-0">
                        <h2 id="presence-heading" class="font-bold text-ink leading-snug">{{ __('presence.pending_title') }}</h2>
                        <p class="text-xs text-muted">{{ __('presence.pending_count', ['n' => bn($presencePending->count())]) }}</p>
                    </div>
                </div>
                <div class="space-y-2">
                    @foreach ($presencePending->take(3) as $item)
                        <a href="{{ route('student.courses.show', $item['lesson']->slug) }}"
                           class="group flex items-center gap-3 rounded-xl bg-card border border-line px-4 py-3 hover:border-brand/60 transition">
                            <span class="grow min-w-0">
                                <span class="block font-semibold leading-snug text-ink group-hover:text-brand">{{ $item['lesson']->title }}</span>
                                <span class="block text-xs text-muted mt-0.5">{{ $item['lesson']->course->title }} · {{ __('presence.card_deadline', ['time' => \App\Services\Attendance\PresenceService::deadlineLabel($item['deadline'])]) }}@if ($item['percent']) · {{ __('presence.heard', ['n' => bn($item['percent'])]) }}@endif</span>
                            </span>
                            <x-ui.icon name="chevron" class="w-4 h-4 shrink-0 text-muted" />
                        </a>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- Feedback the ustaz is waiting for. Shown only while a form is open AND unanswered; it disappears
         from here the moment the student submits (the form stays reachable under "ফিডব্যাক"). --}}
    @if ($pendingFeedback->isNotEmpty())
        <section class="mb-6" aria-labelledby="feedback-heading">
            <div class="rounded-(--radius-card) border-2 border-brand/40 bg-brand-tint/40 p-4 sm:p-5">
                <div class="flex items-center gap-3 mb-3">
                    <span class="shrink-0 grid place-items-center w-10 h-10 rounded-xl bg-brand text-brand-ink shadow-sm">
                        <x-ui.icon name="checklist" class="w-5 h-5" />
                    </span>
                    <div class="min-w-0">
                        <h2 id="feedback-heading" class="font-bold text-ink leading-snug">{{ __('feedback.dashboard_title') }}</h2>
                        <p class="text-xs text-muted">{{ __('feedback.dashboard_hint') }}</p>
                    </div>
                </div>

                <div class="space-y-2">
                    @foreach ($pendingFeedback->take(3) as $form)
                        <a href="{{ route('student.feedback.show', $form) }}"
                           class="group flex flex-wrap sm:flex-nowrap items-center justify-end gap-3 rounded-xl bg-card border border-line px-4 py-3 hover:border-brand/60 hover:shadow-sm transition">
                            <div class="basis-full sm:basis-0 grow min-w-0">
                                <p class="font-semibold leading-snug text-ink group-hover:text-brand">{{ $form->title }}</p>
                                <p class="text-xs text-muted mt-0.5 flex flex-wrap gap-x-2">
                                    @if ($form->course)<span>{{ $form->course->title }}</span><span>·</span>@endif
                                    <span class="tabular-nums">{{ __('feedback.question_count') }}: {{ bn($form->questions_count) }}</span>
                                    @if ($form->closes_at)
                                        <span>·</span>
                                        <span @class(['font-semibold text-danger' => $form->closes_at->lte(now()->addDay())])>{{ __('feedback.closes_on', ['date' => dt_label($form->closes_at)]) }}</span>
                                    @endif
                                </p>
                            </div>
                            <span class="shrink-0 inline-flex items-center gap-1 rounded-lg bg-brand text-brand-ink text-sm font-semibold px-3 py-1.5">
                                {{ __('feedback.fill_now') }} <x-ui.icon name="chevron" class="w-4 h-4" />
                            </span>
                        </a>
                    @endforeach
                </div>

                @if ($pendingFeedback->count() > 3)
                    <a href="{{ route('student.feedback.index') }}" class="tap mt-3 text-sm font-semibold text-brand hover:underline">
                        {{ __('feedback.dashboard_more', ['n' => bn($pendingFeedback->count() - 3)]) }}
                    </a>
                @endif
            </div>
        </section>
    @endif

    {{-- Action items: exam banner, resume, unseen results, practice suggestions --}}
    <x-ui.on-time name="actions" class="space-y-3 mb-6">
        @if ($upcomingExam)
            @php $q = $upcomingExam['quiz']; @endphp
            <x-ui.alert :type="$upcomingExam['state'] === 'open' ? 'success' : 'info'" :title="$upcomingExam['state'] === 'open' ? __('dashboard.exam_open_title') : __('dashboard.exam_upcoming_title')">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <span>{{ $upcomingExam['state'] === 'open'
                        ? __('dashboard.exam_open_body', ['title' => $q->title])
                        : __('dashboard.exam_upcoming_body', ['title' => $q->title, 'when' => dt_label($q->starts_at)]) }}</span>
                    <x-ui.button :href="route('student.exams.index')" size="sm" variant="secondary">{{ __('dashboard.exam_view') }}</x-ui.button>
                </div>
            </x-ui.alert>
        @endif

        @if ($resumableAttempts->isNotEmpty())
            <x-ui.alert type="warning" :title="__('dashboard.resume_heading')">
                @foreach ($resumableAttempts as $attempt)
                <div class="mt-1.5 flex flex-wrap items-center justify-between gap-3">
                    <span>{{ $attempt->isOfficial() ? __('dashboard.resume_official') : __('dashboard.resume_practice') }} — {{ $attempt->quiz->title }}</span>
                    <x-ui.button :href="$attempt->isOfficial() ? route('student.attempts.show', $attempt) : route('student.practice.show', $attempt)" size="sm">
                        {{ __('dashboard.resume_button') }}
                    </x-ui.button>
                </div>
                @endforeach
            </x-ui.alert>
        @endif

        @foreach ($unseenResults as $attempt)
            <x-ui.alert type="success" :title="__('dashboard.new_result_heading')">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <span>{{ __('dashboard.new_result_body', ['title' => $attempt->quiz->title]) }}</span>
                    <x-ui.button :href="route('student.results.index')" size="sm" variant="secondary">{{ __('dashboard.new_result_view') }}</x-ui.button>
                </div>
            </x-ui.alert>
        @endforeach

        @if ($practiceSuggestions->isNotEmpty())
            <x-ui.alert type="info" :title="__('dashboard.practice_suggestion_heading')">
                <p class="mb-2">{{ __('dashboard.practice_suggestion_hint') }}</p>
                <div class="flex flex-wrap gap-2">
                    @foreach ($practiceSuggestions as $quiz)
                        <form method="POST" action="{{ route('student.practice.start', $quiz) }}">
                            @csrf
                            <x-ui.button type="submit" size="sm" variant="secondary">
                                <x-ui.icon name="practice" class="w-4 h-4" /> {{ $quiz->title }}
                            </x-ui.button>
                        </form>
                    @endforeach
                </div>
            </x-ui.alert>
        @endif
    </x-ui.on-time>

    {{-- Install as an app / turn on notifications — each card shows only when it applies. --}}
    <x-pwa.prompts class="mb-6 space-y-3" />
    <x-account.email-card :user="auth()->user()" :prompt="true" class="mb-6" />

    {{-- Metrics — real figures, matching the leaderboard exactly. --}}
    <div class="grid gap-4 grid-cols-2 lg:grid-cols-4 mb-8">
        <x-ui.stat :label="__('dashboard.points')" :value="bn($user->points_balance)" tone="brand" />
        <x-ui.stat :label="__('dashboard.completed_exams')" :value="bn($completed)" tone="ink" />
        <x-ui.stat
            :label="__('dashboard.obtained_marks')"
            :value="$overall ? bn($overall['obtained']) : '—'"
            :sub="$overall ? __('dashboard.total_of', ['total' => bn($overall['possible'])]).' · '.bn(number_format($overall['percentage'], 1)).'%' : null"
            tone="ink" />
        <div class="bg-card border border-line rounded-(--radius-card) shadow-(--shadow-soft) p-5 text-center">
            <p class="text-base font-semibold tracking-wide text-muted">{{ __('dashboard.overall_rank') }}</p>
            <div class="mt-2 flex items-center justify-center gap-2">
                <p class="text-3xl font-black text-gold-ink tabular-nums">{{ $overall ? bn($overall['rank']) : '—' }}</p>
                @if ($rankMovement === 'up')
                    <span class="flex items-center gap-0.5 text-xs font-semibold text-brand" title="{{ __('dashboard.rank_up') }}"><x-ui.icon name="trend-up" class="w-4 h-4" /></span>
                @elseif ($rankMovement === 'down')
                    <span class="flex items-center gap-0.5 text-xs font-semibold text-danger" title="{{ __('dashboard.rank_down') }}"><x-ui.icon name="trend-down" class="w-4 h-4" /></span>
                @endif
            </div>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Courses shortcut --}}
        <div class="lg:col-span-2 space-y-4">
            @if ($continueLesson || $nextLesson)
                <a href="{{ route('student.courses.show', ($continueLesson ?? $nextLesson)->slug) }}"
                   class="flex items-center gap-4 p-4 bg-brand-tint border border-brand/30 rounded-xl hover:border-brand/60 transition-colors">
                    <div class="w-10 h-10 rounded-lg bg-brand text-brand-ink grid place-items-center shrink-0"><x-ui.icon name="practice" /></div>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-brand">{{ $continueLesson ? __('dashboard.continue_heading') : __('dashboard.next_lesson_heading') }}</p>
                        <p class="font-semibold text-ink truncate">{{ ($continueLesson ?? $nextLesson)->title }}</p>
                    </div>
                    <span class="ml-auto text-sm font-semibold text-brand shrink-0">{{ $continueLesson ? __('dashboard.continue_button') : __('dashboard.next_lesson_button') }}</span>
                </a>
            @endif

            <div class="flex items-center justify-between">
                <h3 class="font-bold text-ink">{{ __('dashboard.courses') }}</h3>
                <a href="{{ route('student.courses.index') }}" class="inline-flex items-center py-3 -my-3 text-sm text-brand font-semibold hover:underline">{{ __('dashboard.see_all') }}</a>
            </div>
            @forelse ($courses as $course)
                @php $progress = $courseProgress[$course->id]; @endphp
                <a href="{{ route('student.lessons.index', ['course' => $course->slug]) }}"
                   class="flex items-center gap-4 p-4 bg-card border border-line rounded-xl hover:border-brand/40 transition-colors">
                    <div class="w-10 h-10 rounded-lg bg-brand-tint text-brand grid place-items-center shrink-0"><x-ui.icon name="courses" /></div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <p class="font-semibold text-ink truncate">{{ $course->title }}</p>
                            @if ($progress['completed'])
                                <x-ui.badge color="success"><x-ui.icon name="flag" class="w-3 h-3" /> {{ __('dashboard.course_completed') }}</x-ui.badge>
                            @endif
                        </div>
                        @if ($course->lessons_count > 0)
                            <p class="text-xs text-muted">{{ __('dashboard.lessons_count', ['count' => bn($course->lessons_count)]) }}</p>
                        @else
                            <p class="text-xs text-muted">{{ __('public.courses_coming_soon') }}</p>
                        @endif
                        @if ($progress['total'] > 0)
                            <div class="mt-2 flex items-center gap-2">
                                <div class="h-1.5 flex-1 rounded-full bg-line overflow-hidden">
                                    <div class="h-full rounded-full bg-brand" style="width: {{ round($progress['viewed'] / $progress['total'] * 100) }}%"></div>
                                </div>
                                <span class="text-xs text-muted shrink-0 tabular-nums">{{ __('dashboard.course_progress', ['viewed' => bn($progress['viewed']), 'total' => bn($progress['total'])]) }}</span>
                            </div>
                        @endif
                    </div>
                    <x-ui.icon name="chevron" class="w-5 h-5 text-muted ml-auto shrink-0" />
                </a>
            @empty
                <x-ui.card><x-ui.empty :title="__('dashboard.no_courses')" /></x-ui.card>
            @endforelse
        </div>

        {{-- Recent results + points --}}
        <div class="space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="font-bold text-ink">{{ __('dashboard.recent_results') }}</h3>
                <a href="{{ route('student.results.index') }}" class="inline-flex items-center py-3 -my-3 text-sm text-brand font-semibold hover:underline">{{ __('dashboard.see_all') }}</a>
            </div>
            <x-ui.card :padded="false" class="divide-y divide-line">
                @forelse ($recent as $attempt)
                    @php $released = $attempt->quiz->resultsReleasedAt(now()); @endphp
                    <a href="{{ $released && $attempt->answer_details_available ? route('student.results.show', $attempt) : route('student.results.index') }}"
                       class="flex items-center justify-between px-4 py-3 hover:bg-surface-raised/50">
                        <div class="min-w-0">
                            <p class="text-sm text-ink truncate">{{ $attempt->quiz->title }}</p>
                            <p class="text-xs text-muted">{{ date_label($attempt->submitted_at) }}</p>
                        </div>
                        @if ($released)
                            <span class="font-bold text-brand tabular-nums">{{ bn($attempt->final_score) }}/{{ bn($attempt->total_marks_snapshot) }}</span>
                        @else
                            <span class="text-xs text-muted">{{ __('results.group_pending') }}</span>
                        @endif
                    </a>
                @empty
                    <div class="px-4 py-4 text-center text-sm text-muted">{{ __('results.none_yet') }}</div>
                @endforelse
            </x-ui.card>

            <div class="flex items-center justify-between">
                <h3 class="font-bold text-ink">{{ __('dashboard.recent_points') }}</h3>
                <a href="{{ route('student.points') }}" class="inline-flex items-center py-3 -my-3 text-sm text-brand font-semibold hover:underline">{{ __('dashboard.see_all') }}</a>
            </div>
            <x-ui.card :padded="false" class="divide-y divide-line">
                @forelse ($recentPoints as $tx)
                    <div class="flex items-center justify-between px-4 py-3">
                        <div class="min-w-0">
                            <p class="text-sm text-ink truncate">{{ $tx->reason_label ?? __('dashboard.point_adjustment') }}</p>
                            <p class="text-xs text-muted">{{ date_label($tx->created_at) }}</p>
                        </div>
                        <span class="font-bold {{ $tx->amount >= 0 ? 'text-brand' : 'text-danger' }} tabular-nums">
                            {{ $tx->amount >= 0 ? '+' : '' }}{{ bn($tx->amount) }}
                        </span>
                    </div>
                @empty
                    <div class="px-4 py-4 text-center text-sm text-muted">{{ __('dashboard.no_transactions') }}</div>
                @endforelse
            </x-ui.card>
        </div>
    </div>
</x-layout.student>
