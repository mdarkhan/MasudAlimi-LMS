<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\User;
use App\Services\Courses\CourseEnrollmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Who is enrolled in a course. Gated by perm:courses.manage on the routes. */
class CourseStudentController extends Controller
{
    public function __construct(private readonly CourseEnrollmentService $enrollment) {}

    public function index(Course $course): View
    {
        $enrolled = $course->students()->orderByRoll()->get(['users.id', 'name', 'roll', 'status']);

        return view('admin.courses.students', [
            'course' => $course,
            'enrolled' => $enrolled,
            'candidates' => User::query()->students()->where('status', User::STATUS_ACTIVE)
                ->whereNotIn('id', $enrolled->modelKeys())->orderByRoll()->get(['id', 'name', 'name_en', 'roll']),
        ]);
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        $data = $request->validate(['user_ids' => ['required', 'array', 'min:1'], 'user_ids.*' => ['integer']]);
        $added = $this->enrollment->enroll($course, array_map('intval', $data['user_ids']), $request->user());

        return back()->with('success', __('courses.enrolled_flash', ['n' => bn($added)]));
    }

    public function fromExams(Request $request, Course $course): RedirectResponse
    {
        $added = $this->enrollment->enrollExamParticipants($course, $request->user());

        return back()->with('success', __('courses.enrolled_from_exams_flash', ['n' => bn($added)]));
    }

    public function destroy(Request $request, Course $course, User $student): RedirectResponse
    {
        $this->enrollment->unenroll($course, $student, $request->user());

        return back()->with('success', __('courses.unenrolled_flash', ['name' => $student->name]));
    }
}
