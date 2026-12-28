<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Students\StudentActing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Into a student's panel (view only, or as the student) and back out. */
class StudentActingController extends Controller
{
    public function __construct(private readonly StudentActing $acting) {}

    public function start(Request $request, User $student, string $mode): RedirectResponse
    {
        abort_unless($student->isStudent(), 404);
        $this->acting->start($request, $request->user(), $student, $mode);

        return redirect()->route('student.dashboard');
    }

    public function stop(Request $request): RedirectResponse
    {
        if (! StudentActing::active()) {
            return redirect('/');
        }
        $student = $request->user();
        $staff = $this->acting->stop($request);

        return match (true) {
            $staff === null => redirect()->route('login'),
            $staff->hasPermission('students.view') => redirect()->route('admin.students.show', $student),
            default => redirect()->route('admin.dashboard'),
        };
    }
}
