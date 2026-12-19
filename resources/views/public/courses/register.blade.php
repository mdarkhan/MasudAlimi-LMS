{{-- Course registration (owner 2026-12-20). $state: guest | staff | enrolled | waiting | closed | form.
     Steps: 1 account → 2 registration (+ fee) → 3 staff check → the course opens. --}}
@php
    $step = match ($state) { 'guest' => 1, 'form', 'closed' => 2, 'waiting' => 3, 'enrolled' => 4, default => 0 };
    $methods = \App\Models\CourseEnrollmentRequest::PAYMENT_METHODS;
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
                        <span class="grid place-items-center w-7 h-7 shrink-0 rounded-full text-xs font-bold {{ $done ? 'bg-brand text-brand-ink' : ($now ? 'bg-brand text-brand-ink' : 'bg-line/60 text-muted') }}">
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

        <div class="grid gap-6 lg:grid-cols-[1fr_19rem] items-start">
            <div>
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
                                <p class="mt-1 text-sm text-muted leading-relaxed">{{ __('registration.waiting_text_'.$existing->status) }}</p>
                            </div>
                        </div>
                        <dl class="mt-5 grid gap-2 sm:grid-cols-2 text-sm">
                            <div class="rounded-xl bg-surface-raised border border-line px-3 py-2"><dt class="text-xs text-muted">{{ __('registration.sent_on') }}</dt><dd class="font-semibold">{{ dt_label($existing->updated_at) }}</dd></div>
                            <div class="rounded-xl bg-surface-raised border border-line px-3 py-2"><dt class="text-xs text-muted">{{ __('registration.phone') }}</dt><dd class="font-semibold tabular-nums">{{ $existing->phone }}</dd></div>
                            @if ($existing->scholarship)
                                <div class="rounded-xl bg-surface-raised border border-line px-3 py-2 sm:col-span-2"><dt class="text-xs text-muted">{{ __('registration.fact_fee') }}</dt><dd class="font-semibold">{{ __('registration.scholarship_requested') }}</dd></div>
                            @elseif ($existing->trx_id)
                                <div class="rounded-xl bg-surface-raised border border-line px-3 py-2 sm:col-span-2"><dt class="text-xs text-muted">{{ __('registration.payment') }}</dt>
                                    <dd class="font-semibold tabular-nums">{{ __('registration.method_'.$existing->payment_method) }} · {{ $existing->payer_number }} · TrxID {{ $existing->trx_id }}</dd></div>
                            @endif
                        </dl>
                        <p class="mt-4 text-xs text-muted">{{ __('registration.waiting_hint') }}</p>
                    </x-ui.card>

                @elseif ($state === 'closed')
                    <x-ui.card>
                        <h2 class="text-lg font-black text-ink">{{ __('registration.closed_title') }}</h2>
                        <p class="mt-1 text-muted">{{ __('registration.closed') }}</p>
                        @if ($existing?->status === \App\Models\CourseEnrollmentRequest::REJECTED && $existing->decision_note)
                            <p class="mt-3 text-sm text-muted">{{ __('enrollment.note') }}: {{ $existing->decision_note }}</p>
                        @endif
                    </x-ui.card>

                @else
                    {{-- The form --}}
                    <form method="POST" action="{{ route('student.courses.register', $course) }}" class="space-y-5"
                          x-data="{ scholarship: @js((bool) old('scholarship')), method: @js(old('payment_method', 'bkash')) }">
                        @csrf
                        @if ($existing?->status === \App\Models\CourseEnrollmentRequest::REJECTED)
                            <x-ui.alert type="warning">{{ __('registration.rejected_before') }}@if ($existing->decision_note) — {{ $existing->decision_note }}@endif</x-ui.alert>
                        @endif
                        @if ($seatsLeft === 0)
                            <x-ui.alert type="warning">{{ __('registration.full_waitlist') }}</x-ui.alert>
                        @endif

                        <x-ui.card>
                            <h2 class="font-black text-ink text-lg mb-4 flex items-center gap-2"><span class="grid place-items-center w-7 h-7 rounded-full bg-brand-tint text-brand-strong text-sm">{{ bn(1) }}</span>{{ __('registration.section_you') }}</h2>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div class="rounded-xl bg-surface-raised border border-line px-3 py-2.5">
                                    <p class="text-xs text-muted">{{ __('registration.name') }}</p>
                                    <p class="font-semibold text-ink">{{ $user->display_name }} <span class="text-muted tabular-nums">· {{ __('registration.roll') }} {{ bn($user->roll) }}</span></p>
                                </div>
                                <x-ui.field :label="__('registration.phone')" name="phone" :required="true" :hint="__('registration.phone_hint')">
                                    <x-ui.input name="phone" type="tel" inputmode="tel" dir="ltr" maxlength="30" required :value="old('phone', $user->phone)" />
                                </x-ui.field>
                            </div>
                        </x-ui.card>

                        @if ($course->hasFee())
                            <x-ui.card>
                                <h2 class="font-black text-ink text-lg mb-1 flex items-center gap-2"><span class="grid place-items-center w-7 h-7 rounded-full bg-brand-tint text-brand-strong text-sm">{{ bn(2) }}</span>{{ __('registration.section_fee') }}</h2>
                                <p class="text-sm text-muted mb-4">{{ __('registration.fee_intro', ['amount' => bn(number_format($course->fee))]) }}</p>

                                <div x-show="! scholarship" class="space-y-4">
                                    @if ($course->payment_info)
                                        <div class="rounded-xl border border-brand/30 bg-brand-tint/50 px-4 py-3 text-sm text-ink whitespace-pre-line leading-relaxed">{{ $course->payment_info }}</div>
                                    @endif
                                    <fieldset>
                                        <legend class="text-sm font-medium text-ink mb-2">{{ __('registration.method') }}</legend>
                                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                            @foreach ($methods as $m)
                                                <label class="press cursor-pointer rounded-xl border px-3 py-2 text-center text-sm font-semibold transition-colors"
                                                       :class="method === '{{ $m }}' ? 'border-brand bg-brand-tint text-brand-strong' : 'border-line bg-card text-ink hover:border-brand/40'">
                                                    <input type="radio" name="payment_method" value="{{ $m }}" x-model="method" class="sr-only">
                                                    {{ __('registration.method_'.$m) }}
                                                </label>
                                            @endforeach
                                        </div>
                                        @error('payment_method')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                                    </fieldset>
                                    <div class="grid gap-3 sm:grid-cols-2">
                                        <x-ui.field :label="__('registration.payer_number')" name="payer_number" :hint="__('registration.payer_number_hint')">
                                            <x-ui.input name="payer_number" type="tel" inputmode="tel" dir="ltr" maxlength="30" :value="old('payer_number')" />
                                        </x-ui.field>
                                        <x-ui.field :label="__('registration.trx_id')" name="trx_id" :hint="__('registration.trx_hint')">
                                            <x-ui.input name="trx_id" dir="ltr" maxlength="40" autocapitalize="characters" :value="old('trx_id')" class="uppercase tracking-wide" />
                                        </x-ui.field>
                                    </div>
                                </div>

                                <label class="mt-4 flex items-start gap-3 rounded-xl border border-line px-3 py-3 cursor-pointer hover:border-brand/40">
                                    <input type="checkbox" name="scholarship" value="1" x-model="scholarship" class="mt-0.5 rounded border-line text-brand">
                                    <span>
                                        <span class="block font-semibold text-ink text-sm">{{ __('registration.scholarship') }}</span>
                                        <span class="block text-xs text-muted">{{ __('registration.scholarship_hint') }}</span>
                                    </span>
                                </label>
                                <div x-show="scholarship" x-cloak class="mt-3">
                                    <x-ui.field :label="__('registration.scholarship_reason')" name="message">
                                        <x-ui.textarea name="message" rows="3" maxlength="500" x-bind:required="scholarship">{{ old('message') }}</x-ui.textarea>
                                    </x-ui.field>
                                </div>
                            </x-ui.card>
                        @else
                            <x-ui.card>
                                <x-ui.field :label="__('registration.message_optional')" name="message">
                                    <x-ui.textarea name="message" rows="2" maxlength="500">{{ old('message') }}</x-ui.textarea>
                                </x-ui.field>
                            </x-ui.card>
                        @endif

                        @if ($course->eligibility)
                            <label class="flex items-start gap-3 rounded-xl border border-line bg-card px-4 py-3 cursor-pointer">
                                <input type="checkbox" name="eligible" value="1" required @checked(old('eligible')) class="mt-0.5 rounded border-line text-brand">
                                <span class="text-sm text-ink">{{ __('registration.eligible_confirm', ['rule' => $course->eligibility]) }}</span>
                            </label>
                            @error('eligible')<p class="-mt-3 text-xs text-rose-600">{{ $message }}</p>@enderror
                        @endif

                        <x-ui.button type="submit" class="w-full sm:w-auto" size="lg">
                            {{ $seatsLeft === 0 ? __('registration.submit_waitlist') : __('registration.submit') }}
                        </x-ui.button>
                    </form>
                @endif
            </div>

            {{-- Summary --}}
            <aside class="lg:sticky lg:top-24 space-y-4">
                @php $blocks = $course->detailBlocks(); @endphp
                @if ($blocks['items'] !== [] || $blocks['intro'] !== [])
                    <x-ui.card>
                        <h2 class="font-bold text-ink mb-3">{{ __('registration.details') }}</h2>
                        @foreach ($blocks['intro'] as $p)<p class="text-sm text-muted leading-relaxed mb-2">{{ $p }}</p>@endforeach
                        <ul class="space-y-2 text-sm">
                            @foreach ($blocks['items'] as $item)
                                <li class="flex items-start gap-2"><x-ui.icon name="check" class="w-4 h-4 mt-0.5 shrink-0 text-brand" />
                                    <span>@if ($item['label'])<strong class="text-ink">{{ $item['label'] }}:</strong> @endif<span class="text-muted">{{ $item['text'] }}</span></span></li>
                            @endforeach
                        </ul>
                    </x-ui.card>
                @endif
                <p class="text-xs text-muted px-1">{{ __('registration.help') }}
                    <a href="{{ route('contact.show') }}" class="font-semibold text-brand hover:underline">{{ __('registration.help_link') }}</a></p>
            </aside>
        </div>
    </div>
</x-layout.public>
