{{-- The "take the whole course" card: register (guest), apply (student who must enrol), open (student with access).
     Staff see a one-line note. Needs $course and $access. --}}
@if ($access === 'staff')
    <p class="rounded-2xl border border-dashed border-line p-4 text-sm text-muted">{{ __('public.course_staff_note') }}</p>
@else
    <div class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-panel to-panel-2 p-5 sm:p-6 text-white shadow-(--shadow-soft)">
        <div class="absolute inset-0 geo-accent opacity-60" aria-hidden="true"></div>
        <div class="relative">
            @if ($access === 'student')
                <span class="w-11 h-11 rounded-2xl bg-white/15 ring-1 ring-white/25 grid place-items-center mb-4"><x-ui.icon name="check" class="w-6 h-6" /></span>
                <h3 class="text-lg font-black">{{ __('public.course_open_title') }}</h3>
                <a href="{{ route('student.courses.index', ['course' => $course->slug]) }}"
                   class="press mt-4 flex w-full items-center justify-center gap-2 rounded-xl bg-white px-4 py-2.5 font-bold text-emerald-900 hover:bg-white/90">
                    {{ __('public.course_open_cta') }} <x-ui.icon name="chevron" class="w-4 h-4" />
                </a>
            @else
                <span class="w-11 h-11 rounded-2xl bg-white/15 ring-1 ring-white/25 grid place-items-center mb-4"><x-ui.icon :name="$access === 'apply' ? 'courses' : 'user-plus'" class="w-6 h-6" /></span>
                <h3 class="text-lg font-black">{{ $access === 'apply' ? __('public.course_apply_title') : __('public.course_join_title') }}</h3>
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
                        <a href="{{ route('login') }}" class="font-semibold text-white underline underline-offset-2 hover:no-underline">{{ __('public.course_login') }}</a>
                    </p>
                @endif
            @endif
        </div>
    </div>
@endif
