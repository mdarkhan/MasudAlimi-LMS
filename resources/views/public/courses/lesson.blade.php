{{-- A free class, open to anyone (owner 2026-12-19). Only reached for a lesson in Course::freeLessonIds(); a student
     who may take the course is sent to the full student lesson page instead. Nothing is recorded for guests. --}}
@php
    // A short note ("ভূমিকা") says nothing on its own in a search result, so it follows which class of which course this is.
    $written = \App\Support\StructuredData::plain((string) $lesson->description);
    $seoDescription = mb_strlen($written) >= 50 ? $written
        : trim(__('public.lesson_seo', ['course' => $course->title, 'no' => bn($position), 'lesson' => $lesson->title]).' '.$written);
@endphp
@push('head')
    {!! \App\Support\StructuredData::lesson($course, $lesson, $seoDescription) !!}
    {!! \App\Support\StructuredData::breadcrumbs([$course->title => route('courses.show', $course), $lesson->title => route('courses.lesson', [$course, $lesson])]) !!}
@endpush
<x-layout.public :title="$lesson->title.' — '.$course->title" :description="$seoDescription"
                 :canonical="route('courses.lesson', [$course, $lesson])" :ogImage="$course->coverUrl()">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 py-8 sm:py-10 space-y-6">
        <a href="{{ route('courses.show', $course) }}"
           class="group flex w-fit items-center gap-2 rounded-full border border-line bg-card py-2 pl-2.5 pr-4 text-sm font-semibold text-brand-strong shadow-(--shadow-soft) transition-colors hover:border-brand/40 hover:bg-brand-tint">
            <x-ui.icon name="chevron" class="w-5 h-5 rotate-180 transition-transform group-hover:-translate-x-0.5" /> {{ $course->title }}
        </a>

        <div class="grid gap-6 lg:grid-cols-[1fr_20rem] items-start">
            <div class="space-y-6 min-w-0">
                <x-ui.card>
                    <div class="flex flex-wrap items-center gap-2 mb-3">
                        <span class="rounded-full bg-emerald-50 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-200 px-2.5 py-0.5 text-xs font-bold">{{ __('public.course_free_badge') }}</span>
                        <span class="text-xs font-semibold text-muted tabular-nums">{{ __('public.course_lesson_of', ['position' => bn($position), 'total' => bn($total)]) }}</span>
                        @if ($lesson->date_label)<span class="text-xs text-muted flex items-center gap-1"><x-ui.icon name="calendar" class="w-3.5 h-3.5" />{{ $lesson->date_label }}</span>@endif
                        @if ($lesson->duration_label)<span class="text-xs text-muted flex items-center gap-1"><x-ui.icon name="clock" class="w-3.5 h-3.5" />{{ $lesson->duration_label }}</span>@endif
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-black text-ink">{{ $lesson->title }}</h1>
                    @if ($lesson->description)<p class="mt-2 text-sm text-muted leading-relaxed">{{ $lesson->description }}</p>@endif

                    @include('courses._lesson-media')
                </x-ui.card>

                @if (! empty($lesson->summary))
                    <x-ui.card>
                        <h2 class="font-bold text-ink mb-3">{{ __('public.course_summary') }}</h2>
                        <ul class="space-y-2">
                            @foreach ($lesson->summary as $point)
                                <li class="flex items-start gap-2 text-sm text-ink"><x-ui.icon name="check" class="w-4 h-4 text-brand mt-0.5 shrink-0" />{{ $point }}</li>
                            @endforeach
                        </ul>
                    </x-ui.card>
                @endif

                @if ($lesson->resources->isNotEmpty())
                    <x-ui.card>
                        <h2 class="font-bold text-ink mb-3">{{ __('public.course_resources') }}</h2>
                        @foreach ($lesson->resources as $res)
                            @if ($res->url)
                                <a href="{{ $res->url }}" target="_blank" rel="noopener"
                                   class="flex items-center gap-3 p-3 rounded-lg border border-line hover:border-brand/40 text-sm text-ink mb-2 transition-colors">
                                    <x-ui.icon name="book" class="w-4 h-4 text-brand shrink-0" /><span class="min-w-0">{!! resource_label_html($res->label) !!}</span>
                                </a>
                            @else
                                <div class="flex items-center gap-3 p-3 rounded-lg border border-dashed border-line text-sm text-muted mb-2">
                                    <x-ui.icon name="book" class="w-4 h-4 shrink-0" /><span class="min-w-0">{!! resource_label_html($res->label) !!}</span>
                                </div>
                            @endif
                        @endforeach
                    </x-ui.card>
                @endif

                {{-- Previous / next: the next class only when it is free too; otherwise the sign-up call. --}}
                <div class="flex flex-col sm:flex-row gap-3">
                    @if ($previousLesson)
                        <x-ui.button :href="route('courses.lesson', [$course, $previousLesson])" variant="secondary" class="min-w-0 flex-1 justify-start">
                            <x-ui.icon name="chevron" class="w-4 h-4 rotate-180" />
                            <span class="min-w-0 text-left">
                                <span class="block text-xs text-muted font-normal">{{ __('lessons.previous_lesson') }}</span>
                                <span class="block truncate">{{ $previousLesson->title }}</span>
                            </span>
                        </x-ui.button>
                    @endif
                    @if ($nextLesson && $nextIsFree)
                        <x-ui.button :href="route('courses.lesson', [$course, $nextLesson])" class="min-w-0 flex-1 justify-end">
                            <span class="min-w-0 text-right">
                                <span class="block text-xs text-brand-ink font-normal">{{ __('lessons.next_lesson') }}</span>
                                <span class="block truncate">{{ $nextLesson->title }}</span>
                            </span>
                            <x-ui.icon name="chevron" class="w-4 h-4" />
                        </x-ui.button>
                    @elseif ($nextLesson && $access !== 'staff')
                        <a href="#join" class="flex-1 flex items-center gap-3 rounded-xl border border-dashed border-brand/40 bg-brand-tint/50 px-4 py-2.5 text-sm text-ink hover:bg-brand-tint">
                            <x-ui.icon name="lock" class="w-4 h-4 text-brand shrink-0" />
                            <span class="min-w-0">
                                <span class="block text-xs text-muted">{{ __('public.course_next_locked') }}</span>
                                <span class="block truncate font-semibold">{{ $nextLesson->title }}</span>
                            </span>
                        </a>
                    @endif
                </div>
            </div>

            <aside id="join" class="lg:sticky lg:top-24 scroll-mt-24">
                @include('public.courses._join')
            </aside>
        </div>
    </div>
</x-layout.public>
