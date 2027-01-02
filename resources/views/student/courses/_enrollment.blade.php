{{-- Courses with the student's own state, free and paid apart (owner 2026-12-22). A free course is joined and left with
     one click; a course that takes registrations links to its form; any other paid course keeps the one-line application. --}}
@foreach (['paid' => $panelCourses->where('is_free', false), 'free' => $panelCourses->where('is_free', true)] as $kind => $group)
    @continue($group->isEmpty())
    <section class="mb-8" aria-labelledby="enroll-{{ $kind }}">
        <div class="flex items-start gap-3 mb-4">
            <div class="w-10 h-10 rounded-xl bg-brand-tint text-brand grid place-items-center shrink-0"><x-ui.icon :name="$kind === 'free' ? 'lessons' : 'courses'" class="w-5 h-5" /></div>
            <div>
                <h2 id="enroll-{{ $kind }}" class="font-bold text-ink">{{ $kind === 'free' ? __('courses.section_free') : __('enrollment.heading') }}</h2>
                <p class="text-sm text-muted">{{ $kind === 'free' ? __('enrollment.free_intro') : __('enrollment.intro') }}</p>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($group as $course)
                @php
                    $isEnrolled = array_key_exists($course->id, $enrolled);
                    $mode = $enrolled[$course->id] ?? null;
                    $req = $requests->get($course->id);
                    $open = ! $course->is_free && ! $isEnrolled && in_array($course->id, $openIds, true);   // an ordinary course, open without enrolling
                    $pending = ! $course->is_free && ! $isEnrolled && $req?->isOpen();
                    $rejected = ! $course->is_free && ! $isEnrolled && $req?->status === \App\Models\CourseEnrollmentRequest::REJECTED;
                    $focus = $focusCourse === $course->id && ! $isEnrolled;
                    $progress = $isEnrolled ? ($panelProgress[$course->id] ?? null) : null;
                @endphp
                <div id="course-{{ $course->id }}" @class([
                    'bg-card border rounded-(--radius-card) shadow-(--shadow-soft) p-5 flex flex-col',
                    'border-brand ring-4 ring-brand/15' => $focus,
                    'border-line' => ! $focus,
                ])>
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="font-bold text-ink">{{ $course->title }}</h3>
                        @if ($isEnrolled)
                            <x-ui.badge color="brand"><x-ui.icon name="check" class="w-3 h-3" /> {{ $course->is_free ? __('enrollment.joined_badge') : __('enrollment.enrolled') }}</x-ui.badge>
                        @elseif ($course->is_free)
                            <x-ui.badge color="success">{{ __('enrollment.free_badge') }}</x-ui.badge>
                        @elseif ($open)
                        @elseif ($pending)
                            <x-ui.badge color="warning">{{ __('enrollment.status_'.$req->status) }}</x-ui.badge>
                        @elseif ($rejected)
                            <x-ui.badge color="danger">{{ __('enrollment.rejected') }}</x-ui.badge>
                        @else
                            <x-ui.badge color="neutral"><x-ui.icon name="lock" class="w-3 h-3" /> {{ __('enrollment.locked') }}</x-ui.badge>
                        @endif
                    </div>
                    @if ($course->description)
                        <p class="mt-1.5 text-sm text-muted line-clamp-3">{{ $course->description }}</p>
                    @endif
                    @if ($mode)
                        <p class="mt-2 text-sm text-muted">{{ __('registration.attendance') }}: <span class="font-semibold text-ink">{{ __('registration.attendance_'.$mode) }}</span></p>
                    @endif
                    @if ($progress && $progress['total'] > 0)
                        <p class="mt-3 text-xs text-muted">{{ __('lessons.course_progress', ['done' => bn($progress['completed']), 'total' => bn($progress['total'])]) }}</p>
                        <div class="mt-1 h-1.5 rounded-full bg-line/60 overflow-hidden"><div class="h-full rounded-full bg-brand" style="width: {{ $progress['percent'] }}%"></div></div>
                    @endif

                    <div class="mt-auto pt-4 space-y-2">
                        @if ($isEnrolled)
                            <x-ui.button :href="route('student.lessons.index', ['course' => $course->slug])" variant="secondary" size="sm" class="w-full">{{ __('enrollment.open_course') }}</x-ui.button>
                            @if ($course->is_free)
                                <form method="POST" action="{{ route('student.courses.leave', $course) }}" class="text-center" data-confirm="{{ __('enrollment.leave_confirm', ['course' => $course->title]) }}">
                                    @csrf @method('DELETE')
                                    <x-ui.button type="submit" size="sm" variant="danger-outline" class="w-full">{{ __('enrollment.leave') }}</x-ui.button>
                                </form>
                            @endif
                        @elseif ($course->is_free)
                            <form method="POST" action="{{ route('student.courses.join', $course) }}">
                                @csrf
                                <x-ui.button type="submit" size="sm" class="w-full">{{ __('enrollment.join') }}</x-ui.button>
                            </form>
                            @if (in_array($course->id, $openIds, true))
                                <p class="text-center"><a href="{{ route('student.lessons.index', ['course' => $course->slug]) }}" class="tap text-xs font-semibold text-brand hover:underline">{{ __('enrollment.open_course') }}</a></p>
                            @endif
                        @elseif ($open)
                            <x-ui.button :href="route('student.lessons.index', ['course' => $course->slug])" variant="secondary" size="sm" class="w-full">{{ __('enrollment.open_course') }}</x-ui.button>
                        @elseif ($pending)
                            <p class="text-xs text-muted">{{ __('enrollment.pending_hint', ['date' => date_label($req->created_at)]) }}</p>
                        @else
                            @if ($rejected && $req->decision_note)
                                <p class="text-xs text-muted">{{ __('enrollment.note') }}: {{ $req->decision_note }}</p>
                            @endif
                            @if ($course->requiresEnrollment())
                                @if ($course->registrationOpenAt())
                                    <x-ui.button :href="route('courses.register', $course)" size="sm" class="w-full">{{ __('registration.cta') }}</x-ui.button>
                                @else
                                    <p class="text-xs text-muted">{{ __('registration.closed_short') }}</p>
                                @endif
                            @else
                                <form method="POST" action="{{ route('student.courses.apply', $course) }}" class="space-y-2" x-data="{ open: {{ $focusCourse === $course->id ? 'true' : 'false' }} }">
                                    @csrf
                                    <div x-show="open" x-cloak>
                                        <textarea name="message" rows="2" maxlength="500" placeholder="{{ __('enrollment.message_ph') }}"
                                                  class="w-full rounded-xl bg-surface-raised border border-line px-3 py-2 text-base sm:text-sm outline-none focus:border-brand"></textarea>
                                    </div>
                                    <x-ui.button type="button" size="sm" class="w-full" x-show="! open" x-on:click="open = true">{{ $rejected ? __('enrollment.apply_again') : __('enrollment.apply') }}</x-ui.button>
                                    <x-ui.button type="submit" size="sm" class="w-full" x-show="open" x-cloak>{{ __('enrollment.send') }}</x-ui.button>
                                </form>
                            @endif
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </section>
@endforeach
