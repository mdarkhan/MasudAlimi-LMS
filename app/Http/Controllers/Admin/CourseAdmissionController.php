<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StudentCourseAdmissionRequest;
use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\User;
use App\Services\Import\BengaliText;
use App\Services\Students\StudentAdmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Put an EXISTING student on a course from the office (owner 2026-12-26): find them by roll or name, pick the course, and record
 * the fee paid or the scholarship given. Reached from the student's page and from the course applications page; one form.
 */
class CourseAdmissionController extends Controller
{
    public function create(Request $request): View
    {
        $student = $request->filled('student') ? User::query()->students()->find((int) $request->query('student')) : null;
        $search = trim(mb_substr((string) $request->query('q', ''), 0, 100));
        $courses = StudentAdmissionService::courses();

        // Courses the student is already on, or already waiting for, are left out of the list.
        $taken = $student ? $student->enrolledCourses()->pluck('courses.id')
            ->merge(CourseEnrollmentRequest::query()->where('user_id', $student->getKey())
                ->whereIn('status', [CourseEnrollmentRequest::PENDING, CourseEnrollmentRequest::WAITLISTED, CourseEnrollmentRequest::PAYMENT_DUE])
                ->pluck('course_id')) : collect();
        $open = $courses->reject(fn (Course $c) => $taken->contains($c->id))->values();

        return view('admin.students.course-admission', [
            'student' => $student,
            'search' => $search,
            'found' => $student === null && $search !== '' ? $this->find($search) : collect(),
            'courses' => $open,
            'onCourses' => $student ? $courses->filter(fn (Course $c) => $taken->contains($c->id))->values() : collect(),
            'course' => (string) old('course_id', (string) $request->query('course', '')),
            'rules' => StudentAdmissionService::formRules($open),
            'methods' => StudentAdmissionService::methods(),
        ]);
    }

    public function store(StudentCourseAdmissionRequest $request, User $student, StudentAdmissionService $admissions): RedirectResponse
    {
        $done = $admissions->enrolExisting($student, $request->validated(), $request->user());

        return redirect()->route('admin.course-admission.create', ['student' => $student->getKey()])->with('course_admitted', [
            'course' => $done['course']->title,
            'course_id' => $done['course']->getKey(),
            'status' => $done['status'],
        ]);
    }

    /** Roll first (exact, Bengali digits too), then names; at most ten. */
    private function find(string $search)
    {
        $latin = BengaliText::toLatinDigits($search);

        return User::query()->students()
            ->where(fn ($w) => $w->where('roll', User::normaliseRoll($search))
                ->orWhere('name', 'like', "%{$search}%")->orWhere('name_en', 'like', "%{$search}%")
                ->orWhere('phone', 'like', '%'.$latin.'%'))
            ->orderByRaw('roll = ? desc', [User::normaliseRoll($search)])->orderByRoll()
            ->limit(10)->get(['id', 'roll', 'name', 'name_en', 'gender', 'phone', 'status']);
    }
}
