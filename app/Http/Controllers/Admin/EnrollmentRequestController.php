<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CourseEnrollmentRequest;
use App\Services\Courses\CourseEnrollmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Staff decide on self-signed-up students' course enrolment requests. Gated by perm:courses.manage. */
class EnrollmentRequestController extends Controller
{
    public function __construct(private readonly CourseEnrollmentService $enrollment) {}

    public function index(): View
    {
        return view('admin.enrollment-requests.index', [
            'pending' => CourseEnrollmentRequest::query()->pending()
                ->with(['student:id,name,name_en,roll,phone,email,guardian_name', 'course:id,title'])->oldest()->get(),
            'recent' => CourseEnrollmentRequest::query()->where('status', '!=', CourseEnrollmentRequest::PENDING)
                ->with(['student:id,name,name_en,roll', 'course:id,title', 'decider:id,name,name_en'])->latest('decided_at')->limit(20)->get(),
        ]);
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
}
