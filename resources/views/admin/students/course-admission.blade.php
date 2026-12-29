{{-- Put an EXISTING student on a course from the office (owner 2026-12-26): find the student by roll or name, pick the course and
     record the fee paid, a part scholarship or a waived fee. Opened from the student's page (?student=) and from the course
     applications page (?course=). The course part is the same partial as on the new-student page. --}}
<x-layout.admin :title="__('admission.enrol_title')" :heading="__('admission.enrol_title')"
                :crumbs="[__('enrollment.admin_title') => route('admin.enrollment-requests.index')]">
    <p class="mb-5 text-sm text-muted">{{ __('admission.enrol_hint') }}</p>

    @if ($done = session('course_admitted'))
        <x-ui.alert :type="$done['status'] === 'waitlisted' ? 'warning' : 'success'" :title="__('admission.enrol_done_'.$done['status'], ['course' => $done['course']])" class="mb-6">
            <div class="mt-2 flex flex-wrap gap-2">
                <x-ui.button :href="route('admin.enrollment-requests.index', ['course' => $done['course_id'], 'status' => $done['status']])" size="sm" variant="secondary" class="btn-outline">{{ __('admission.enrol_see_request') }}</x-ui.button>
                <x-ui.button :href="route('admin.course-admission.create')" size="sm" variant="secondary" class="btn-outline">{{ __('admission.enrol_another') }}</x-ui.button>
            </div>
        </x-ui.alert>
    @endif

    @if (! $student)
        <x-ui.card>
            <h2 class="mb-4 font-bold text-ink">{{ __('admission.enrol_find') }}</h2>
            <form method="GET" class="flex flex-wrap items-end gap-2">
                @if ($course !== '')<input type="hidden" name="course" value="{{ $course }}">@endif
                <x-ui.field :label="__('admission.enrol_search')" name="q" class="min-w-0 flex-1">
                    <x-ui.input type="search" enterkeyhint="search" name="q" :value="$search" autocomplete="off" autofocus :placeholder="__('admission.enrol_search_hint')" />
                </x-ui.field>
                <x-ui.button type="submit"><x-ui.icon name="search" class="w-4 h-4" /> {{ __('ui.search') }}</x-ui.button>
            </form>

            @if ($search !== '')
                @if ($found->isEmpty())
                    <p class="mt-5 text-sm text-muted">{{ __('admission.enrol_none_found') }}</p>
                @else
                    <ul class="mt-5 divide-y divide-line rounded-xl border border-line">
                        @foreach ($found as $s)
                            <li>
                                <a href="{{ route('admin.course-admission.create', array_filter(['student' => $s->id, 'course' => $course])) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-brand-tint/50 press">
                                    <x-ui.avatar :user="$s" size="sm" />
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-semibold leading-snug text-ink">{{ $s->display_name }}</span>
                                        <span class="block text-xs text-muted">{{ __('dashboard.roll') }} {{ bn($s->roll) }}@if ($s->phone) · {{ $s->phone }}@endif</span>
                                    </span>
                                    @if ($s->status !== 'active')<x-ui.status-badge :status="$s->status" />@endif
                                    <x-ui.icon name="chevron" class="w-4 h-4 text-muted" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @endif
        </x-ui.card>
    @else
        <div x-data="studentEntry(@js([
                'rules' => $rules, 'course' => $course, 'fee' => old('fee_status', 'paid'), 'method' => old('payment_method', 'cash'),
                'attendance' => (string) old('attendance', ''), 'mode' => 'generate', 'percent' => (string) old('scholarship_percent', ''),
                'rest' => old('rest', 'now'),
             ]))">
            <form method="POST" action="{{ route('admin.course-admission.store', $student) }}" class="space-y-6" @submit="sending = true">
                @csrf
                <x-ui.card>
                    <div class="flex flex-wrap items-center gap-3">
                        <x-ui.avatar :user="$student" size="lg" class="!size-12" />
                        <div class="min-w-0 flex-1 max-sm:basis-[60%]">
                            <h2 class="font-bold leading-snug text-ink">{{ $student->display_name }}</h2>
                            <p class="text-sm text-muted">{{ __('dashboard.roll') }} {{ bn($student->roll) }}@if ($student->phone) · {{ $student->phone }}@endif
                                @if ($student->guardian_name) · {{ $student->guardian_display_name }}@endif</p>
                        </div>
                        @if ($student->status !== 'active')<x-ui.status-badge :status="$student->status" />@endif
                        <x-ui.button :href="route('admin.course-admission.create', array_filter(['course' => $course]))" size="sm" variant="secondary" class="btn-outline">{{ __('admission.enrol_change') }}</x-ui.button>
                    </div>
                    @if ($onCourses->isNotEmpty())
                        <p class="mt-4 text-sm text-muted">{{ __('admission.enrol_already') }}: <span class="text-ink">{{ $onCourses->pluck('title')->implode(' · ') }}</span></p>
                    @endif
                </x-ui.card>

                <x-ui.card>
                    <h2 class="mb-4 font-bold text-ink">{{ __('admission.course') }}</h2>
                    @if ($courses->isEmpty())
                        <p class="text-sm text-muted">{{ __('admission.enrol_no_course') }}</p>
                    @else
                        @include('admin.students._course-fields', ['allowNone' => false])

                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            @if (blank($student->phone))
                                <fieldset class="contents" x-show="rule.gated" x-cloak :disabled="! rule.gated">
                                    <x-ui.field :label="__('admission.phone_optional')" name="phone">
                                        <x-ui.input name="phone" type="tel" inputmode="tel" autocomplete="off" :value="old('phone')" placeholder="01XXXXXXXXX" />
                                    </x-ui.field>
                                </fieldset>
                            @endif
                            @if ($student->gender === null)
                                <fieldset class="contents" x-show="rule.gender" x-cloak :disabled="! rule.gender">
                                    <x-ui.field :label="__('registration.gender')" name="gender" required>
                                        <x-ui.select name="gender">
                                            <option value="">—</option>
                                            @foreach (['male', 'female'] as $g)<option value="{{ $g }}" @selected(old('gender') === $g)>{{ __('registration.gender_'.$g) }}</option>@endforeach
                                        </x-ui.select>
                                    </x-ui.field>
                                </fieldset>
                            @endif
                            <x-ui.field :label="__('admission.enrol_note')" name="note" class="sm:col-span-2">
                                <x-ui.input name="note" maxlength="300" autocomplete="off" :value="old('note')" :placeholder="__('admission.request_note')" />
                            </x-ui.field>
                        </div>
                    @endif
                </x-ui.card>

                @if ($courses->isNotEmpty())
                    <div class="flex justify-end gap-3">
                        <x-ui.button :href="route('admin.students.show', $student)" variant="ghost">{{ __('ui.cancel') }}</x-ui.button>
                        <x-ui.button type="submit" x-bind:disabled="sending || ! course">{{ __('admission.enrol_save') }}</x-ui.button>
                    </div>
                @endif
            </form>
        </div>
    @endif
</x-layout.admin>
