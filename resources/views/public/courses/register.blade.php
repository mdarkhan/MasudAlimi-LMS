{{-- Course registration (owner 2026-12-20, round 2 2026-12-21).
     $state: guest | staff | enrolled | waiting | closed | not_for_you | form.
     Steps: 1 account → 2 registration (+ fee) → 3 staff check → the course opens. --}}
@php
    $step = match ($state) { 'guest' => 1, 'form', 'closed', 'not_for_you' => 2, 'waiting' => 3, 'enrolled' => 4, default => 0 };
    $methods = \App\Models\CourseEnrollmentRequest::PAYMENT_METHODS;
    $fee = (int) $course->fee;
    $askGender = $user?->isStudent() && $user->gender === null && $course->needsGender();
    $firstAccount = $accounts->first()?->id;   // the first way to pay is shown (and chosen) first
    $detailsHtml = $course->detailsHtml();
    $num = 'grid place-items-center w-7 h-7 rounded-full bg-brand text-brand-ink text-sm font-bold shrink-0';
@endphp
<x-layout.public :title="__('registration.title', ['course' => $course->title])" :canonical="route('courses.register', $course)"
                 :ogImage="$course->coverUrl()" :description="$course->description">
    <section class="relative isolate overflow-hidden">
        <x-course.cover :course="$course" eager class="-z-10" />
        <div class="max-w-5xl mx-auto px-4 sm:px-6 pt-8 pb-10 sm:pt-10 sm:pb-12">
            <a href="{{ route('courses.show', $course) }}"
               class="group inline-flex items-center gap-2 rounded-full bg-white/15 ring-1 ring-white/25 backdrop-blur-sm py-1.5 pl-2 pr-4 text-sm font-semibold text-white hover:bg-white/25 transition-colors">
                <x-ui.icon name="chevron" class="w-5 h-5 rotate-180 transition-transform group-hover:-translate-x-0.5" /> {{ __('registration.back_to_course') }}
            </a>
            <p class="mt-8 text-sm font-bold text-emerald-200">{{ __('registration.kicker') }}</p>
            <h1 class="mt-1 text-3xl sm:text-4xl font-black text-white leading-tight drop-shadow-sm">{{ $course->title }}</h1>
            <div class="mt-6">@include('public.courses._facts', ['course' => $course, 'variant' => 'hero'])</div>
        </div>
    </section>

    <div class="max-w-5xl mx-auto px-4 sm:px-6 py-8 sm:py-10">
        {{-- Steps --}}
        @if ($step > 0)
            <ol class="mb-8 grid grid-cols-3 gap-2 sm:gap-4" aria-label="{{ __('registration.steps_label') }}">
                @foreach ([1 => 'step_account', 2 => 'step_form', 3 => 'step_check'] as $n => $key)
                    @php $done = $step > $n; $now = $step === $n; @endphp
                    <li class="flex items-center gap-2 sm:gap-3 rounded-2xl border px-3 py-2.5 {{ $now ? 'border-brand bg-brand-tint/60' : 'border-line bg-card' }}" @if ($now) aria-current="step" @endif>
                        <span class="grid place-items-center w-7 h-7 shrink-0 rounded-full text-xs font-bold {{ $done || $now ? 'bg-brand text-brand-ink' : 'bg-line/60 text-muted' }}">
                            @if ($done)<x-ui.icon name="check" class="w-4 h-4" />@else{{ bn($n) }}@endif
                        </span>
                        <span class="text-xs sm:text-sm font-semibold leading-tight {{ $now || $done ? 'text-ink' : 'text-muted' }}">{{ __('registration.'.$key) }}</span>
                    </li>
                @endforeach
            </ol>
        @endif

        @if (session('success'))
            <x-ui.alert type="success" class="mb-6">{{ session('success') }}</x-ui.alert>
        @endif
        @if (session('signup_welcome'))
            <x-ui.alert type="success" class="mb-6">{{ __('registration.welcome', ['roll' => bn(session('signup_welcome'))]) }}</x-ui.alert>
        @endif
        @error('course')<x-ui.alert type="error" class="mb-6">{{ $message }}</x-ui.alert>@enderror

        <div class="grid gap-6 lg:grid-cols-[1fr_20rem] items-start">
            <div class="min-w-0">
                @if ($state === 'guest')
                    <x-ui.card>
                        <h2 class="text-xl font-black text-ink">{{ __('registration.guest_title') }}</h2>
                        <p class="mt-1.5 text-muted leading-relaxed">{{ __('registration.guest_text') }}</p>
                        <div class="mt-5 grid gap-3 sm:grid-cols-2">
                            <x-ui.button :href="route('register')" class="w-full"><x-ui.icon name="user-plus" class="w-4 h-4" /> {{ __('registration.guest_signup') }}</x-ui.button>
                            <x-ui.button :href="route('login')" variant="secondary" class="w-full"><x-ui.icon name="login" class="w-4 h-4" /> {{ __('registration.guest_login') }}</x-ui.button>
                        </div>
                        @if (\App\Http\Controllers\Auth\GoogleAuthController::enabled())
                            <div class="mt-3">@include('auth.partials.google-button')</div>
                        @endif
                        <p class="mt-4 text-xs text-muted">{{ __('registration.guest_back_hint') }}</p>
                    </x-ui.card>

                @elseif ($state === 'staff')
                    <x-ui.card>
                        <p class="text-muted">{{ __('registration.staff_note') }}</p>
                        <x-ui.button :href="route('admin.enrollment-requests.index', ['course' => $course->id])" class="mt-4">{{ __('registration.staff_open') }}</x-ui.button>
                    </x-ui.card>

                @elseif ($state === 'enrolled')
                    <x-ui.card class="!border-brand/40">
                        <span class="grid place-items-center w-12 h-12 rounded-2xl bg-brand text-brand-ink mb-4"><x-ui.icon name="check" class="w-6 h-6" /></span>
                        <h2 class="text-xl font-black text-ink">{{ __('registration.enrolled_title') }}</h2>
                        <p class="mt-1.5 text-muted">{{ __('registration.enrolled_text') }}</p>
                        <div class="mt-5 flex flex-wrap gap-3">
                            @if ($course->group_link)
                                <x-ui.button :href="$course->group_link" target="_blank" rel="noopener"><x-ui.icon name="group" class="w-4 h-4" /> {{ __('registration.join_group') }}</x-ui.button>
                            @endif
                            <x-ui.button :href="route('student.courses.index', ['course' => $course->slug])" variant="secondary">{{ __('registration.open_course') }}</x-ui.button>
                        </div>
                    </x-ui.card>

                @elseif ($state === 'waiting')
                    <x-ui.card>
                        <div class="flex items-start gap-3">
                            <span class="grid place-items-center w-11 h-11 shrink-0 rounded-2xl bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-200"><x-ui.icon name="clock" class="w-5 h-5" /></span>
                            <div>
                                <h2 class="text-lg font-black text-ink">{{ __('registration.waiting_title_'.$existing->status) }}</h2>
                                <p class="mt-1 text-sm text-muted leading-relaxed">{{ __('registration.waiting_text_'.($existing->scholarship && blank($existing->trx_id) && $existing->status === 'pending' ? 'scholarship' : $existing->status)) }}</p>
                            </div>
                        </div>
                        @php $row = 'flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2.5'; @endphp
                        <dl class="mt-5 divide-y divide-line rounded-2xl border border-line bg-surface-raised/50 text-sm">
                            <div class="{{ $row }}"><dt class="text-muted">{{ __('registration.sent_on') }}</dt><dd class="font-semibold">{{ dt_label($existing->updated_at) }}</dd></div>
                            <div class="{{ $row }}"><dt class="text-muted">{{ __('registration.phone') }}</dt><dd class="font-semibold tabular-nums" dir="ltr">{{ $existing->phone }}</dd></div>
                            @if ($existing->attendanceMode())
                                <div class="{{ $row }}"><dt class="text-muted">{{ __('registration.attendance') }}</dt><dd class="font-semibold">{{ __('registration.attendance_'.$existing->attendanceMode()) }}</dd></div>
                            @endif
                            @if ($existing->scholarship)
                                <div class="{{ $row }}"><dt class="text-muted">{{ __('registration.scholarship_requested') }}</dt>
                                    <dd class="font-semibold tabular-nums">{{ bn($existing->scholarship_percent ?? 100) }}%
                                        @if ($existing->scholarship_granted !== null)<span class="text-brand"> · {{ __('registration.scholarship_granted_short', ['p' => bn($existing->scholarship_granted)]) }}</span>@endif</dd></div>
                            @endif
                            @if ($existing->trx_id)
                                <div class="{{ $row }}"><dt class="text-muted">{{ __('registration.pay_channel') }}</dt>
                                    <dd class="flex flex-wrap gap-1.5">
                                        @if ($existing->account)<x-payment.badge :kind="$existing->account->kind" size="sm" :label="$existing->account->label" />@endif
                                        @unless ($existing->sameChannel())<x-payment.badge :kind="$existing->payment_method" size="sm" :label="$existing->methodLabel()" />@endunless
                                    </dd></div>
                                @unless ($existing->isCash())
                                    <div class="{{ $row }}"><dt class="text-muted">{{ __('registration.payer_number') }}</dt><dd class="font-semibold tabular-nums" dir="ltr">{{ $existing->payer_number }}</dd></div>
                                @endunless
                                <div class="{{ $row }}"><dt class="text-muted">{{ $existing->refLabel() }}</dt><dd class="font-mono font-bold tracking-wide" dir="ltr">{{ $existing->trx_id }}</dd></div>
                                <div class="{{ $row }}"><dt class="text-muted">{{ __('registration.amount') }}</dt><dd class="font-bold tabular-nums">৳ {{ bn(number_format((int) $existing->amount)) }}</dd></div>
                                <div class="{{ $row }}"><dt class="text-muted">{{ __('registration.paid_on') }}</dt><dd class="font-semibold">{{ date_label($existing->paid_on) }}</dd></div>
                            @endif
                        </dl>
                        <p class="mt-4 text-xs text-muted">{{ __('registration.waiting_hint') }}</p>
                    </x-ui.card>

                @elseif ($state === 'pay')
                    @php $due = (int) $existing->amountDue(); @endphp
                    <div class="space-y-5">
                        <x-ui.card class="!border-brand/40">
                            <div class="flex items-start gap-3">
                                <span class="grid place-items-center w-11 h-11 shrink-0 rounded-2xl bg-brand text-brand-ink"><x-ui.icon name="check" class="w-5 h-5" /></span>
                                <div>
                                    <h2 class="text-lg font-black text-ink">{{ __('registration.pay_title') }}</h2>
                                    <p class="mt-1 text-sm text-muted leading-relaxed">{{ __('registration.pay_text', ['p' => bn($existing->scholarship_granted)]) }}</p>
                                    @if ($existing->decision_note)<p class="mt-2 text-sm text-ink">{{ __('enrollment.note') }}: {{ $existing->decision_note }}</p>@endif
                                </div>
                            </div>
                            <dl class="mt-5 grid grid-cols-3 gap-2 text-center">
                                <div class="rounded-xl bg-surface-raised border border-line px-2 py-2"><dt class="text-[11px] text-muted">{{ __('registration.fact_fee') }}</dt><dd class="font-bold tabular-nums">৳ {{ bn(number_format((int) $existing->course_fee)) }}</dd></div>
                                <div class="rounded-xl bg-surface-raised border border-line px-2 py-2"><dt class="text-[11px] text-muted">{{ __('registration.scholarship_granted') }}</dt><dd class="font-bold tabular-nums">{{ bn($existing->scholarship_granted) }}%</dd></div>
                                <div class="rounded-xl bg-brand-tint/70 border border-brand/25 px-2 py-2"><dt class="text-[11px] text-muted">{{ __('registration.fee_payable') }}</dt><dd class="font-black text-brand-strong tabular-nums">৳ {{ bn(number_format($due)) }}</dd></div>
                            </dl>
                        </x-ui.card>
                        <form method="POST" action="{{ route('student.courses.pay', $course) }}" novalidate
                              x-data="{ account: @js((int) old('payment_account_id', $firstAccount)), method: @js(old('payment_method', 'bkash')) }">
                            @csrf
                            @if ($errors->any() && ! $errors->has('course'))
                                <x-ui.alert type="error" class="mb-4">{{ __('registration.fix_errors') }}</x-ui.alert>
                            @endif
                            <x-ui.card>
                                @include('public.courses._pay_fields', ['due' => $due])
                                <x-ui.button type="submit" size="lg" class="mt-5 w-full sm:w-auto">{{ __('registration.pay_submit') }}</x-ui.button>
                            </x-ui.card>
                        </form>
                    </div>

                @elseif ($state === 'closed')
                    <x-ui.card>
                        <h2 class="text-lg font-black text-ink">{{ __('registration.closed_title') }}</h2>
                        <p class="mt-1 text-muted">{{ __('registration.closed') }}</p>
                        @if ($existing?->status === \App\Models\CourseEnrollmentRequest::REJECTED && $existing->decision_note)
                            <p class="mt-3 text-sm text-muted">{{ __('enrollment.note') }}: {{ $existing->decision_note }}</p>
                        @endif
                    </x-ui.card>

                @elseif ($state === 'not_for_you')
                    <x-ui.card>
                        <h2 class="text-lg font-black text-ink">{{ __('registration.not_for_you_title') }}</h2>
                        <p class="mt-1 text-muted">{{ __('registration.only_'.$course->onlyGender()) }}</p>
                        <p class="mt-3 text-xs text-muted">{{ __('registration.not_for_you_hint') }}</p>
                    </x-ui.card>

                @else
                    {{-- The form --}}
                    <form method="POST" action="{{ route('student.courses.register', $course) }}" class="space-y-5" novalidate
                          x-data="{
                              attendance: @js(old('attendance', '')),
                              scholarship: @js((bool) old('scholarship')),
                              percent: @js((int) old('scholarship_percent', 100)),
                              account: @js((int) old('payment_account_id', $firstAccount)),
                              method: @js(old('payment_method', 'bkash')),
                          }">
                        @csrf
                        @if ($existing?->status === \App\Models\CourseEnrollmentRequest::REJECTED)
                            <x-ui.alert type="warning">{{ __('registration.rejected_before') }}@if ($existing->decision_note) — {{ $existing->decision_note }}@endif</x-ui.alert>
                        @endif
                        @if ($seatsLeft === 0)
                            <x-ui.alert type="warning">{{ __('registration.full_waitlist') }}</x-ui.alert>
                        @endif
                        @if ($errors->any() && ! $errors->has('course'))
                            <x-ui.alert type="error">{{ __('registration.fix_errors') }}</x-ui.alert>
                        @endif

                        {{-- 1. You --}}
                        <x-ui.card>
                            <h2 class="font-black text-ink text-lg mb-4 flex items-center gap-2"><span class="{{ $num }}">{{ bn(1) }}</span>{{ __('registration.section_you') }}</h2>
                            <div class="flex flex-col sm:flex-row gap-4 rounded-2xl border border-line bg-surface-raised/60 p-4">
                                <div class="shrink-0 self-start rounded-2xl bg-gradient-to-br from-brand to-brand-strong px-4 py-3 text-brand-ink shadow-sm text-center min-w-24">
                                    <p class="text-[11px] font-semibold opacity-85">{{ __('registration.your_roll') }}</p>
                                    <p class="text-3xl font-black tabular-nums leading-tight">{{ bn($user->roll) }}</p>
                                </div>
                                <dl class="min-w-0 flex-1 grid gap-3 sm:grid-cols-2 text-sm">
                                    <div class="sm:col-span-2"><dt class="text-xs text-muted">{{ __('registration.name') }}</dt><dd class="font-bold text-ink text-base">{{ $user->display_name }}</dd></div>
                                    <div><dt class="text-xs text-muted">{{ __('registration.guardian') }}</dt><dd class="font-semibold text-ink">{{ $user->guardian_display_name ?: '—' }}</dd></div>
                                    @if ($user->email)<div class="min-w-0"><dt class="text-xs text-muted">{{ __('registration.email') }}</dt><dd class="font-semibold text-ink truncate" dir="ltr">{{ $user->email }}</dd></div>@endif
                                    @if ($user->gender)<div><dt class="text-xs text-muted">{{ __('registration.gender') }}</dt><dd class="font-semibold text-ink">{{ __('registration.gender_'.$user->gender) }}</dd></div>@endif
                                </dl>
                            </div>

                            @if ($askGender)
                                <fieldset class="mt-4">
                                    <legend class="text-sm font-medium text-ink mb-2">{{ __('registration.gender') }} <span class="text-rose-600">*</span></legend>
                                    <div class="grid grid-cols-2 gap-2 max-w-sm">
                                        @foreach (\App\Models\User::GENDERS as $g)
                                            <label class="press cursor-pointer rounded-xl border border-line bg-card px-3 py-2.5 text-center text-sm font-semibold has-[:checked]:border-brand has-[:checked]:bg-brand-tint has-[:checked]:text-brand-strong">
                                                <input type="radio" name="gender" value="{{ $g }}" @checked(old('gender') === $g) class="sr-only" required>{{ __('registration.gender_'.$g) }}
                                            </label>
                                        @endforeach
                                    </div>
                                    <p class="mt-1 text-xs text-muted">{{ __('registration.gender_once') }}</p>
                                    @error('gender')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                                </fieldset>
                            @endif

                            <div class="mt-4 max-w-md">
                                <x-ui.field :label="__('registration.phone')" name="phone" :required="true" :hint="__('registration.phone_hint')">
                                    <x-ui.input name="phone" type="tel" inputmode="tel" dir="ltr" maxlength="30" required :value="old('phone', $user->phone)" placeholder="01XXXXXXXXX" />
                                </x-ui.field>
                            </div>
                        </x-ui.card>

                        @if ($course->attendance_choice)
                            {{-- 2. Online or offline (owner 2026-12-22) --}}
                            <x-ui.card>
                                <h2 class="font-black text-ink text-lg mb-1 flex items-center gap-2"><span class="{{ $num }}">{{ bn(2) }}</span>{{ __('registration.section_attendance') }}</h2>
                                <p class="text-sm text-muted mb-4">{{ $course->online_needs_reason ? __('registration.attendance_intro_reason') : __('registration.attendance_intro') }}</p>
                                <div class="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="{{ __('registration.section_attendance') }}">
                                    @foreach (\App\Models\Course::ATTENDANCES as $a)
                                        <label class="press cursor-pointer rounded-xl border px-4 py-3" :class="attendance === '{{ $a }}' ? 'border-brand bg-brand text-brand-ink' : 'border-line bg-card text-ink hover:border-brand/40'">
                                            <input type="radio" name="attendance" value="{{ $a }}" x-model="attendance" class="sr-only" required>
                                            <span class="flex items-center gap-2 font-bold"><x-ui.icon :name="$a === 'online' ? 'video' : 'location'" class="w-4 h-4" /> {{ __('registration.attendance_'.$a) }}</span>
                                            <span class="mt-0.5 block text-xs opacity-85">{{ __('registration.attendance_'.$a.'_hint') }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('attendance')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                                @if ($course->online_needs_reason)
                                    <div x-show="attendance === 'online'" x-cloak class="mt-4">
                                        <x-ui.field :label="__('registration.attendance_reason')" name="attendance_reason" :required="true" :hint="__('registration.attendance_reason_hint')">
                                            <x-ui.textarea name="attendance_reason" rows="3" maxlength="500" placeholder="{{ __('registration.attendance_reason_ph') }}">{{ old('attendance_reason') }}</x-ui.textarea>
                                        </x-ui.field>
                                    </div>
                                @endif
                            </x-ui.card>
                        @endif

                        @if ($course->hasFee())
                            {{-- Fee --}}
                            <x-ui.card>
                                <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
                                    <h2 class="font-black text-ink text-lg flex items-center gap-2"><span class="{{ $num }}">{{ bn($course->attendance_choice ? 3 : 2) }}</span>{{ __('registration.section_fee') }}</h2>
                                    <div class="rounded-2xl bg-brand-tint/70 border border-brand/25 px-4 py-2 text-right">
                                        <p class="text-[11px] text-muted">{{ __('registration.fee_payable') }}</p>
                                        <p class="text-2xl font-black text-brand-strong tabular-nums">৳ {{ bn(number_format($fee)) }}</p>
                                        <p class="text-[11px] text-muted" x-show="scholarship" x-cloak>{{ __('registration.fee_after_scholarship') }}</p>
                                    </div>
                                </div>

                                {{-- A scholarship request carries no payment: switched off (not sent) while the box is ticked. --}}
                                <fieldset x-show="! scholarship" :disabled="scholarship" class="min-w-0">
                                    @include('public.courses._pay_fields', ['due' => $fee])
                                </fieldset>

                                {{-- Scholarship --}}
                                <div class="mt-5 rounded-2xl border border-dashed border-line p-4" :class="scholarship && 'border-solid border-amber-400/60 bg-amber-50/60 dark:bg-amber-500/5'">
                                    <label class="flex items-start gap-3 cursor-pointer">
                                        <input type="checkbox" name="scholarship" value="1" x-model="scholarship" class="mt-0.5 rounded border-line text-brand">
                                        <span>
                                            <span class="block font-semibold text-ink text-sm">{{ __('registration.scholarship') }}</span>
                                            <span class="block text-xs text-muted">{{ __('registration.scholarship_hint') }}</span>
                                        </span>
                                    </label>
                                    <div x-show="scholarship" x-cloak class="mt-4 grid gap-3 sm:grid-cols-[11rem_1fr]">
                                        <x-ui.field :label="__('registration.scholarship_percent')" name="scholarship_percent" :hint="__('registration.scholarship_percent_hint')">
                                            <div class="relative">
                                                <x-ui.input type="number" name="scholarship_percent" min="1" max="100" inputmode="numeric" x-model="percent" class="pr-9" />
                                                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-sm font-bold text-muted">%</span>
                                            </div>
                                        </x-ui.field>
                                        <x-ui.field :label="__('registration.scholarship_reason')" name="message">
                                            <x-ui.textarea name="message" rows="3" maxlength="500" x-bind:required="scholarship" placeholder="{{ __('registration.scholarship_reason_ph') }}">{{ old('message') }}</x-ui.textarea>
                                        </x-ui.field>
                                        <p class="sm:col-span-2 text-xs text-muted">{{ __('registration.scholarship_after') }}</p>
                                    </div>
                                </div>
                            </x-ui.card>
                        @else
                            <x-ui.card>
                                <x-ui.field :label="__('registration.message_optional')" name="message">
                                    <x-ui.textarea name="message" rows="2" maxlength="500">{{ old('message') }}</x-ui.textarea>
                                </x-ui.field>
                            </x-ui.card>
                        @endif

                        <div class="flex flex-wrap items-center gap-3">
                            <x-ui.button type="submit" size="lg" class="w-full sm:w-auto">
                                {{ $seatsLeft === 0 ? __('registration.submit_waitlist') : __('registration.submit') }}
                            </x-ui.button>
                            <p class="text-xs text-muted">{{ __('registration.submit_hint') }}</p>
                        </div>
                    </form>
                @endif
            </div>

            {{-- Summary --}}
            <aside class="lg:sticky lg:top-24 space-y-4">
                @if ($detailsHtml !== '')
                    <x-ui.card>
                        <h2 class="font-bold text-ink mb-3">{{ __('registration.details') }}</h2>
                        <div class="rich-text reg-details text-sm text-muted">{!! $detailsHtml !!}</div>
                    </x-ui.card>
                @endif
                <p class="text-xs text-muted px-1">{{ __('registration.help') }}
                    <a href="{{ route('contact.show') }}" class="font-semibold text-brand hover:underline">{{ __('registration.help_link') }}</a></p>
            </aside>
        </div>
    </div>
</x-layout.public>
