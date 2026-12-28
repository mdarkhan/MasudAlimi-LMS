<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Services\Courses\CourseEnrollmentService;
use App\Support\PerPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Staff decide on course enrolment requests and registrations (owner 2026-12-20: per course, by status —
 * pending · waiting list · approved · rejected — with the fee details, and a CSV). Gated by perm:courses.manage.
 */
class EnrollmentRequestController extends Controller
{
    public const STATUSES = [
        CourseEnrollmentRequest::PENDING, CourseEnrollmentRequest::WAITLISTED, CourseEnrollmentRequest::PAYMENT_DUE,
        CourseEnrollmentRequest::APPROVED, CourseEnrollmentRequest::REJECTED,
    ];

    public function __construct(private readonly CourseEnrollmentService $enrollment) {}

    public function index(Request $request): View
    {
        [$course, $status, $attendance] = $this->filters($request);

        $counts = $this->paidCourses()
            ->when($course, fn ($q) => $q->where('course_id', $course->getKey()))
            ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('admin.enrollment-requests.index', [
            'courses' => Course::query()->where('is_free', false)->whereIn('id', CourseEnrollmentRequest::query()->select('course_id'))
                ->orderBy('sort_order')->get(['id', 'title', 'slug', 'seats', 'registration', 'fee']),
            'course' => $course,
            'status' => $status,
            'counts' => $counts,
            'attendance' => $attendance,
            // Online / offline / not said, within the course and status on screen.
            'attendanceCounts' => $this->query($course, $status)->reorder()->selectRaw("COALESCE(attendance_granted, attendance, 'unset') as mode, COUNT(*) as n")
                ->groupBy('mode')->pluck('n', 'mode'),
            'rows' => $this->query($course, $status, $attendance)
                ->with(['student:id,name,name_en,roll,phone,email,guardian_name,guardian_name_en,gender', 'course:id,title,fee,attendance_choice',
                    'decider:id,name,name_en', 'decider.roles:id,name', 'enterer:id,name,name_en', 'enterer.roles:id,name', 'account'])
                ->paginate(PerPage::resolve($request))->withQueryString(),
            'seatRows' => $course?->seatRows() ?? [],
            'enrolled' => $course?->students()->count(),
            'accounts' => \App\Models\PaymentAccount::query()->ordered()->get(),
            'mayCorrect' => $request->user()->hasPermission('enrollments.correct'),
            // A transaction id given in more than one live registration is flagged on the card.
            'dupTrx' => CourseEnrollmentRequest::query()->whereNotNull('trx_id')->where('status', '!=', CourseEnrollmentRequest::REJECTED)
                ->select('trx_id')->groupBy('trx_id')->havingRaw('COUNT(*) > 1')->pluck('trx_id')->flip(),
        ]);
    }

    /** CSV of the filtered list (for the ustaz's own register / a phone list). */
    public function export(Request $request): StreamedResponse
    {
        [$course, $status, $attendance] = $this->filters($request);
        $rows = $this->query($course, $status, $attendance)->with(['student:id,name,name_en,roll,phone,email,gender', 'course:id,title', 'account', 'enterer:id,name,name_en', 'enterer.roles:id,name'])->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['course', 'roll', 'name', 'gender', 'phone', 'email', 'status', 'attendance', 'attendance_requested', 'attendance_reason', 'account', 'payment_method', 'payment_via', 'payer_number',
                'trx_id', 'amount', 'paid_on', 'course_fee', 'scholarship_percent', 'scholarship_granted', 'message', 'submitted_at', 'entered_by']);
            foreach ($rows as $r) {
                fputcsv($out, array_map('csv_safe', [
                    $r->course?->title, $r->student?->roll, $r->student?->name, $r->student?->gender, $r->phone ?: $r->student?->phone, $r->student?->email,
                    $r->status, $r->attendanceMode(), $r->attendance, $r->attendance_reason, $r->account?->label, $r->payment_method, $r->payment_via, $r->payer_number, $r->trx_id, $r->amount, $r->paid_on?->format('Y-m-d'),
                    $r->course_fee, $r->scholarship ? ($r->scholarship_percent ?? 100) : '', $r->scholarship_granted, $r->message, $r->updated_at?->format('Y-m-d H:i'), $r->enterer?->staffName() ?? 'student',
                ]));
            }
            fclose($out);
        }, 'registrations-'.($course?->slug ?? 'all').'-'.$status.'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function approve(Request $request, CourseEnrollmentRequest $enrollmentRequest): RedirectResponse
    {
        $request->validate(['note' => ['nullable', 'string', 'max:500'], 'scholarship_granted' => ['nullable', 'integer', 'min:1', 'max:100'],
            'attendance' => ['nullable', \Illuminate\Validation\Rule::in(Course::ATTENDANCES)]]);
        $ok = $this->enrollment->approve($enrollmentRequest, $request->user(), $request->input('note'),
            $request->filled('scholarship_granted') ? (int) $request->input('scholarship_granted') : null, $request->input('attendance'));

        return back()->with($ok ? 'success' : 'error', __($ok ? 'enrollment.approved_flash' : 'enrollment.already_decided'));
    }

    public function reject(Request $request, CourseEnrollmentRequest $enrollmentRequest): RedirectResponse
    {
        $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $ok = $this->enrollment->reject($enrollmentRequest, $request->user(), $request->input('note'));

        return back()->with($ok ? 'success' : 'error', __($ok ? 'enrollment.rejected_flash' : 'enrollment.already_decided'));
    }

    /** Super admin and the ustaz (perm:enrollments.correct): fix a registration's phone or payment details typed wrongly. */
    public function correct(Request $request, CourseEnrollmentRequest $enrollmentRequest): RedirectResponse
    {
        $phone = ['string', 'max:30', 'regex:/^[+০-৯0-9\s-]{6,30}$/u'];
        $data = $request->validate([
            'phone' => ['nullable', ...$phone],   // a student entered at the office may have none
            'fee_kind' => ['nullable', \Illuminate\Validation\Rule::in(['paid', 'fund_full', 'fund_part', 'scholarship', 'waived'])],
            'fee_percent' => ['nullable', 'integer', 'min:1', 'max:100'],
            'payment_account_id' => ['nullable', 'integer', 'exists:payment_accounts,id'],
            'payment_method' => ['nullable', \Illuminate\Validation\Rule::in(CourseEnrollmentRequest::PAYMENT_METHODS)],
            'payment_via' => ['nullable', 'string', 'max:60'],
            'payer_number' => ['nullable', ...$phone],
            'trx_id' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9০-৯\s\/-]{1,40}$/u'],
            'amount' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'fund_amount' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'paid_on' => ['nullable', 'date', 'before_or_equal:today'],
            'scholarship_percent' => ['nullable', 'integer', 'min:1', 'max:100'],
            'scholarship_granted' => ['nullable', 'integer', 'min:0', 'max:100'],
            'attendance' => ['nullable', \Illuminate\Validation\Rule::in(Course::ATTENDANCES)],
        ], [
            'phone.regex' => __('registration.phone_invalid'),
            'payer_number.regex' => __('registration.phone_invalid'),
            'trx_id.regex' => __('registration.trx_invalid'),
        ]);

        $this->enrollment->correct($enrollmentRequest, $request->user(), $data);

        return back()->with('success', __('enrollment.corrected_flash'));
    }

    /** Super admin and the ustaz (perm:enrollments.correct): approve a rejected registration, or cancel an approved one. */
    public function changeDecision(Request $request, CourseEnrollmentRequest $enrollmentRequest): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', \Illuminate\Validation\Rule::in([CourseEnrollmentRequest::APPROVED, CourseEnrollmentRequest::REJECTED])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $ok = $this->enrollment->changeDecision($enrollmentRequest, $request->user(), $data['status'], $data['note'] ?? null);

        return back()->with($ok ? 'success' : 'error', __($ok ? 'enrollment.decision_changed_flash' : 'enrollment.already_decided'));
    }

    /** @return array{0: ?Course, 1: string, 2: ?string} */
    private function filters(Request $request): array
    {
        $course = $request->filled('course') ? Course::query()->find((int) $request->query('course')) : null;
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : CourseEnrollmentRequest::PENDING;

        $attendance = in_array($request->query('attendance'), [...Course::ATTENDANCES, 'unset'], true) ? $request->query('attendance') : null;

        return [$course, $status, $attendance];
    }

    /** Free courses have no applications (owner 2026-12-22): anything left from before a course became free stays out. */
    private function paidCourses(): Builder
    {
        return CourseEnrollmentRequest::query()->whereRelation('course', 'is_free', false);
    }

    /** @return Builder<CourseEnrollmentRequest> */
    private function query(?Course $course, string $status, ?string $attendance = null): Builder
    {
        return $this->paidCourses()
            ->when($attendance, fn ($q) => $attendance === 'unset'
                ? $q->whereNull('attendance_granted')->whereNull('attendance')
                : $q->whereRaw('COALESCE(attendance_granted, attendance) = ?', [$attendance]))
            ->when($course, fn ($q) => $q->where('course_id', $course->getKey()))
            ->where('status', $status)
            ->when(in_array($status, [CourseEnrollmentRequest::PENDING, CourseEnrollmentRequest::WAITLISTED, CourseEnrollmentRequest::PAYMENT_DUE], true),
                fn ($q) => $q->oldest('updated_at')->oldest('id'),
                fn ($q) => $q->latest('decided_at')->latest('id'));
    }
}
