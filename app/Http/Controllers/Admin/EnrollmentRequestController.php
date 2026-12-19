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
        CourseEnrollmentRequest::PENDING, CourseEnrollmentRequest::WAITLISTED,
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
                ->with(['student:id,name,name_en,roll,phone,email,guardian_name', 'course:id,title', 'decider:id,name,name_en'])
                ->paginate(PerPage::resolve($request))->withQueryString(),
            'seatsLeft' => $course?->seatsLeft(),
            'enrolled' => $course?->students()->count(),
        ]);
    }

    /** CSV of the filtered list (for the ustaz's own register / a phone list). */
    public function export(Request $request): StreamedResponse
    {
        [$course, $status] = $this->filters($request);
        $rows = $this->query($course, $status)->with(['student:id,name,name_en,roll,phone,email', 'course:id,title'])->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['course', 'roll', 'name', 'phone', 'email', 'status', 'payment_method', 'payer_number', 'trx_id', 'scholarship', 'message', 'submitted_at']);
            foreach ($rows as $r) {
                fputcsv($out, array_map('csv_safe', [
                    $r->course?->title, $r->student?->roll, $r->student?->name, $r->phone ?: $r->student?->phone, $r->student?->email,
                    $r->status, $r->payment_method, $r->payer_number, $r->trx_id, $r->scholarship ? 'yes' : '',
                    $r->message, $r->updated_at?->format('Y-m-d H:i'),
                ]));
            }
            fclose($out);
        }, 'registrations-'.($course?->slug ?? 'all').'-'.$status.'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function approve(Request $request, CourseEnrollmentRequest $enrollmentRequest): RedirectResponse
    {
        $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $ok = $this->enrollment->approve($enrollmentRequest, $request->user(), $request->input('note'));

        return back()->with($ok ? 'success' : 'error', __($ok ? 'enrollment.approved_flash' : 'enrollment.already_decided'));
    }

    public function reject(Request $request, CourseEnrollmentRequest $enrollmentRequest): RedirectResponse
    {
        $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $ok = $this->enrollment->reject($enrollmentRequest, $request->user(), $request->input('note'));

        return back()->with($ok ? 'success' : 'error', __($ok ? 'enrollment.rejected_flash' : 'enrollment.already_decided'));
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
            ->when(in_array($status, [CourseEnrollmentRequest::PENDING, CourseEnrollmentRequest::WAITLISTED], true),
                fn ($q) => $q->oldest('updated_at')->oldest('id'),
                fn ($q) => $q->latest('decided_at')->latest('id'));
    }
}
