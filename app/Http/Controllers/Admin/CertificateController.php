<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\User;
use App\Services\Certificates\CertificateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin → course → সার্টিফিকেট: see who finished, issue (one or many), revoke. */
class CertificateController extends Controller
{
    public function __construct(private readonly CertificateService $certificates) {}

    public function index(Course $course): View
    {
        return view('admin.certificates.index', ['course' => $course, 'rows' => $this->certificates->candidates($course)]);
    }

    public function issue(Request $request, Course $course): RedirectResponse
    {
        $data = $request->validate(['user_ids' => ['required', 'array', 'min:1', 'max:500'], 'user_ids.*' => ['integer']]);
        $students = User::query()->students()->whereIn('users.id', $data['user_ids'])->get();
        foreach ($students as $s) {
            $this->certificates->issue($s, $course, $request->user());
        }

        return back()->with('success', __('certificates.issued', ['n' => bn($students->count())]));
    }

    public function revoke(Request $request, Certificate $certificate): RedirectResponse
    {
        $this->certificates->revoke($certificate);

        return back()->with('success', __('certificates.revoked'));
    }
}
