<x-layout.admin :title="__('nav.dashboard')" :heading="auth()->user()->hasRole(\App\Models\Role::SUPER_ADMIN) ? __('dashboard.super_admin_heading') : __('dashboard.admin_heading')">
    @php $me = auth()->user(); @endphp

    {{-- Today: the most urgent piece of work as one focus card, the rest as small tiles, or a calm all-clear. --}}
    @php $focusTask = $tasks[0] ?? null; $otherTasks = array_slice($tasks, 1); @endphp
    @if (\App\Support\Features::on('two_factor') && ! app(\App\Services\Auth\TwoFactorService::class)->enabled(auth()->user()))
        {{-- Optional but recommended: nudge each staff member to turn on two-step login --}}
        <a href="{{ route('admin.account.edit') }}#two-factor" class="mb-5 flex items-center gap-4 rounded-2xl border border-amber-300/70 bg-amber-50 dark:bg-amber-500/10 dark:border-amber-500/30 p-4 hover:border-amber-400 transition-colors">
            <span class="w-10 h-10 rounded-xl bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 grid place-items-center shrink-0"><x-ui.icon name="shield" class="w-5 h-5" /></span>
            <span class="flex-1 min-w-0">
                <span class="block font-semibold text-ink">{{ __('two_factor.card_title') }}</span>
                <span class="block text-xs text-muted mt-0.5">{{ __('two_factor.card_body') }}</span>
            </span>
            <span class="text-sm font-semibold text-amber-700 dark:text-amber-300 shrink-0">{{ __('two_factor.card_button') }} →</span>
        </a>
    @endif

    <x-pwa.prompts class="mb-5 space-y-3" />

    <section class="mb-6" aria-labelledby="admin-today">
        <div class="flex items-baseline justify-between gap-3 mb-3">
            <h2 id="admin-today" class="text-lg font-bold text-ink">{{ __('dashboard.admin_today') }}</h2>
            <span class="text-sm text-muted">{{ date_label(now()) }}</span>
        </div>
        @if ($focusTask)
            <a href="{{ $focusTask['href'] }}"
               class="group relative block overflow-hidden rounded-2xl bg-gradient-to-br from-panel to-panel-2 text-white dark:from-brand dark:to-brand-strong dark:text-brand-ink p-5 sm:p-6 shadow-md ring-1 ring-white/10 dark:ring-0">
                <div class="absolute inset-0 geo-accent opacity-20" aria-hidden="true"></div>
                <div class="relative flex flex-col sm:flex-row sm:items-center gap-4">
                    <span class="shrink-0 grid place-items-center size-12 rounded-xl bg-white/15 dark:bg-brand-ink/10"><x-ui.icon :name="$focusTask['icon']" class="w-6 h-6" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold opacity-90">{{ $focusTask['title'] }}</p>
                        <p class="text-lg sm:text-xl font-black leading-snug mt-0.5">{{ $focusTask['body'] }}</p>
                    </div>
                    <span class="shrink-0 inline-flex items-center justify-center gap-1.5 self-start sm:self-center rounded-xl bg-white text-panel font-bold px-4 py-2.5 shadow-sm group-hover:shadow-md transition-shadow">
                        {{ $focusTask['cta'] }} <x-ui.icon name="chevron" class="w-4 h-4" />
                    </span>
                </div>
            </a>
            @if (! empty($otherTasks))
                <div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($otherTasks as $task)
                        <a href="{{ $task['href'] }}" class="group flex items-center gap-3.5 rounded-2xl border border-line bg-card p-4 hover:border-brand hover:bg-brand-tint/50 transition-colors">
                            <span class="shrink-0 grid place-items-center size-11 rounded-xl bg-brand-tint text-brand group-hover:bg-brand group-hover:text-brand-ink transition-colors"><x-ui.icon :name="$task['icon']" class="w-5 h-5" /></span>
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-ink">{{ $task['title'] }}</p>
                                <p class="text-sm text-muted">{{ $task['body'] }}</p>
                            </div>
                            <x-ui.icon name="chevron" class="w-5 h-5 shrink-0 text-muted group-hover:text-brand" />
                        </a>
                    @endforeach
                </div>
            @endif
        @else
            <div class="flex items-center gap-3 rounded-2xl border border-line bg-card p-4 text-sm text-muted">
                <span class="grid place-items-center size-10 rounded-full bg-brand-tint text-brand"><x-ui.icon name="check" class="w-5 h-5" /></span>
                {{ __('dashboard.task_all_clear') }}
            </div>
        @endif
    </section>

    <div class="grid gap-4 grid-cols-2 lg:grid-cols-4 mb-8">
        <x-ui.stat :label="__('dashboard.active_students')" :value="bn($activeStudents)" tone="brand" />
        {{-- red only when there is something to look at; zero suspended is not an alarm --}}
        <x-ui.stat :label="__('dashboard.suspended_students')" :value="bn($suspendedStudents)" :tone="$suspendedStudents > 0 ? 'rose' : 'ink'" />
        <x-ui.stat :label="__('nav.courses')" :value="bn($courseCount)" :sub="__('dashboard.lessons_count', ['count' => bn($lessonCount)])" tone="ink" />
        <x-ui.stat :label="__('dashboard.total_points_held')" :value="bn($pointsHeld)" tone="ink" />
    </div>

    {{-- হাজিরা (owner 2027-01-02): each course's latest class and figure, and who falls behind. --}}
    @if ($presence && $presence['courses']->isNotEmpty())
        <section class="mb-8" aria-labelledby="presence-widget">
            <div class="mb-3 flex items-baseline justify-between gap-3">
                <h2 id="presence-widget" class="text-lg font-bold text-ink">{{ __('presence.heading') }}</h2>
                <a href="{{ route('admin.presence.index') }}" class="tap text-sm font-semibold text-brand hover:underline">{{ __('presence.see_all') }}</a>
            </div>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($presence['courses']->take(3) as $c)@include('admin.presence._course')@endforeach
                @if ($presence['behind']->isNotEmpty())
                    <x-ui.card :padded="false">
                        <h3 class="border-b border-line px-4 py-3.5 font-bold text-ink sm:px-5">{{ __('presence.behind_title') }} <x-ui.count :n="$presence['behind']->count()" class="ml-1 align-middle" /></h3>
                        @include('admin.presence._behind', ['behind' => $presence['behind'], 'limit' => 3])
                    </x-ui.card>
                @endif
            </div>
        </section>
    @endif

    {{-- Al-Quran pages: the last seven days at a glance, with a tiny daily listening chart --}}
    @php
        $qwDur = fn (int $s) => intdiv($s, 3600) ? bn(intdiv($s, 3600)).' '.__('quran_stats.h').' '.bn(intdiv($s % 3600, 60)).' '.__('quran_stats.m') : bn(intdiv($s, 60)).' '.__('quran_stats.m');
        $qwMax = max(1, $quranWeek['days']->max('listen_s'));
    @endphp
    <a href="{{ route('admin.quran-stats.index') }}" class="group mb-8 flex flex-wrap items-center gap-4 rounded-(--radius-card) border border-line bg-card p-5 shadow-(--shadow-soft) hover:border-brand/40 transition">
        <span class="grid place-items-center size-12 rounded-2xl bg-gradient-to-br from-emerald-400 to-teal-600 text-white shadow-sm"><x-ui.icon name="quran" class="w-6 h-6" /></span>
        <span class="min-w-0 flex-1 max-sm:basis-[calc(100%-4rem)]">
            <span class="block font-bold text-ink">{{ __('quran_stats.card_title') }}</span>
            <span class="block text-sm text-muted">{{ __('quran_stats.card_line', ['visitors' => bn($quranWeek['visitors']), 'listen' => $qwDur($quranWeek['listen_seconds'])]) }}</span>
        </span>
        <span class="flex items-end gap-1 h-10" aria-hidden="true">
            @foreach ($quranWeek['days'] as $d)
                <span class="w-2.5 rounded-sm {{ $d->listen_s ? 'bg-emerald-500' : 'bg-line' }}" style="height: {{ max(12, round($d->listen_s / $qwMax * 100)) }}%"></span>
            @endforeach
        </span>
        <span class="max-sm:ms-auto text-sm font-semibold text-brand group-hover:underline">{{ __('quran_stats.card_link') }} →</span>
    </a>

    {{-- Open feedback forms: how many students have answered so far. --}}
    @if ($openFeedback->isNotEmpty())
        <section class="mb-8" aria-labelledby="feedback-widget">
            <div class="flex items-baseline justify-between gap-3 mb-3">
                <h2 id="feedback-widget" class="text-lg font-bold text-ink">{{ __('feedback.widget_title') }}</h2>
                <a href="{{ route('admin.feedback.index') }}" class="tap text-sm font-semibold text-brand hover:underline">{{ __('feedback.widget_all') }}</a>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($openFeedback as $f)
                    @php
                        $eligible = $f->eligible_count;
                        $rate = $eligible > 0 ? (int) round($f->answered_count * 100 / $eligible) : 0;
                        $soon = $f->closes_at && $f->closes_at->lte(now()->addDay());
                    @endphp
                    <a href="{{ route('admin.feedback.results', $f) }}" class="group block rounded-(--radius-card) border border-line bg-card p-4 shadow-(--shadow-soft) hover:border-brand/60 transition">
                        <div class="flex items-start justify-between gap-3">
                            <p class="font-semibold text-ink group-hover:text-brand leading-snug line-clamp-2">{{ $f->title }}</p>
                            <span class="shrink-0 text-xl font-black tabular-nums" style="color: #10B981">{{ bn($rate) }}%</span>
                        </div>
                        <div class="mt-3 h-2 rounded-full bg-line overflow-hidden"><div class="h-full rounded-full" style="width: {{ $rate }}%; background: linear-gradient(180deg, #6EE7B7 0%, #10B981 45%, #047857 100%); box-shadow: inset 0 1px 0 rgba(255,255,255,.45)"></div></div>
                        <p class="mt-2 text-xs text-muted flex flex-wrap gap-x-2 tabular-nums">
                            <span>{{ __('feedback.widget_answered', ['n' => bn($f->answered_count), 'total' => bn($eligible)]) }}</span>
                            @if ($f->closes_at)<span>·</span><span @class(['font-semibold text-danger' => $soon])>{{ __('feedback.closes_on', ['date' => dt_label($f->closes_at)]) }}</span>@endif
                        </p>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <div class="grid grid-cols-1 gap-6">
        {{-- Quick actions: across the page, so no tall empty card stands beside the transactions --}}
        <x-ui.card>
            <h3 class="font-bold text-ink mb-4">{{ __('dashboard.quick_actions') }}</h3>
            <div class="grid grid-cols-2 gap-3 md:grid-cols-3">
                <x-ui.button :href="route('admin.students.create')" variant="secondary" class="justify-start"><x-ui.icon name="students" class="w-4 h-4" /> {{ __('dashboard.new_student') }}</x-ui.button>
                <x-ui.button :href="route('admin.students.import.form')" variant="secondary" class="justify-start"><x-ui.icon name="import" class="w-4 h-4" /> {{ __('dashboard.import') }}</x-ui.button>
                <x-ui.button :href="route('admin.points.bulk.form')" variant="secondary" class="justify-start"><x-ui.icon name="points" class="w-4 h-4" /> {{ __('dashboard.bulk_points') }}</x-ui.button>
                <x-ui.button :href="route('admin.lessons.create')" variant="secondary" class="justify-start"><x-ui.icon name="lessons" class="w-4 h-4" /> {{ __('dashboard.new_lesson') }}</x-ui.button>
                @if ($me->hasPermission('quizzes.create'))
                    <x-ui.button :href="route('admin.quizzes.create')" variant="secondary" class="justify-start"><x-ui.icon name="exam" class="w-4 h-4" /> {{ __('dashboard.new_quiz') }}</x-ui.button>
                @endif
                @if ($me->hasPermission('notices.manage'))
                    <x-ui.button :href="route('admin.notices.index')" variant="secondary" class="justify-start"><x-ui.icon name="megaphone" class="w-4 h-4" /> {{ __('dashboard.new_notice') }}</x-ui.button>
                @endif
            </div>
        </x-ui.card>

        {{-- Recent point transactions --}}
        <x-ui.card :padded="false">
            <div class="p-5 pb-3 flex items-center justify-between">
                <h3 class="font-bold text-ink">{{ __('dashboard.recent_point_transactions') }}</h3>
                <a href="{{ route('admin.points.index') }}" class="inline-flex items-center py-3 -my-3 text-sm text-brand font-semibold hover:underline">{{ __('dashboard.see_all') }}</a>
            </div>
            <div class="divide-y divide-line">
                @forelse ($recentPoints as $tx)
                    <div class="flex items-center justify-between px-5 py-3">
                        <div class="min-w-0">
                            <p class="text-sm text-ink truncate">{{ $tx->user?->display_name ?? '—' }}</p>
                            <p class="text-xs text-muted truncate">{{ $tx->reason_label ?? '—' }} · {{ $tx->performedBy?->display_name ?? __('dashboard.system') }}</p>
                        </div>
                        <span class="font-bold tabular-nums {{ $tx->amount >= 0 ? 'text-brand' : 'text-danger' }}">{{ $tx->amount >= 0 ? '+' : '' }}{{ bn($tx->amount) }}</span>
                    </div>
                @empty
                    <div class="px-5 py-8 text-center text-sm text-muted">{{ __('dashboard.no_transactions') }}</div>
                @endforelse
            </div>
        </x-ui.card>
    </div>
</x-layout.admin>
