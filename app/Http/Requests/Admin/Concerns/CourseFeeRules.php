<?php

namespace App\Http\Requests\Admin\Concerns;

use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use Illuminate\Validation\Rule;

/**
 * The course part of a staff entry (owner 2026-12-25/26): a new student's page and an existing student's "put on a course" page
 * ask the same things — how the student attends, and whether the fee was paid, waived or partly given as a scholarship.
 * CourseEnrollmentService checks the payment again.
 */
trait CourseFeeRules
{
    private const PHONE = 'regex:/^[+০-৯0-9\s-]{6,30}$/u';

    protected function chosenCourse(): ?Course
    {
        return filled($this->input('course_id')) ? Course::query()->where('is_published', true)->find((int) $this->input('course_id')) : null;
    }

    /** @return array<string, mixed> */
    protected function courseFeeRules(?Course $course): array
    {
        $gated = $course !== null && $course->requiresEnrollment();
        $feeAsked = $gated && $course->hasFee();
        $feeStatus = $this->input('fee_status');
        $part = $feeAsked && $feeStatus === 'scholarship';
        $fundPart = $feeAsked && $feeStatus === 'fund_part';
        $paid = $feeAsked && (in_array($feeStatus, ['paid', 'fund_full', 'fund_part'], true) || ($part && $this->input('rest') === 'now'));
        $method = $this->input('payment_method');
        $cash = $method === CourseEnrollmentRequest::CASH;
        $attendance = $gated && $course->attendance_choice;

        return [
            'course_id' => ['nullable', 'integer', Rule::exists('courses', 'id')->where('is_published', true)],
            'attendance' => [Rule::excludeIf(! $attendance), 'required', Rule::in(Course::ATTENDANCES)],
            'attendance_reason' => [Rule::excludeIf(! $attendance), Rule::requiredIf($attendance && $course->online_needs_reason && $this->input('attendance') === 'online'),
                'nullable', 'string', 'max:500'],
            'fee_status' => [Rule::excludeIf(! $feeAsked), 'required', Rule::in(['paid', 'fund_full', 'fund_part', 'scholarship', 'waived'])],
            // Part from the সমাজ কল্যাণ ফান্ড: less than the whole fee and not more than the amount paid (the rest is the student's own).
            'fund_amount' => [Rule::excludeIf(! $fundPart), 'required', 'integer', 'min:1', 'max:'.max(1, (int) ($course?->fee ?? 1) - 1), 'lte:amount'],
            'scholarship_percent' => [Rule::excludeIf(! $part), 'required', 'integer', 'min:1', 'max:99'],
            'rest' => [Rule::excludeIf(! $part), 'required', Rule::in(['now', 'later'])],
            'payment_method' => [Rule::excludeIf(! $paid), 'required', Rule::in(CourseEnrollmentRequest::PAYMENT_METHODS)],
            'payment_account_id' => [Rule::excludeIf(! $paid || $cash), Rule::requiredIf($paid && ! $cash && $course->paymentAccounts()->isNotEmpty()), 'nullable', 'integer'],
            'payment_via' => [Rule::excludeIf(! $paid || ! in_array($method, CourseEnrollmentRequest::NAMED_METHODS, true)), 'required', 'string', 'max:60'],
            'payer_number' => [Rule::excludeIf(! $paid || $cash), 'required', 'string', 'max:30', self::PHONE],
            'trx_id' => [Rule::excludeIf(! $paid), 'required', 'string', 'max:40', $cash ? 'regex:/^[A-Za-z0-9০-৯\s\/-]{1,40}$/u' : 'regex:/^[A-Za-z0-9\s-]{4,40}$/'],
            'amount' => [Rule::excludeIf(! $paid), 'required', 'integer', 'min:1', 'max:1000000'],
            'paid_on' => [Rule::excludeIf(! $paid), 'required', 'date', 'before_or_equal:today', 'after_or_equal:'.now()->subYear()->toDateString()],
        ];
    }

    /** @return array<string, string> */
    protected function courseFeeMessages(): array
    {
        $cash = $this->input('payment_method') === CourseEnrollmentRequest::CASH;

        return [
            'required' => __('registration.field_required'),
            'integer' => __('registration.field_number'),
            'date' => __('registration.field_date'),
            'phone.regex' => __('registration.phone_invalid'),
            'payer_number.regex' => __('registration.phone_invalid'),
            'trx_id.regex' => __($cash ? 'registration.receipt_invalid' : 'registration.trx_invalid'),
            'paid_on.before_or_equal' => __('registration.paid_on_future'),
            'fund_amount.max' => __('admission.fund_part_range'),
            'fund_amount.lte' => __('admission.fund_too_much'),
            'scholarship_percent.min' => __('admission.percent_range'),
            'scholarship_percent.max' => __('admission.percent_range'),
        ];
    }
}
