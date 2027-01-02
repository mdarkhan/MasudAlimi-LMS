{{-- Public course page (owner 2026-12-19): the first `free_lessons` classes open for anyone, the rest ask the visitor
     to register. $access: guest | student (every class → student lesson page) | apply | staff. --}}
@php
    $free = $freeIds->count();
    // Under the title only the first words (owner 2026-12-23); the full text is in the details below.
    $intro = $course->heroIntro();
    $introCut = $intro !== trim((string) $course->description);
    $classLink = fn ($lesson) => match (true) {
        $access === 'student' => route('student.courses.show', $lesson->slug),
        $lesson->activeLive()?->audience === 'public' => route('live.show', $lesson->activeLive()),
        $freeIds->has($lesson->id) => route('courses.lesson', [$course, $lesson]),
        default => null,
    };
@endphp
@php $seoDescription = $course->seoDescription(); @endphp
@push('head')
    {!! \App\Support\StructuredData::course($course, $seoDescription) !!}
    {!! \App\Support\StructuredData::breadcrumbs([$course->title => route('courses.show', $course)]) !!}
@endpush
<x-layout.public :title="$course->seoTitle()" :description="$seoDescription" :canonical="route('courses.show', $course)"
                 :ogImage="$course->coverUrl()">
    {{-- Hero --}}
    <section class="relative isolate overflow-hidden">
        <x-course.cover :course="$course" eager backdrop :blur="$intro !== '' || $course->requiresEnrollment()" class="-z-10" />
        <div class="max-w-5xl mx-auto px-4 sm:px-6 pt-8 pb-12 sm:pt-12 sm:pb-16">
            <a href="{{ route('home') }}#courses"
               class="group inline-flex items-center gap-2 rounded-full bg-black/35 ring-1 ring-white/25 backdrop-blur-sm py-1.5 pl-2 pr-4 text-sm font-semibold text-white hover:bg-black/50 transition-colors">
                <x-ui.icon name="chevron" class="w-5 h-5 rotate-180 transition-transform group-hover:-translate-x-0.5" /> {{ __('public.course_back') }}
            </a>
            <div class="mt-10 sm:mt-14 flex items-end gap-4">
                <span class="hidden sm:grid w-16 h-16 rounded-2xl bg-white/15 ring-1 ring-white/25 backdrop-blur-sm text-white place-items-center shrink-0">
                    <x-ui.icon :name="$course->icon()" class="w-8 h-8" />
                </span>
                <div class="min-w-0">
                    <h1 class="text-3xl sm:text-5xl font-black text-white leading-tight drop-shadow-sm">{{ $course->title }}</h1>
                    @if ($intro !== '')
                        <p class="mt-2 max-w-2xl text-white/85 leading-relaxed line-clamp-3">{{ $intro }}</p>
                    @endif
                </div>
            </div>
            <div class="mt-6 flex flex-wrap gap-2 text-sm">
                @if ($lessons->isNotEmpty())
                    <span class="rounded-full bg-black/35 ring-1 ring-white/20 backdrop-blur-sm px-3.5 py-1.5 font-semibold text-white flex items-center gap-1.5">
                        <x-ui.icon name="lessons" class="w-4 h-4" /> {{ __('public.courses_lessons', ['count' => bn($lessons->count())]) }}
                    </span>
                @endif
                @if ($course->is_free)
                    <span class="rounded-full bg-white/95 px-3.5 py-1.5 font-bold text-emerald-800 flex items-center gap-1.5">
                        <x-ui.icon name="check" class="w-4 h-4" /> {{ __('public.courses_fully_free') }}
                    </span>
                @endif
                @if ($free > 0)
                    <span class="rounded-full bg-white/95 px-3.5 py-1.5 font-bold text-emerald-800 flex items-center gap-1.5">
                        <x-ui.icon name="check" class="w-4 h-4" /> {{ __('public.course_free_summary', ['count' => bn($free)]) }}
                    </span>
                @endif
                @if ($course->registrationOpenAt())
                    <a href="{{ route('courses.register', $course) }}" class="rounded-full bg-amber-300 px-3.5 py-1.5 font-bold text-amber-950 flex items-center gap-1.5 hover:bg-amber-200">
                        <span class="relative flex w-2 h-2"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-amber-700 opacity-60"></span><span class="relative inline-flex w-2 h-2 rounded-full bg-amber-800"></span></span>
                        {{ __('registration.open_badge') }}
                    </a>
                @endif
            </div>
            @if ($course->requiresEnrollment())
                <div class="mt-5">@include('public.courses._facts', ['course' => $course, 'variant' => 'hero'])</div>
            @endif
        </div>
    </section>

    <div class="max-w-5xl mx-auto px-4 sm:px-6 py-8 sm:py-10">
        @if (session('signup_welcome'))
            <x-ui.alert type="success" class="mb-6">{{ __('public.course_welcome', ['roll' => bn(session('signup_welcome'))]) }}</x-ui.alert>
        @endif
        @error('course')<x-ui.alert type="error" class="mb-6">{{ $message }}</x-ui.alert>@enderror
        @if (session('error'))
            <x-ui.alert type="warning" class="mb-6">{{ session('error') }}</x-ui.alert>
        @endif

        {{-- The first heading has a row of its own, so on a wide screen the join card starts level with the box under it;
             on a phone the join card comes first (owner 2026-12-22). --}}
        @php
            $detailsHtml = $course->requiresEnrollment() ? $course->detailsHtml() : '';
            if ($detailsHtml === '' && $introCut) {
                $detailsHtml = \App\Support\PointList::toHtml($course->description);
            }
        @endphp
        <div class="grid gap-x-6 gap-y-4 grid-cols-[minmax(0,1fr)] lg:grid-cols-[minmax(0,1fr)_20rem] items-start">
            <h2 class="lg:col-start-1 lg:row-start-1 text-xl font-black text-ink flex items-center gap-2">
                <span class="w-1.5 h-6 rounded-full bg-brand" aria-hidden="true"></span>{{ $detailsHtml !== '' ? __('registration.details') : __('public.course_classes') }}
            </h2>
            {{-- Class list (and, for a course that takes registrations, its details first) --}}
            <section class="min-w-0 lg:col-start-1 lg:row-start-2">
                @if ($detailsHtml !== '')
                    <div class="mb-8 rounded-2xl border border-line bg-card p-5 sm:p-6">
                        <div class="rich-text reg-details reg-details--cols">{!! $detailsHtml !!}</div>
                    </div>
                @endif
                @if ($detailsHtml !== '')
                    <h2 class="text-xl font-black text-ink mb-4 flex items-center gap-2">
                        <span class="w-1.5 h-6 rounded-full bg-brand" aria-hidden="true"></span>{{ __('public.course_classes') }}
                    </h2>
                @endif
                @php $liveShown = $liveClasses->concat(collect($lessons instanceof \Illuminate\Contracts\Pagination\Paginator ? $lessons->items() : $lessons)->map(fn ($l) => $l->activeLive())->filter()); @endphp
                <x-ui.on-time name="classes" :watch="$liveShown" :every="$liveShown->contains->isAwaited() ? 60 : null">
                @if ($liveClasses->isNotEmpty())
                    <ul class="mb-6 space-y-3">@foreach ($liveClasses as $class)<li>@include('live._card')</li>@endforeach</ul>
                @endif
                @if ($lessons->isEmpty() && $liveClasses->isNotEmpty())
                @elseif ($lessons->isEmpty())
                    <x-ui.empty :title="$course->requiresEnrollment() ? __('registration.no_lessons_yet') : __('public.course_no_lessons')" />
                @else
                    <ol class="rounded-2xl border border-line bg-card divide-y divide-line overflow-hidden">
                        @foreach ($lessons as $i => $lesson)
                            @php $href = $classLink($lesson); $isFree = $freeIds->has($lesson->id); @endphp
                            <li>
                                <{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" @endif
                                   class="group flex items-center gap-3 sm:gap-4 px-4 py-3.5 {{ $href ? 'hover:bg-brand-tint/60 transition-colors' : '' }}">
                                    <span class="w-9 h-9 shrink-0 rounded-full grid place-items-center text-sm font-bold tabular-nums
                                                 {{ $href ? 'bg-brand-tint text-brand-strong group-hover:bg-brand group-hover:text-brand-ink transition-colors' : 'bg-line/50 text-muted' }}">
                                        {{ bn($i + 1) }}
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-semibold leading-snug {{ $href ? 'text-ink' : 'text-muted' }}">{{ $lesson->title }}</span>
                                        @if ($live = $lesson->activeLive())<span class="mt-1 block">@include('live._state', ['class' => $live])</span>@endif
                                        @if ($lesson->date_label || $lesson->duration_label)
                                            <span class="mt-0.5 flex flex-wrap gap-x-3 text-xs text-muted">
                                                @if ($lesson->date_label)<span class="flex items-center gap-1"><x-ui.icon name="calendar" class="w-3.5 h-3.5" />{{ $lesson->date_label }}</span>@endif
                                                @if ($lesson->duration_label)<span class="flex items-center gap-1"><x-ui.icon name="clock" class="w-3.5 h-3.5" />{{ $lesson->duration_label }}</span>@endif
                                            </span>
                                        @endif
                                    </span>
                                    @if ($href)
                                        @if ($isFree && $access !== 'student' && ! $course->is_free)
                                            <span class="hidden sm:inline rounded-full bg-emerald-50 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-200 px-2.5 py-0.5 text-xs font-bold">{{ __('public.course_free_badge') }}</span>
                                        @endif
                                        <span class="w-9 h-9 shrink-0 rounded-full bg-brand text-brand-ink grid place-items-center shadow-sm transition-transform group-hover:scale-105" title="{{ __('public.course_listen') }}">
                                            <svg viewBox="0 0 24 24" class="w-4 h-4 translate-x-px" fill="currentColor" aria-hidden="true"><path d="M8 5.5v13a1 1 0 0 0 1.5.86l10.5-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5Z"/></svg>
                                            <span class="sr-only">{{ __('public.course_listen') }}</span>
                                        </span>
                                    @else
                                        <a href="#join" class="w-9 h-9 shrink-0 rounded-full border border-line text-muted grid place-items-center hover:text-brand hover:border-brand/40" title="{{ __('public.course_locked_label') }}">
                                            <x-ui.icon name="lock" class="w-4 h-4" />
                                            <span class="sr-only">{{ __('public.course_locked_label') }}</span>
                                        </a>
                                    @endif
                                </{{ $href ? 'a' : 'div' }}>
                            </li>
                        @endforeach
                    </ol>
                @endif
                </x-ui.on-time>
            </section>

            {{-- Join card --}}
            <aside id="join" class="order-first mb-4 lg:order-none lg:mb-0 lg:col-start-2 lg:row-start-2 lg:sticky lg:top-24 scroll-mt-24">
                @include('public.courses._join')
            </aside>
        </div>
    </div>
</x-layout.public>
