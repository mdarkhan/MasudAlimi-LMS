{{-- Enrolment requests & course registrations (owner 2026-12-20, round 2 2026-12-21): filter by course and status,
     the student's details and the full payment details on every card (also after the decision), approve / reject
     (also from the waiting list), CSV. Super admin and the ustaz: correct the payment details, and change a decision. --}}
@php
    $tabUrl = fn ($s) => route('admin.enrollment-requests.index', array_filter(['course' => $course?->id, 'status' => $s, 'attendance' => $attendance]));
@endphp
<x-layout.admin :title="__('enrollment.admin_title')" :heading="__('enrollment.admin_title')">
    @if (\App\Http\Requests\Admin\StudentStoreRequest::withCourse(auth()->user()))
        <x-slot:actions>
            <x-ui.button :href="route('admin.course-admission.create', array_filter(['course' => $course?->id]))"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('admission.enrol_title') }}</x-ui.button>
        </x-slot:actions>
    @endif
    <p class="text-sm text-muted mb-5">{{ __('enrollment.admin_hint') }}</p>

    {{-- One bar (owner 2026-12-28): filters and CSV of equal height, the statuses under them. --}}
    <x-ui.card class="mb-5 space-y-2.5 !p-3">
        <form method="GET" class="flex flex-wrap items-stretch gap-2 sm:flex-nowrap">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="w-full min-w-0 sm:w-auto sm:max-w-xs sm:flex-1">
                <x-ui.select name="course" class="min-h-11" onchange="this.form.submit()" aria-label="{{ __('enrollment.course') }}">
                    <option value="">{{ __('enrollment.all_courses') }}</option>
                    @foreach ($courses as $c)<option value="{{ $c->id }}" @selected($course?->id === $c->id)>{{ $c->title }}</option>@endforeach
                </x-ui.select>
            </div>
            {{-- Who attends online and who offline, within the status on screen (owner 2026-12-22) --}}
            @if ($attendance || $attendanceCounts->except('unset')->isNotEmpty())
                <div class="min-w-0 flex-1 sm:max-w-56">
                    <x-ui.select name="attendance" class="min-h-11" onchange="this.form.submit()" aria-label="{{ __('registration.attendance') }}">
                        @foreach (['', 'offline', 'online', 'unset'] as $m)
                            <option value="{{ $m }}" @selected((string) $attendance === $m)>{{ $m ? __('registration.attendance_'.$m).' ('.bn($attendanceCounts[$m] ?? 0).')' : __('enrollment.all_modes') }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
            @endif
            <x-ui.button :href="route('admin.enrollment-requests.export', array_filter(['course' => $course?->id, 'status' => $status, 'attendance' => $attendance]))"
                         variant="secondary" class="btn-outline ms-auto h-11 shrink-0 !rounded-xl !px-3.5" aria-label="{{ __('enrollment.export_csv') }}">
                <x-ui.icon name="download" class="w-4 h-4" /> CSV
            </x-ui.button>
        </form>
        <x-ui.scroll-row>
            @foreach (\App\Http\Controllers\Admin\EnrollmentRequestController::STATUSES as $s)
                <a href="{{ $tabUrl($s) }}" aria-current="{{ $status === $s ? 'page' : 'false' }}"
                   class="press inline-flex h-9 shrink-0 items-center gap-2 whitespace-nowrap rounded-full pl-3.5 pr-2 text-sm font-semibold {{ $status === $s ? 'bg-brand text-brand-ink' : 'text-ink hover:bg-brand-tint' }}">
                    {{ __('enrollment.status_'.$s) }} <x-ui.count :n="$counts[$s] ?? 0" :on-brand="$status === $s" />
                </a>
            @endforeach
        </x-ui.scroll-row>
    </x-ui.card>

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
