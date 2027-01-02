{{-- One course card of the homepage: picture with the name, then one slim row (owner 2026-12-22, compact; the
     description is on the course page). A course with no class and no open registration is not a link. --}}
@php
    $regOpen = $course->registrationOpenAt();
    $hasLessons = $course->lessons_count > 0;
    $linked = $hasLessons || $regOpen;
    $free = min($course->free_lessons, $course->lessons_count);
@endphp
<{{ $linked ? 'a' : 'div' }} @if ($linked) href="{{ route('courses.show', $course) }}" @endif
    class="course-card group block rounded-2xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
    <div class="course-card-box flex h-full flex-col overflow-hidden rounded-2xl border border-line bg-card shadow-(--shadow-soft) {{ $linked ? 'group-hover:shadow-xl group-hover:border-brand/40' : '' }}">
        <div class="relative h-36">
            <x-course.cover :course="$course" sizes="(min-width: 1024px) 360px, (min-width: 640px) 50vw, 100vw" />
            <div class="relative h-full p-4 flex flex-col justify-between">
                <div class="flex items-start justify-between gap-2">
                    <span class="w-9 h-9 rounded-xl bg-black/35 ring-1 ring-white/25 text-white grid place-items-center">
                        <x-ui.icon :name="$course->icon()" class="w-5 h-5" />
                    </span>
                    @if ($regOpen)
                        <span class="rounded-full bg-amber-300 px-2.5 py-0.5 text-xs font-bold text-amber-950 shadow-sm flex items-center gap-1.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-800" aria-hidden="true"></span> {{ __('registration.open_badge') }}
                        </span>
                    @elseif ($course->is_free && $hasLessons)
                        <span class="rounded-full bg-white/95 px-2.5 py-0.5 text-xs font-bold text-emerald-800 shadow-sm">{{ __('public.courses_fully_free') }}</span>
                    @elseif ($free > 0)
                        <span class="rounded-full bg-white/95 px-2.5 py-0.5 text-xs font-bold text-emerald-800 shadow-sm flex items-center gap-1">
                            <x-ui.icon name="check" class="w-3.5 h-3.5" /> {{ __('public.courses_free', ['count' => bn($free)]) }}
                        </span>
                    @elseif (! $hasLessons)
                        <span class="rounded-full bg-black/50 ring-1 ring-white/25 px-2.5 py-0.5 text-xs font-semibold text-white">{{ __('public.courses_coming_soon') }}</span>
                    @endif
                </div>
                <h4 class="text-white text-xl font-black leading-snug drop-shadow-sm">{{ $course->title }}</h4>
            </div>
        </div>
        <div class="course-card-foot flex flex-1 min-h-12 items-center justify-between gap-3 px-4 py-2">
            @if ($hasLessons)
                <span class="flex items-center gap-1.5 text-xs font-medium text-muted">
                    <x-ui.icon name="lessons" class="w-4 h-4" /> {{ __('public.courses_lessons', ['count' => bn($course->lessons_count)]) }}
                </span>
            @elseif ($regOpen)
                <span class="min-w-0 text-xs font-medium text-muted">
                    {{ $course->class_starts_on ? __('registration.starts_on', ['date' => date_label($course->class_starts_on)]) : '' }}
                    @if ($course->discountPercent())
                        <span class="mt-0.5 flex flex-wrap items-center gap-x-2">
                            <span class="text-sm font-bold text-ink tabular-nums">{{ __('registration.fee_amount', ['amount' => bn(number_format($course->fee))]) }}</span>
                            @include('public.courses._offer', ['class' => ''])
                        </span>
                    @endif
                </span>
            @else
                <span class="text-xs text-muted">{{ __('public.courses_soon_note') }}</span>
            @endif
            @if ($linked)
                <span class="inline-flex shrink-0 items-center gap-1 rounded-full bg-brand px-3 py-1 text-xs font-semibold text-brand-ink">
                    {{ $hasLessons ? ($free > 0 ? __('public.courses_cta_free') : __('public.courses_cta')) : __('registration.cta') }}
                    <x-ui.icon name="chevron" class="course-card-arrow w-3.5 h-3.5" />
                </span>
            @endif
        </div>
    </div>
</{{ $linked ? 'a' : 'div' }}>
