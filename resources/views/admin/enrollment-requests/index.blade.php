{{-- Enrolment requests & course registrations (owner 2026-12-20, round 2 2026-12-21): filter by course and status,
     the student's details and the full payment details on every card (also after the decision), approve / reject
     (also from the waiting list), CSV. Super admin: correct the payment details, and change a decision. --}}
@php
    $tabUrl = fn ($s) => route('admin.enrollment-requests.index', array_filter(['course' => $course?->id, 'status' => $s, 'attendance' => $attendance]));
    $modeUrl = fn ($m) => route('admin.enrollment-requests.index', array_filter(['course' => $course?->id, 'status' => $status, 'attendance' => $m]));
@endphp
<x-layout.admin :title="__('enrollment.admin_title')" :heading="__('enrollment.admin_title')">
    @if (\App\Http\Requests\Admin\StudentStoreRequest::withCourse(auth()->user()))
        <x-slot:actions>
            <x-ui.button :href="route('admin.course-admission.create', array_filter(['course' => $course?->id]))"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('admission.enrol_title') }}</x-ui.button>
        </x-slot:actions>
    @endif
    <p class="text-sm text-muted mb-5">{{ __('enrollment.admin_hint') }}</p>

    <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
        <form method="GET" class="flex items-end gap-2">
            <input type="hidden" name="status" value="{{ $status }}">
            @if ($attendance)<input type="hidden" name="attendance" value="{{ $attendance }}">@endif
            <x-ui.field :label="__('enrollment.course')" name="course">
                <x-ui.select name="course" onchange="this.form.submit()">
                    <option value="">{{ __('enrollment.all_courses') }}</option>
                    @foreach ($courses as $c)<option value="{{ $c->id }}" @selected($course?->id === $c->id)>{{ $c->title }}</option>@endforeach
                </x-ui.select>
            </x-ui.field>
        </form>
        <div class="flex flex-wrap gap-2">
            <x-ui.button :href="route('admin.payments.index', array_filter(['course' => $course?->id]))" variant="secondary" size="sm">
                <x-ui.icon name="points" class="w-4 h-4" /> {{ __('nav.payments') }}
            </x-ui.button>
            <x-ui.button :href="route('admin.enrollment-requests.export', array_filter(['course' => $course?->id, 'status' => $status, 'attendance' => $attendance]))" variant="secondary" size="sm">
                <x-ui.icon name="download" class="w-4 h-4" /> {{ __('enrollment.export_csv') }}
            </x-ui.button>
        </div>
    </div>

    @if ($course && $seatRows !== [])
        <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <x-ui.card class="!p-4"><p class="text-xs text-muted">{{ __('enrollment.seats_enrolled') }}</p><p class="text-2xl font-black tabular-nums">{{ bn($enrolled) }}</p></x-ui.card>
            @foreach ($seatRows as $row)
                <x-ui.card class="!p-4"><p class="text-xs text-muted">{{ __('registration.seats_label_'.$row['key']) }}</p>
                    <p class="text-2xl font-black tabular-nums">{{ bn($row['left']) }} <span class="text-sm font-semibold text-muted">/ {{ bn($row['total']) }} {{ __('enrollment.seats_free_short') }}</span></p></x-ui.card>
            @endforeach
            <x-ui.card class="!p-4"><p class="text-xs text-muted">{{ __('enrollment.status_waitlisted') }}</p><p class="text-2xl font-black tabular-nums">{{ bn($counts['waitlisted'] ?? 0) }}</p></x-ui.card>
        </div>
    @endif

    <nav class="segmented mb-5 flex-wrap" aria-label="{{ __('ui.status') }}">
        @foreach (\App\Http\Controllers\Admin\EnrollmentRequestController::STATUSES as $s)
            <a href="{{ $tabUrl($s) }}" class="segmented-item inline-flex items-center gap-1.5" aria-current="{{ $status === $s ? 'true' : 'false' }}">
                {{ __('enrollment.status_'.$s) }} <x-ui.count :n="$counts[$s] ?? 0" />
            </a>
        @endforeach
    </nav>

    {{-- Who attends online and who offline, within the status on screen (owner 2026-12-22) --}}
    @if ($attendance || $attendanceCounts->except('unset')->isNotEmpty())
        <nav class="mb-5 flex flex-wrap items-center gap-2" aria-label="{{ __('registration.attendance') }}">
            <span class="text-sm text-muted">{{ __('registration.attendance') }}:</span>
            @foreach ([null, 'offline', 'online', 'unset'] as $m)
                <a href="{{ $modeUrl($m) }}" aria-current="{{ $attendance === $m ? 'true' : 'false' }}"
                   class="press inline-flex items-center gap-2 rounded-full border py-1.5 pl-3.5 pr-1.5 text-sm font-semibold {{ $attendance === $m ? 'border-brand bg-brand text-brand-ink' : 'border-line bg-card text-ink hover:border-brand/40' }}">
                    {{ $m ? __('registration.attendance_'.$m) : __('courses.attendance_all') }}
                    <x-ui.count :n="$m ? ($attendanceCounts[$m] ?? 0) : $attendanceCounts->sum()" :on-brand="$attendance === $m" />
                </a>
            @endforeach
        </nav>
    @endif

    @if ($rows->isEmpty())
        <x-ui.card><x-ui.empty :title="__('enrollment.none')" /></x-ui.card>
    @else
        <div class="space-y-4">
            @foreach ($rows as $r)
                @include('admin.enrollment-requests._card', ['r' => $r])
            @endforeach
        </div>
    @endif

    <div class="mt-4">{{ $rows->links('components.pagination-admin') }}</div>
</x-layout.admin>
