<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\User;
use App\Services\Courses\CourseEnrollmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Who is enrolled in a course. Gated by perm:courses.manage on the routes. */
class CourseStudentController extends Controller
{
    public function __construct(private readonly CourseEnrollmentService $enrollment) {}

    /**
     * ?attendance=online|offline|unset and ?gender=male|female|unset narrow the list (owner 2026-12-22, 2026-12-28).
     * The two work together: each one's counts are of the students the other one leaves ("offline" → how many are women).
     */
    public function index(Request $request, Course $course): View
    {
        $enrolled = $course->students()->orderByRoll()->get(['users.id', 'name', 'name_en', 'roll', 'status', 'gender', 'phone']);
        $mode = in_array($request->query('attendance'), [...Course::ATTENDANCES, 'unset'], true) ? $request->query('attendance') : null;
        $gender = in_array($request->query('gender'), [...User::GENDERS, 'unset'], true) ? $request->query('gender') : null;
        $modeOf = fn (User $s) => $s->pivot->attendance ?? 'unset';
        $genderOf = fn (User $s) => $s->gender ?? 'unset';
        $ofMode = $mode ? $enrolled->filter(fn (User $s) => $modeOf($s) === $mode) : $enrolled;
        $ofGender = $gender ? $enrolled->filter(fn (User $s) => $genderOf($s) === $gender) : $enrolled;

        return view('admin.courses.students', [
            'course' => $course,
            'enrolled' => $enrolled,
            'shown' => ($gender ? $ofMode->filter(fn (User $s) => $genderOf($s) === $gender) : $ofMode)->values(),
            'mode' => $mode,
            'gender' => $gender,
            'counts' => $ofGender->countBy($modeOf)->put('all', $ofGender->count()),
            'genderCounts' => $ofMode->countBy($genderOf)->put('all', $ofMode->count()),
            'genderMissing' => $enrolled->contains(fn (User $s) => $s->gender === null),
            // Online / offline is shown for a course that asks it, or where someone already has it set.
            'showAttendance' => $course->attendance_choice || $enrolled->contains(fn (User $s) => $s->pivot->attendance !== null),
            // Students whose approved registration is cancelled with the removal: the confirm says so.
            'registered' => CourseEnrollmentRequest::query()->where('course_id', $course->getKey())
                ->where('status', CourseEnrollmentRequest::APPROVED)->pluck('user_id')->flip(),
            'candidates' => User::query()->students()->where('status', User::STATUS_ACTIVE)
                ->whereNotIn('id', $enrolled->modelKeys())->orderByRoll()->get(['id', 'name', 'name_en', 'roll']),
        ]);
    }

    /** How an enrolled student attends: online or offline. */
    public function attendance(Request $request, Course $course, User $student): RedirectResponse
    {
        $data = $request->validate(['attendance' => ['required', Rule::in(Course::ATTENDANCES)]]);
        $this->enrollment->setAttendance($course, $student, $data['attendance'], $request->user());

        return back()->with('success', __('courses.attendance_saved', ['name' => $student->display_name]));
    }

    /** The enrolled students as CSV, with how each one attends. */
    public function export(Course $course): StreamedResponse
    {
        $rows = $course->students()->orderByRoll()->get(['users.id', 'name', 'name_en', 'roll', 'status', 'gender', 'phone', 'email']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['roll', 'name', 'name_en', 'gender', 'phone', 'email', 'attendance', 'enrolled_at', 'status']);
            foreach ($rows as $s) {
                fputcsv($out, array_map('csv_safe', [$s->roll, $s->name, $s->name_en, $s->gender, $s->phone, $s->email,
                    $s->pivot->attendance, $s->pivot->enrolled_at, $s->status]));
            }
            fclose($out);
        }, 'students-'.$course->getKey().'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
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
        $this->enrollment->removeFromCourse($course, $student, $request->user());

        return back()->with('success', __('courses.unenrolled_flash', ['name' => $student->name]));
    }
}
