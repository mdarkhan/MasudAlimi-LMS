{{-- Self-signed-up students: every published course with its enrolment state and an "apply" form. --}}
<section class="mb-8" aria-labelledby="enroll-heading">
    <div class="flex items-start gap-3 mb-4">
        <div class="w-10 h-10 rounded-xl bg-brand-tint text-brand grid place-items-center shrink-0"><x-ui.icon name="courses" class="w-5 h-5" /></div>
        <div>
            <h2 id="enroll-heading" class="font-bold text-ink">{{ __('enrollment.heading') }}</h2>
            <p class="text-sm text-muted">{{ __('enrollment.intro') }}</p>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($panelCourses as $course)
            @php
                $enrolled = in_array($course->id, $allowed, true);
                $req = $requests->get($course->id);
                $pending = ! $enrolled && $req?->isOpen();
                $rejected = ! $enrolled && $req?->status === \App\Models\CourseEnrollmentRequest::REJECTED;
            @endphp
            <div id="course-{{ $course->id }}" @class([
                'bg-card border rounded-(--radius-card) shadow-(--shadow-soft) p-5 flex flex-col',
                'border-brand ring-4 ring-brand/15' => $focusCourse === $course->id && ! $enrolled,
                'border-line' => ! ($focusCourse === $course->id && ! $enrolled),
            ])>
                <div class="flex items-start justify-between gap-2">
                    <h3 class="font-bold text-ink">{{ $course->title }}</h3>
                    @if ($enrolled)
                        <x-ui.badge color="brand"><x-ui.icon name="check" class="w-3 h-3" /> {{ __('enrollment.enrolled') }}</x-ui.badge>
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

                <div class="mt-auto pt-4">
                    @if ($enrolled)
                        <x-ui.button :href="route('student.courses.index', ['course' => $course->slug])" variant="secondary" size="sm" class="w-full">{{ __('enrollment.open_course') }}</x-ui.button>
                    @elseif ($pending)
                        <p class="text-xs text-muted">{{ __('enrollment.pending_hint', ['date' => bn($req->created_at->format('d/m/Y'))]) }}</p>
                    @else
                        @if ($rejected && $req->decision_note)
                            <p class="text-xs text-muted mb-2">{{ __('enrollment.note') }}: {{ $req->decision_note }}</p>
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
