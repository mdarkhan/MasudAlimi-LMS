<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Students\StudentAdmissionService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Paper admission (owner 2026-12-25): the printable form. A filled-in one is typed on the new student page. */
class PaperAdmissionController extends Controller
{
    /** Two forms on one A4 page, for one course or with the course left blank. */
    public function paper(Request $request): View
    {
        $courses = StudentAdmissionService::courses();

        return view('admin.students.admission-paper', [
            'courses' => $courses,
            'course' => $courses->firstWhere('id', $request->integer('course')),
        ]);
    }
}
