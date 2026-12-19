<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Services\Courses\CourseEnrollmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Course registration page (owner 2026-12-20): /course/{slug}/register. A guest sees the course facts and is
 * asked to sign up or sign in (and is brought back here afterwards); a student fills one short form — phone,
 * then how the fee was paid or a scholarship request. All rules live in CourseEnrollmentService::register().
 */
class CourseRegistrationController extends Controller
{
    public function __construct(private readonly CourseEnrollmentService $enrollment) {}

    public function show(Request $request, Course $course): View|RedirectResponse
    {
        abort_unless($course->is_published && $course->requiresEnrollment(), 404);

        $user = $request->user();
        if ($user === null) {
            // Signing up or in from here comes back to this page (RegisterController / Google / login use intended()).
            $request->session()->put('url.intended', route('courses.register', $course));
        }

        $existing = $user?->isStudent()
            ? CourseEnrollmentRequest::query()->where('user_id', $user->getKey())->where('course_id', $course->getKey())->first()
            : null;

        return view('public.courses.register', [
            'course' => $course,
            'state' => match (true) {
                $user === null => 'guest',
                ! $user->isStudent() => 'staff',
                $course->students()->whereKey($user->getKey())->exists() => 'enrolled',
                $existing?->isOpen() === true => 'waiting',
                ! $course->registrationOpenAt() => 'closed',
                default => 'form',
            },
            'existing' => $existing,
            'seatsLeft' => $course->seatsLeft(),
            'user' => $user,
        ]);
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        abort_unless($course->is_published && $course->requiresEnrollment(), 404);

        $scholarship = $course->hasFee() && $request->boolean('scholarship');
        $paid = $course->hasFee() && ! $scholarship;

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30', 'regex:/^[+০-৯0-9\s-]{6,30}$/u'],
            'scholarship' => ['sometimes', 'boolean'],
            'payment_method' => [Rule::requiredIf($paid), 'nullable', Rule::in(CourseEnrollmentRequest::PAYMENT_METHODS)],
            'payer_number' => [Rule::requiredIf($paid), 'nullable', 'string', 'max:30', 'regex:/^[+০-৯0-9\s-]{6,30}$/u'],
            'trx_id' => [Rule::requiredIf($paid), 'nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\s-]{4,40}$/'],
            'message' => [Rule::requiredIf($scholarship), 'nullable', 'string', 'max:500'],
            'eligible' => filled($course->eligibility) ? ['accepted'] : ['nullable'],
        ], [
            'phone.regex' => __('registration.phone_invalid'),
            'payer_number.regex' => __('registration.phone_invalid'),
            'trx_id.regex' => __('registration.trx_invalid'),
            'message.required' => __('registration.scholarship_reason_required'),
            'eligible.accepted' => __('registration.eligible_required'),
        ]);

        $row = $this->enrollment->register($request->user(), $course, ['scholarship' => $scholarship] + $data);

        return redirect()->route('courses.register', $course)->with('success', __(
            $row->status === CourseEnrollmentRequest::WAITLISTED ? 'registration.done_waitlisted' : 'registration.done',
            ['course' => $course->title],
        ));
    }
}
