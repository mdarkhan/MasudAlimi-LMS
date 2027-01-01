{{-- The "take the whole course" card: register (guest), apply (student who must enrol), open (student with access).
     Staff see a one-line note. Needs $course and $access. --}}
@if ($access === 'staff')
    <p class="rounded-2xl border border-dashed border-line p-4 text-sm text-muted">{{ __('public.course_staff_note') }}</p>
@else
    <div class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-panel to-panel-2 p-5 sm:p-6 text-white shadow-(--shadow-soft)">
        <div class="absolute inset-0 geo-accent opacity-60" aria-hidden="true"></div>
        <div class="relative">
            @if ($course->requiresEnrollment() && $access !== 'student')
                {{-- A course that takes registrations (owner 2026-12-20) --}}
                @php $left = $course->seatsLeft(); $open = $course->registrationOpenAt(); @endphp
                {{-- Icon and fee on one row; no title or scholarship line (owner 2026-12-22); a countdown to the deadline (owner 2026-12-24) --}}
                <div class="flex items-center gap-3">
                    <span class="w-11 h-11 shrink-0 rounded-2xl bg-white/15 ring-1 ring-white/25 grid place-items-center"><x-ui.icon name="user-plus" class="w-6 h-6" /></span>
                    <h2 class="font-black leading-tight">
                        @if (! $open)<span class="block text-lg">{{ __('registration.closed_title') }}</span>@endif
                        @if ($course->hasFee())
                            <span @class(['block tabular-nums', 'text-3xl' => $open, 'text-xl' => ! $open])>{{ __('registration.fee_amount', ['amount' => bn(number_format($course->fee))]) }}</span>
                        @elseif ($open)
                            <span class="block text-lg">{{ __('registration.open_badge') }}</span>
                        @endif
                    </h2>
                </div>
                @if ($course->discountPercent())@include('public.courses._offer', ['class' => 'mt-2 text-sm', 'onPanel' => true])@endif
                @if ($open)
                    @foreach ($course->seatRows() as $row)
                        <div class="mt-4">
                            <div class="mb-1.5 text-sm font-semibold text-white/90">@include('public.courses._seat-line')</div>
                            <div class="h-2 rounded-full bg-white/20 overflow-hidden"><div class="h-full rounded-full bg-amber-300" style="width: {{ min(100, round(($row['total'] - $row['left']) / $row['total'] * 100)) }}%"></div></div>
                        </div>
                    @endforeach
                @endif
                @if ($open && $course->registration_closes_at)
                    @include('public.courses._countdown', ['until' => $course->registration_closes_at])
                @endif
                @if ($open || auth()->check())
                    <a href="{{ route('courses.register', $course) }}"
                       class="press mt-5 flex w-full items-center justify-center gap-2 rounded-xl bg-white px-4 py-2.5 font-bold text-emerald-900 hover:bg-white/90">
                        {{ $open ? ($left === 0 ? __('registration.cta_waitlist') : __('registration.cta')) : __('registration.my_status') }} <x-ui.icon name="chevron" class="w-4 h-4" />
                    </a>
                @else
                    <p class="mt-3 text-sm text-white/80">{{ __('registration.closed') }}</p>
                @endif
            @elseif ($course->is_free && ! ($joined ?? false))
                {{-- A free course: one click for a student, an account first for a guest (owner 2026-12-22) --}}
                <span class="w-11 h-11 rounded-2xl bg-white/15 ring-1 ring-white/25 grid place-items-center mb-4"><x-ui.icon name="user-plus" class="w-6 h-6" /></span>
                <h2 class="text-lg font-black">{{ __('public.course_free_title') }}</h2>
                <p class="mt-1 text-sm text-white/80 leading-relaxed">{{ $access === 'guest' ? __('public.course_free_text_guest') : __('public.course_free_text') }}</p>
                @if ($access === 'guest')
                    <a href="{{ route('courses.join', $course) }}" rel="nofollow"
                       class="press mt-5 flex w-full items-center justify-center gap-2 rounded-xl bg-white px-4 py-2.5 font-bold text-emerald-900 hover:bg-white/90">
                        <x-ui.icon name="user-plus" class="w-4 h-4" /> {{ __('public.course_free_signup') }}
                    </a>
                    <p class="mt-3 text-center text-sm text-white/80">
                        {{ __('public.course_have_account') }}
                        <a href="{{ route('courses.join', [$course, 'to' => 'login']) }}" rel="nofollow" class="tap font-semibold text-white underline underline-offset-2 hover:no-underline">{{ __('public.course_login') }}</a>
                    </p>
                @else
                    <form method="POST" action="{{ route('student.courses.join', $course) }}" class="mt-5">
                        @csrf
                        <button type="submit" class="press flex w-full items-center justify-center gap-2 rounded-xl bg-white px-4 py-2.5 font-bold text-emerald-900 hover:bg-white/90">{{ __('enrollment.join') }}</button>
                    </form>
                @endif
            @elseif ($access === 'student')
                <span class="w-11 h-11 rounded-2xl bg-white/15 ring-1 ring-white/25 grid place-items-center mb-4"><x-ui.icon name="check" class="w-6 h-6" /></span>
                <h2 class="text-lg font-black">{{ __('public.course_open_title') }}</h2>
                @if ($course->group_link)
                    <a href="{{ $course->group_link }}" target="_blank" rel="noopener"
                       class="press mt-4 flex w-full items-center justify-center gap-2 rounded-xl bg-white/15 ring-1 ring-white/30 px-4 py-2.5 font-bold text-white hover:bg-white/25">
                        <x-ui.icon name="group" class="w-4 h-4" /> {{ __('registration.join_group') }}
                    </a>
                @endif
                <a href="{{ route('student.courses.index', ['course' => $course->slug]) }}"
                   class="press mt-4 flex w-full items-center justify-center gap-2 rounded-xl bg-white px-4 py-2.5 font-bold text-emerald-900 hover:bg-white/90">
                    {{ __('public.course_open_cta') }} <x-ui.icon name="chevron" class="w-4 h-4" />
                </a>
            @else
                <span class="w-11 h-11 rounded-2xl bg-white/15 ring-1 ring-white/25 grid place-items-center mb-4"><x-ui.icon :name="$access === 'apply' ? 'courses' : 'user-plus'" class="w-6 h-6" /></span>
                <h2 class="text-lg font-black">{{ $access === 'apply' ? __('public.course_apply_title') : __('public.course_join_title') }}</h2>
                <p class="mt-1 text-sm text-white/80 leading-relaxed">{{ $access === 'apply' ? __('public.course_apply_text') : __('public.course_join_text') }}</p>
                <ul class="mt-4 space-y-2 text-sm">
                    @foreach (['audio', 'exams', 'progress'] as $benefit)
                        <li class="flex items-start gap-2"><x-ui.icon name="check" class="w-4 h-4 mt-0.5 shrink-0 text-emerald-300" />{{ __('public.course_join_benefit_'.$benefit) }}</li>
                    @endforeach
                </ul>
                @if ($access === 'apply')
                    <a href="{{ route('student.courses.index', ['enroll' => $course->id]) }}"
                       class="press mt-5 flex w-full items-center justify-center gap-2 rounded-xl bg-white px-4 py-2.5 font-bold text-emerald-900 hover:bg-white/90">
                        {{ __('public.course_apply') }}
                    </a>
                @else
                    <a href="{{ route('register') }}"
                       class="press mt-5 flex w-full items-center justify-center gap-2 rounded-xl bg-white px-4 py-2.5 font-bold text-emerald-900 hover:bg-white/90">
                        <x-ui.icon name="user-plus" class="w-4 h-4" /> {{ __('public.course_register') }}
                    </a>
                    <p class="mt-3 text-center text-sm text-white/80">
                        {{ __('public.course_have_account') }}
                        <a href="{{ route('login') }}" class="tap font-semibold text-white underline underline-offset-2 hover:no-underline">{{ __('public.course_login') }}</a>
                    </p>
                @endif
            @endif
        </div>
    </div>
@endif
