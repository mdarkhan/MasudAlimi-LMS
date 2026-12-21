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
        [$course, $status] = $this->filters($request);

        $counts = CourseEnrollmentRequest::query()
            ->when($course, fn ($q) => $q->where('course_id', $course->getKey()))
            ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('admin.enrollment-requests.index', [
            'courses' => Course::query()->whereIn('id', CourseEnrollmentRequest::query()->select('course_id'))
                ->orderBy('sort_order')->get(['id', 'title', 'slug', 'seats', 'registration', 'fee']),
            'course' => $course,
            'status' => $status,
            'counts' => $counts,
            'rows' => $this->query($course, $status)
                ->with(['student:id,name,name_en,roll,phone,email,guardian_name,guardian_name_en,gender', 'course:id,title,fee',
                    'decider:id,name,name_en', 'account'])
                ->paginate(PerPage::resolve($request))->withQueryString(),
            'seatRows' => $course?->seatRows() ?? [],
            'enrolled' => $course?->students()->count(),
            'accounts' => \App\Models\PaymentAccount::query()->ordered()->get(),
            'isSuper' => $request->user()->hasRole(\App\Models\Role::SUPER_ADMIN),
            // A transaction id given in more than one live registration is flagged on the card.
            'dupTrx' => CourseEnrollmentRequest::query()->whereNotNull('trx_id')->where('status', '!=', CourseEnrollmentRequest::REJECTED)
                ->select('trx_id')->groupBy('trx_id')->havingRaw('COUNT(*) > 1')->pluck('trx_id')->flip(),
        ]);
    }

    /** CSV of the filtered list (for the ustaz's own register / a phone list). */
    public function export(Request $request): StreamedResponse
    {
        [$course, $status] = $this->filters($request);
        $rows = $this->query($course, $status)->with(['student:id,name,name_en,roll,phone,email,gender', 'course:id,title', 'account'])->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['course', 'roll', 'name', 'gender', 'phone', 'email', 'status', 'account', 'payment_method', 'payment_via', 'payer_number',
                'trx_id', 'amount', 'paid_on', 'course_fee', 'scholarship_percent', 'scholarship_granted', 'message', 'submitted_at']);
            foreach ($rows as $r) {
                fputcsv($out, array_map('csv_safe', [
                    $r->course?->title, $r->student?->roll, $r->student?->name, $r->student?->gender, $r->phone ?: $r->student?->phone, $r->student?->email,
                    $r->status, $r->account?->label, $r->payment_method, $r->payment_via, $r->payer_number, $r->trx_id, $r->amount, $r->paid_on?->format('Y-m-d'),
                    $r->course_fee, $r->scholarship ? ($r->scholarship_percent ?? 100) : '', $r->scholarship_granted, $r->message, $r->updated_at?->format('Y-m-d H:i'),
                ]));
            }
            fclose($out);
        }, 'registrations-'.($course?->slug ?? 'all').'-'.$status.'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function approve(Request $request, CourseEnrollmentRequest $enrollmentRequest): RedirectResponse
    {
        $request->validate(['note' => ['nullable', 'string', 'max:500'], 'scholarship_granted' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $ok = $this->enrollment->approve($enrollmentRequest, $request->user(), $request->input('note'),
            $request->filled('scholarship_granted') ? (int) $request->input('scholarship_granted') : null);

        return back()->with($ok ? 'success' : 'error', __($ok ? 'enrollment.approved_flash' : 'enrollment.already_decided'));
    }

    public function reject(Request $request, CourseEnrollmentRequest $enrollmentRequest): RedirectResponse
    {
        $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $ok = $this->enrollment->reject($enrollmentRequest, $request->user(), $request->input('note'));

        return back()->with($ok ? 'success' : 'error', __($ok ? 'enrollment.rejected_flash' : 'enrollment.already_decided'));
    }

    /** Super admin only (route group): fix a registration's phone or payment details typed wrongly. */
    public function correct(Request $request, CourseEnrollmentRequest $enrollmentRequest): RedirectResponse
    {
        $phone = ['string', 'max:30', 'regex:/^[+০-৯0-9\s-]{6,30}$/u'];
        $data = $request->validate([
            'phone' => ['required', ...$phone],
            'payment_account_id' => ['nullable', 'integer', 'exists:payment_accounts,id'],
            'payment_method' => ['nullable', \Illuminate\Validation\Rule::in(CourseEnrollmentRequest::PAYMENT_METHODS)],
            'payment_via' => ['nullable', 'string', 'max:60'],
            'payer_number' => ['nullable', ...$phone],
            'trx_id' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9০-৯\s\/-]{1,40}$/u'],
            'amount' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'paid_on' => ['nullable', 'date', 'before_or_equal:today'],
            'scholarship_percent' => ['nullable', 'integer', 'min:1', 'max:100'],
            'scholarship_granted' => ['nullable', 'integer', 'min:0', 'max:100'],
        ], [
            'phone.regex' => __('registration.phone_invalid'),
            'payer_number.regex' => __('registration.phone_invalid'),
            'trx_id.regex' => __('registration.trx_invalid'),
        ]);

        $this->enrollment->correct($enrollmentRequest, $request->user(), $data);

        return back()->with('success', __('enrollment.corrected_flash'));
    }

    /** Super admin only (route group): approve a rejected registration, or cancel an approved one. */
    public function changeDecision(Request $request, CourseEnrollmentRequest $enrollmentRequest): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', \Illuminate\Validation\Rule::in([CourseEnrollmentRequest::APPROVED, CourseEnrollmentRequest::REJECTED])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $ok = $this->enrollment->changeDecision($enrollmentRequest, $request->user(), $data['status'], $data['note'] ?? null);

        return back()->with($ok ? 'success' : 'error', __($ok ? 'enrollment.decision_changed_flash' : 'enrollment.already_decided'));
    }

    /** @return array{0: ?Course, 1: string} */
    private function filters(Request $request): array
    {
        $course = $request->filled('course') ? Course::query()->find((int) $request->query('course')) : null;
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : CourseEnrollmentRequest::PENDING;

        return [$course, $status];
    }

    /** @return Builder<CourseEnrollmentRequest> */
    private function query(?Course $course, string $status): Builder
    {
        return CourseEnrollmentRequest::query()
            ->when($course, fn ($q) => $q->where('course_id', $course->getKey()))
            ->where('status', $status)
            ->when(in_array($status, [CourseEnrollmentRequest::PENDING, CourseEnrollmentRequest::WAITLISTED, CourseEnrollmentRequest::PAYMENT_DUE], true),
                fn ($q) => $q->oldest('updated_at')->oldest('id'),
                fn ($q) => $q->latest('decided_at')->latest('id'));
    }
}
