<x-layout.student :title="__('nav.courses')" :heading="__('courses.heading')">
    @error('course')<x-ui.alert type="error" class="mb-6">{{ $message }}</x-ui.alert>@enderror
    {{-- Just joined a free course: a congratulation in place of a mail (owner 2026-12-22) --}}
    @if (session('joined_course'))
        @php $first = $lessons->first(); @endphp
        <div x-data x-init="setTimeout(() => $dispatch('open-modal', 'course-joined'), 150)">
            <x-ui.modal name="course-joined">
                <div class="text-center" role="status">
                    <span class="mx-auto grid w-16 h-16 place-items-center rounded-full bg-brand text-brand-ink ring-8 ring-brand/15"><x-ui.icon name="check" class="w-8 h-8" /></span>
                    <p class="mt-5 text-2xl font-black text-ink">{{ __('enrollment.joined_title') }}</p>
                    <p class="mt-1 font-semibold text-ink">{{ __('enrollment.joined', ['course' => session('joined_course')]) }}</p>
                    <p class="mt-3 text-sm leading-relaxed text-muted">{{ __('enrollment.joined_dua') }}</p>
                    <div class="mt-6 flex justify-center gap-2">
                        @if ($first)
                            <x-ui.button :href="route('student.courses.show', $first->slug)">{{ __('enrollment.joined_start') }}</x-ui.button>
                        @endif
                        <x-ui.button type="button" variant="secondary" x-on:click="$dispatch('close-modal')">{{ __('enrollment.joined_ok') }}</x-ui.button>
                    </div>
                </div>
            </x-ui.modal>
        </div>
    @endif
    {{-- One course opened: only its lessons, so the list is not pushed far down the page --}}
    @if ($panelCourses->isNotEmpty() && ! $courseFilter)
        @include('student.courses._enrollment')
    @endif
    @if ($enrollmentMode)
        @if ($courses->isEmpty())
            <x-ui.card><x-ui.empty :title="__('enrollment.no_lessons_yet')">{{ __('enrollment.no_lessons_hint') }}</x-ui.empty></x-ui.card>
        @endif
    @endif

    @if (! $enrollmentMode || $courses->isNotEmpty())
    {{-- Filters --}}
    <form method="GET" class="flex flex-col sm:flex-row gap-3 mb-6">
        <x-ui.scroll-row class="sm:flex-1">
            <a href="{{ route('student.courses.index', ['q' => $search]) }}" @if (! $courseFilter) aria-current="page" @endif
               class="px-4 py-2 rounded-full text-sm font-semibold whitespace-nowrap border transition-colors {{ ! $courseFilter ? 'bg-brand text-brand-ink border-brand' : 'bg-card text-muted border-line hover:text-ink' }}">
                {{ __('courses.all') }}
            </a>
            @foreach ($courses as $course)
                <a href="{{ route('student.courses.index', ['course' => $course->slug, 'q' => $search]) }}" @if ($courseFilter === $course->slug) aria-current="page" @endif
                   class="px-4 py-2 rounded-full text-sm font-semibold whitespace-nowrap border transition-colors {{ $courseFilter === $course->slug ? 'bg-brand text-brand-ink border-brand' : 'bg-card text-muted border-line hover:text-ink' }}">
                    {{ $course->title }}@if ($course->is_free)<span class="text-xs font-normal"> · {{ __('courses.badge_free') }}</span>@endif
                </a>
            @endforeach
        </x-ui.scroll-row>
        <x-ui.search-input class="sm:ml-auto sm:w-64 shrink-0" :value="$search" :label="__('courses.search_placeholder')" />
        @if ($courseFilter)<input type="hidden" name="course" value="{{ $courseFilter }}">@endif
    </form>

    @if ($focusProgress && $focusProgress['total'] > 0)
        <div class="mb-5 rounded-2xl border border-line bg-card p-4">
            <div class="flex items-center justify-between text-sm mb-2">
                <span class="font-semibold text-ink">{{ __('lessons.progress_title') }} · {{ __('lessons.course_progress', ['done' => bn($focusProgress['completed']), 'total' => bn($focusProgress['total'])]) }}</span>
                <span class="font-bold text-brand tabular-nums">{{ bn($focusProgress['percent']) }}%</span>
            </div>
            <div class="h-2.5 rounded-full bg-line/60 overflow-hidden"><div class="h-full rounded-full bg-gradient-to-r from-emerald-400 to-emerald-600" style="width: {{ $focusProgress['percent'] }}%"></div></div>
        </div>
    @endif

    @php $focused = $courseFilter ? $panelCourses->firstWhere('slug', $courseFilter) : null; @endphp
    @if ($focused?->is_free && array_key_exists($focused->id, $enrolled))
        <form method="POST" action="{{ route('student.courses.leave', $focused) }}" class="-mt-2 mb-5 text-right" data-confirm="{{ __('enrollment.leave_confirm', ['course' => $focused->title]) }}">
            @csrf @method('DELETE')
            <x-ui.button type="submit" size="sm" variant="danger-outline">{{ __('enrollment.leave') }}</x-ui.button>
        </form>
    @endif

    {{-- A course's coming live classes, so a course that has no class yet does not look empty (owner 2026-12-29) --}}
    @php $liveShown = $liveClasses->concat(collect($lessons instanceof \Illuminate\Contracts\Pagination\Paginator ? $lessons->items() : $lessons)->map(fn ($l) => $l->activeLive())->filter()); @endphp
    <x-ui.on-time name="classes" :watch="$liveShown" :every="$liveShown->contains->isAwaited() ? 60 : null">
    @if ($liveClasses->isNotEmpty())
        <section class="mb-6">
            <h2 class="mb-3 font-bold text-ink">{{ __('live.heading') }}</h2>
            <ul class="space-y-3">@foreach ($liveClasses as $class)<li>@include('live._card')</li>@endforeach</ul>
        </section>
        @if ($lessons->isNotEmpty())<h2 class="mb-3 font-bold text-ink">{{ __('public.course_classes') }}</h2>@endif
    @endif

    @if ($lessons->isEmpty() && $liveClasses->isNotEmpty())
    @elseif ($lessons->isEmpty())
        <x-ui.card>@if ($courseFilter && $search === '')<x-ui.empty :title="__('registration.no_lessons_yet')" />@else<x-ui.empty :title="__('courses.none_found')">{{ __('courses.none_found_hint') }}</x-ui.empty>@endif</x-ui.card>
    @elseif ($folds->isNotEmpty())
        @foreach ($folds as $fold)
            @php $n = $fold['items']->count(); $done = $fold['items']->filter(fn ($l) => $doneIds->has($l->id))->count(); @endphp
            <x-course.fold :course="$fold['course']" :note="__('courses.fold_lessons', ['n' => bn($n)]).($done ? ' · '.__('courses.fold_done', ['n' => bn($done)]) : '')">
                @include('student.courses._lessons', ['rows' => $fold['items']->take($perPage), 'inFold' => true])
                @if ($n > $perPage)
                    <p class="mt-4 text-center"><x-ui.button :href="route('student.courses.index', ['course' => $fold['course']->slug])" variant="secondary" size="sm" class="btn-outline">{{ __('courses.fold_all') }}</x-ui.button></p>
                @endif
            </x-course.fold>
        @endforeach
    @else
        @include('student.courses._lessons', ['rows' => $lessons])
        <div class="mt-6">{{ $lessons->links('components.pagination-admin') }}</div>
    @endif
    </x-ui.on-time>
    @endif
</x-layout.student>
