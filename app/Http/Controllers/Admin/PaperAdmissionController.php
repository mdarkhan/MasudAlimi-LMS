<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PaperAdmissionRequest;
use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Services\Students\PaperAdmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Paper admission (owner 2026-12-25): the printable form, and the one page where staff type a filled-in form. */
class PaperAdmissionController extends Controller
{
    public function create(): View
    {
        $courses = $this->courses();

        return view('admin.students.admission', [
            'courses' => $courses,
            // What the page needs to know about each course to show only the fields that matter.
            'rules' => $courses->mapWithKeys(fn (Course $c) => [$c->id => [
                'fee' => $c->requiresEnrollment() && $c->hasFee() ? (int) $c->fee : 0,
                'attendance' => $c->requiresEnrollment() && $c->attendance_choice,
                'reason' => (bool) $c->online_needs_reason,
                'accounts' => $c->requiresEnrollment() && $c->hasFee()
                    ? $c->paymentAccounts()->map(fn ($a) => ['id' => $a->id, 'label' => $a->label])->values() : [],
            ]]),
            'methods' => array_merge([CourseEnrollmentRequest::CASH], array_diff(CourseEnrollmentRequest::PAYMENT_METHODS, [CourseEnrollmentRequest::CASH])),
        ]);
    }

    public function store(PaperAdmissionRequest $request, PaperAdmissionService $admissions): RedirectResponse
    {
        $done = $admissions->admit($request->validated(), $request->user());
        $student = $done['student'];

        // Shown once, like every temporary password: flashed for the slip, never stored or logged in plain text.
        return redirect()->route('admin.students.admission')->with('admitted', [
            'id' => $student->getKey(), 'name' => $student->name, 'roll' => $student->roll, 'phone' => $student->phone,
            'password' => $done['password'], 'course' => $done['course']?->title, 'status' => $done['status'],
        ]);
    }

    /** Two forms on one A4 page, for one course or with the course left blank. */
    public function paper(Request $request): View
    {
        $courses = $this->courses();

        return view('admin.students.admission-paper', [
            'courses' => $courses,
            'course' => $courses->firstWhere('id', $request->integer('course')),
        ]);
    }

    private function courses(): Collection
    {
        return Course::query()->where('is_published', true)->orderBy('is_free')->orderBy('sort_order')->orderBy('id')->get();
    }
}
