{{-- Enrolment requests & course registrations (owner 2026-12-20): filter by course and status, fee details on each
     card, approve / reject (also from the waiting list), CSV of the current list. --}}
@php
    $open = in_array($status, [\App\Models\CourseEnrollmentRequest::PENDING, \App\Models\CourseEnrollmentRequest::WAITLISTED], true);
    $tabUrl = fn ($s) => route('admin.enrollment-requests.index', array_filter(['course' => $course?->id, 'status' => $s]));
@endphp
<x-layout.admin :title="__('enrollment.admin_title')" :heading="__('enrollment.admin_title')">
    <p class="text-sm text-muted mb-5">{{ __('enrollment.admin_hint') }}</p>

    <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
        <form method="GET" class="flex items-end gap-2">
            <input type="hidden" name="status" value="{{ $status }}">
            <x-ui.field :label="__('enrollment.course')" name="course">
                <x-ui.select name="course" onchange="this.form.submit()">
                    <option value="">{{ __('enrollment.all_courses') }}</option>
                    @foreach ($courses as $c)<option value="{{ $c->id }}" @selected($course?->id === $c->id)>{{ $c->title }}</option>@endforeach
                </x-ui.select>
            </x-ui.field>
        </form>
        <x-ui.button :href="route('admin.enrollment-requests.export', array_filter(['course' => $course?->id, 'status' => $status]))" variant="secondary" size="sm">
            <x-ui.icon name="download" class="w-4 h-4" /> {{ __('enrollment.export_csv') }}
        </x-ui.button>
    </div>

    @if ($course && $course->seats)
        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <x-ui.card class="!p-4"><p class="text-xs text-muted">{{ __('enrollment.seats_enrolled') }}</p><p class="text-2xl font-black tabular-nums">{{ bn($enrolled) }} <span class="text-sm font-semibold text-muted">/ {{ bn($course->seats) }}</span></p></x-ui.card>
            <x-ui.card class="!p-4"><p class="text-xs text-muted">{{ __('enrollment.seats_free') }}</p><p class="text-2xl font-black tabular-nums">{{ bn($seatsLeft) }}</p></x-ui.card>
            <x-ui.card class="!p-4"><p class="text-xs text-muted">{{ __('enrollment.status_waitlisted') }}</p><p class="text-2xl font-black tabular-nums">{{ bn($counts['waitlisted'] ?? 0) }}</p></x-ui.card>
        </div>
    @endif

    <nav class="segmented mb-5 flex-wrap" aria-label="{{ __('ui.status') }}">
        @foreach (\App\Http\Controllers\Admin\EnrollmentRequestController::STATUSES as $s)
            <a href="{{ $tabUrl($s) }}" class="segmented-item" aria-current="{{ $status === $s ? 'true' : 'false' }}">
                {{ __('enrollment.status_'.$s) }} <span class="tabular-nums opacity-70">{{ bn($counts[$s] ?? 0) }}</span>
            </a>
        @endforeach
    </nav>

    @if ($rows->isEmpty())
        <x-ui.card><x-ui.empty :title="__('enrollment.none')" /></x-ui.card>
    @elseif ($open)
        <div class="space-y-4">
            @foreach ($rows as $r)
                <x-ui.card>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <a href="{{ route('admin.students.show', $r->student) }}" class="font-bold text-ink hover:text-brand">{{ $r->student->display_name }}</a>
                            <span class="text-sm text-muted tabular-nums"> · {{ __('students.roll_col') }} {{ bn($r->student->roll) }}</span>
                            <p class="text-sm text-muted mt-0.5 tabular-nums">{{ $r->phone ?: $r->student->phone }}@if ($r->student->email) · {{ $r->student->email }}@endif</p>
                        </div>
                        <div class="text-right">
                            <x-ui.badge color="brand">{{ $r->course->title }}</x-ui.badge>
                            <p class="text-xs text-muted tabular-nums mt-1">{{ dt_label($r->updated_at) }}</p>
                        </div>
                    </div>

                    @if ($r->scholarship)
                        <div class="mt-3"><x-ui.badge color="warning">{{ __('registration.scholarship_requested') }}</x-ui.badge></div>
                    @elseif ($r->trx_id)
                        <div class="mt-3 grid gap-2 sm:grid-cols-3 text-sm">
                            <div class="rounded-xl bg-surface-raised border border-line px-3 py-2"><p class="text-xs text-muted">{{ __('registration.method') }}</p><p class="font-semibold">{{ __('registration.method_'.$r->payment_method) }}</p></div>
                            <div class="rounded-xl bg-surface-raised border border-line px-3 py-2"><p class="text-xs text-muted">{{ __('registration.payer_number') }}</p><p class="font-semibold tabular-nums" dir="ltr">{{ $r->payer_number }}</p></div>
                            <div class="rounded-xl bg-surface-raised border border-line px-3 py-2"><p class="text-xs text-muted">TrxID</p><p class="font-mono font-semibold tracking-wide" dir="ltr">{{ $r->trx_id }}</p></div>
                        </div>
                    @endif

                    @if ($r->message)
                        <p class="mt-3 text-sm text-ink whitespace-pre-wrap rounded-xl bg-surface-raised border border-line px-3 py-2"><span class="text-muted">{{ __('enrollment.message') }}:</span> {{ $r->message }}</p>
                    @endif

                    <div class="mt-4 grid gap-3 sm:grid-cols-2" x-data="{ rejecting: false }">
                        <form method="POST" action="{{ route('admin.enrollment-requests.approve', $r) }}" class="flex">
                            @csrf
                            <x-ui.button type="submit" class="w-full"><x-ui.icon name="check" class="w-4 h-4" /> {{ $r->scholarship ? __('enrollment.approve_scholarship') : __('enrollment.approve') }}</x-ui.button>
                        </form>
                        <div>
                            <x-ui.button type="button" variant="secondary" class="w-full" x-show="!rejecting" @click="rejecting = true">{{ __('enrollment.reject') }}</x-ui.button>
                            <form method="POST" action="{{ route('admin.enrollment-requests.reject', $r) }}" x-show="rejecting" x-cloak class="space-y-2">
                                @csrf
                                <x-ui.textarea name="note" rows="2" maxlength="500" placeholder="{{ __('enrollment.decision_note_ph') }}"></x-ui.textarea>
                                <div class="flex gap-2">
                                    <x-ui.button type="button" variant="secondary" size="sm" @click="rejecting = false">{{ __('ui.cancel') }}</x-ui.button>
                                    <button type="submit" class="flex-1 inline-flex items-center justify-center gap-2 text-sm font-semibold px-3 py-1.5 rounded-xl border border-rose-500/50 text-rose-600 bg-card hover:bg-rose-600 hover:text-white hover:border-rose-600 transition-colors">{{ __('enrollment.reject') }}</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </x-ui.card>
            @endforeach
        </div>
    @else
        <x-ui.table>
            <x-slot:head>
                <th class="px-4 py-3">{{ __('enrollment.student') }}</th>
                <th class="px-4 py-3">{{ __('enrollment.course') }}</th>
                <th class="px-4 py-3">{{ __('registration.payment') }}</th>
                <th class="px-4 py-3">{{ __('profile_requests.decided_by') }}</th>
            </x-slot:head>
            @foreach ($rows as $r)
                <tr class="border-t border-line">
                    <td class="px-4 py-3">{{ $r->student?->display_name }} <span class="text-muted tabular-nums">· {{ bn($r->student?->roll) }}</span>
                        <span class="block text-xs text-muted tabular-nums">{{ $r->phone ?: $r->student?->phone }}</span></td>
                    <td class="px-4 py-3">{{ $r->course?->title }}</td>
                    <td class="px-4 py-3 text-sm">
                        @if ($r->scholarship) {{ __('registration.scholarship_requested') }}
                        @elseif ($r->trx_id) {{ __('registration.method_'.$r->payment_method) }} · <span class="font-mono" dir="ltr">{{ $r->trx_id }}</span>
                        @else — @endif
                    </td>
                    <td class="px-4 py-3 text-sm text-muted">{{ __('enrollment.decided_by', ['name' => $r->decider?->display_name ?? '—', 'date' => dt_label($r->decided_at)]) }}
                        @if ($r->decision_note)<span class="block text-xs">{{ $r->decision_note }}</span>@endif</td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif

    <div class="mt-4">{{ $rows->links('components.pagination-admin') }}</div>
</x-layout.admin>
