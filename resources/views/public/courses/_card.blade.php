{{-- One course card of the homepage (owner 2026-12-19). A course with no class and no open registration is not a link. --}}
@php
    $regOpen = $course->registrationOpenAt();
    $hasLessons = $course->lessons_count > 0;
    $linked = $hasLessons || $regOpen;
    $free = min($course->free_lessons, $course->lessons_count);
@endphp
<{{ $linked ? 'a' : 'div' }} @if ($linked) href="{{ route('courses.show', $course) }}" @endif
    class="group relative flex flex-col overflow-hidden rounded-3xl border border-line bg-card shadow-(--shadow-soft) transition-all duration-300 {{ $linked ? 'hover:-translate-y-1 hover:shadow-xl hover:border-brand/40 focus-visible:outline-2 focus-visible:outline-brand' : '' }}">
    <div class="relative h-48 sm:h-52">
        <x-course.cover :course="$course" :zoom="$linked" />
        <div class="relative h-full p-5 flex flex-col justify-between">
            <div class="flex items-start justify-between gap-2">
                <span class="w-11 h-11 rounded-2xl bg-white/15 ring-1 ring-white/25 backdrop-blur-sm text-white grid place-items-center">
                    <x-ui.icon :name="$course->icon()" class="w-6 h-6" />
                </span>
                @if ($regOpen)
                    <span class="rounded-full bg-amber-300 px-3 py-1 text-xs font-bold text-amber-950 shadow-sm flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-800" aria-hidden="true"></span> {{ __('registration.open_badge') }}
                    </span>
                @elseif ($course->is_free && $hasLessons)
                    <span class="rounded-full bg-white/95 px-3 py-1 text-xs font-bold text-emerald-800 shadow-sm">{{ __('public.courses_fully_free') }}</span>
                @elseif ($free > 0)
                    <span class="rounded-full bg-white/95 px-3 py-1 text-xs font-bold text-emerald-800 shadow-sm flex items-center gap-1">
                        <x-ui.icon name="volume" class="w-3.5 h-3.5" /> {{ __('public.courses_free', ['count' => bn($free)]) }}
                    </span>
                @elseif (! $hasLessons)
                    <span class="rounded-full bg-black/40 ring-1 ring-white/25 backdrop-blur-sm px-3 py-1 text-xs font-semibold text-white">{{ __('public.courses_coming_soon') }}</span>
                @endif
            </div>
            <h4 class="text-white text-2xl font-black leading-snug drop-shadow-sm">{{ $course->title }}</h4>
        </div>
    </div>
    <div class="flex-1 flex flex-col justify-between p-5 pt-4">
        @if ($course->description)
            <p class="text-sm text-muted leading-relaxed line-clamp-2">{{ $course->description }}</p>
        @endif
        <div class="mt-4 flex items-center justify-between gap-3">
            @if ($hasLessons)
                <span class="flex items-center gap-1.5 text-xs font-medium text-muted">
                    <x-ui.icon name="lessons" class="w-4 h-4" /> {{ __('public.courses_lessons', ['count' => bn($course->lessons_count)]) }}
                </span>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand px-4 py-2 text-sm font-semibold text-brand-ink transition-transform group-hover:translate-x-0.5">
                    {{ $free > 0 ? __('public.courses_cta_free') : __('public.courses_cta') }}
                    <x-ui.icon name="chevron" class="w-4 h-4" />
                </span>
            @elseif ($regOpen)
                <span class="text-xs font-medium text-muted">{{ $course->class_starts_on ? __('registration.starts_on', ['date' => date_label($course->class_starts_on)]) : '' }}</span>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand px-4 py-2 text-sm font-semibold text-brand-ink transition-transform group-hover:translate-x-0.5">
                    {{ __('registration.cta') }} <x-ui.icon name="chevron" class="w-4 h-4" />
                </span>
            @else
                <span class="text-xs text-muted">{{ __('public.courses_soon_note') }}</span>
            @endif
        </div>
    </div>
</{{ $linked ? 'a' : 'div' }}>
