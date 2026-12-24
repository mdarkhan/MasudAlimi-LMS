<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\User;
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

        $state = match (true) {
            $user === null => 'guest',
            ! $user->isStudent() => 'staff',
            $course->students()->whereKey($user->getKey())->exists() => 'enrolled',
            $existing?->status === CourseEnrollmentRequest::PAYMENT_DUE => 'pay',
            $existing?->isOpen() === true => 'waiting',
            ! $course->registrationOpenAt() => 'closed',
            ! $course->allowsGender($user->gender) => 'not_for_you',
            default => 'form',
        };
        // The payment form is on screen. Coming back with a mistake to correct is the same visit, not a new one.
        if ($course->hasFee() && in_array($state, ['form', 'pay'], true) && ! $request->session()->has('errors')) {
            app(\App\Services\Tracking\Tracking::class)->now('begin_checkout', \App\Services\Tracking\Tracking::course($course, $state === 'pay' ? $existing->amountDue() : null));
        }

        return view('public.courses.register', [
            'course' => $course,
            'state' => $state,
            'existing' => $existing?->loadMissing('account'),
            // Without a known gender (asked on the form) the seat warning waits for the answer.
            'seatsLeft' => $user?->isStudent() && ($user->gender !== null || ! $course->hasGenderSeats()) ? $course->seatsLeft($user->gender) : null,
            'accounts' => $course->paymentAccounts(),
            'user' => $user,
        ]);
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        abort_unless($course->is_published && $course->requiresEnrollment(), 404);

        $user = $request->user();
        $scholarship = $course->hasFee() && $request->boolean('scholarship');
        $percent = $scholarship ? (int) \App\Services\Import\BengaliText::toLatinDigits(trim((string) $request->input('scholarship_percent', '100'))) : 0;
        // A scholarship request carries no payment: the ustaz decides the percentage first, then the rest is paid.
        $paid = $course->hasFee() && ! $scholarship;

        $request->merge(['scholarship_percent' => $scholarship ? $percent : null]);
        $data = $request->validate([
            'phone' => ['required', ...self::PHONE],
            'gender' => [Rule::requiredIf($user->gender === null && $course->needsGender()), 'nullable', Rule::in(User::GENDERS)],
            'attendance' => [Rule::requiredIf($course->attendance_choice), 'nullable', Rule::in(Course::ATTENDANCES)],
            'attendance_reason' => [Rule::requiredIf($course->attendance_choice && $course->online_needs_reason && $request->input('attendance') === 'online'),
                'nullable', 'string', 'max:500'],
            'scholarship' => ['sometimes', 'boolean'],
            'scholarship_percent' => [Rule::requiredIf($scholarship), 'nullable', 'integer', 'min:1', 'max:100'],
            'message' => [Rule::requiredIf($scholarship), 'nullable', 'string', 'max:500'],
        ] + $this->paymentRules($course, $paid), $this->messages(), $this->attributes());

        $row = $this->enrollment->register($request->user(), $course, ['scholarship' => $scholarship] + $data);
        $this->measure($course, $row);
        if ($row->scholarship) {
            return redirect()->route('courses.register', $course)->with('success', __('registration.done_scholarship', ['course' => $course->title]));
        }

        return redirect()->route('courses.register', $course)->with('success', __(
            $row->status === CourseEnrollmentRequest::WAITLISTED ? 'registration.done_waitlisted' : 'registration.done',
            ['course' => $course->title],
        ));
    }

    /** After a scholarship below 100 % was granted: the student sends the rest of the fee and its details. */
    public function pay(Request $request, Course $course): RedirectResponse
    {
        abort_unless($course->is_published && $course->requiresEnrollment(), 404);

        $data = $request->validate($this->paymentRules($course, true), $this->messages(), $this->attributes());
        $this->measure($course, $this->enrollment->payDue($request->user(), $course, $data));

        return redirect()->route('courses.register', $course)->with('success', __('registration.done', ['course' => $course->title]));
    }

    /**
     * Analytics: a sent payment is a purchase (staff still check it by hand), anything else an application. The id is our
     * own row, never the student's bKash / bank transaction id.
     */
    private function measure(Course $course, CourseEnrollmentRequest $row): void
    {
        $tracking = app(\App\Services\Tracking\Tracking::class);
        if ($row->amount) {
            $tracking->later('purchase', ['transaction_id' => 'REG-'.$row->getKey().'-'.$row->updated_at->getTimestamp()]
                + \App\Services\Tracking\Tracking::course($course, (int) $row->amount));
        } else {
            $tracking->later('generate_lead', ['lead_source' => $row->scholarship ? 'scholarship' : 'course_application', 'course' => $course->title]);
        }
    }

    private const PHONE = ['string', 'max:30', 'regex:/^[+০-৯0-9\s-]{6,30}$/u'];

    /** The payment fields, required when $paid. Cash to the ustaz: only the receipt number, amount and date. */
    private function paymentRules(Course $course, bool $paid): array
    {
        $cash = request()->input('payment_method') === CourseEnrollmentRequest::CASH;

        return [
            'payment_account_id' => [Rule::requiredIf($paid && ! $cash && $course->paymentAccounts()->isNotEmpty()), 'nullable', 'integer'],
            'payment_method' => [Rule::requiredIf($paid), 'nullable', Rule::in(CourseEnrollmentRequest::PAYMENT_METHODS)],
            'payment_via' => [Rule::requiredIf($paid && in_array(request()->input('payment_method'), CourseEnrollmentRequest::NAMED_METHODS, true)), 'nullable', 'string', 'max:60'],
            'payer_number' => [Rule::requiredIf($paid && ! $cash), 'nullable', ...self::PHONE],
            'trx_id' => [Rule::requiredIf($paid), 'nullable', 'string', 'max:40',
                $cash ? 'regex:/^[A-Za-z0-9০-৯\s\/-]{1,40}$/u' : 'regex:/^[A-Za-z0-9\s-]{4,40}$/'],
            'amount' => [Rule::requiredIf($paid), 'nullable', 'integer', 'min:1', 'max:1000000'],
            'paid_on' => [Rule::requiredIf($paid), 'nullable', 'date', 'before_or_equal:today', 'after_or_equal:'.now()->subYear()->toDateString()],
        ];
    }

    private function messages(): array
    {
        return [
            'required' => __('registration.field_required'),
            'integer' => __('registration.field_number'),
            'date' => __('registration.field_date'),
            'phone.regex' => __('registration.phone_invalid'),
            'payer_number.regex' => __('registration.phone_invalid'),
            'trx_id.regex' => __(request()->input('payment_method') === CourseEnrollmentRequest::CASH ? 'registration.receipt_invalid' : 'registration.trx_invalid'),
            'message.required' => __('registration.scholarship_reason_required'),
            'scholarship_percent.*' => __('registration.scholarship_percent_invalid'),
            'attendance.required' => __('registration.attendance_required'),
            'attendance_reason.required' => __('registration.attendance_reason_required'),
            'gender.required' => __('registration.gender_required'),
            'payment_via.required' => __(request()->input('payment_method') === 'bank' ? 'registration.bank_required' : 'registration.via_required'),
            'payment_account_id.required' => __('registration.account_required'),
            'paid_on.before_or_equal' => __('registration.paid_on_future'),
        ];
    }

    private function attributes(): array
    {
        return [
            'payment_method' => __('registration.method'),
            'payer_number' => __('registration.payer_number'),
            'trx_id' => __('registration.trx_id'),
            'amount' => __('registration.amount'),
            'paid_on' => __('registration.paid_on'),
        ];
    }
}
