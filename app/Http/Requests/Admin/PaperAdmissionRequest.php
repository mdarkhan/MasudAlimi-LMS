<?php

namespace App\Http\Requests\Admin;

use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\User;
use App\Services\Import\BengaliText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A paper admission form typed in by staff (owner 2026-12-25). Payment details are checked again by CourseEnrollmentService. */
class PaperAdmissionRequest extends FormRequest
{
    private const PHONE = 'regex:/^[+০-৯0-9\s-]{6,30}$/u';

    private const ENGLISH = 'regex:/^[A-Za-z][A-Za-z .\'\-]*$/';

    public function authorize(): bool
    {
        return true;   // the route's perm: middleware decides
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'roll' => $this->input('who') === 'existing' ? User::normaliseRoll((string) $this->input('roll')) : null,
            'amount' => filled($this->input('amount')) ? BengaliText::toLatinDigits(trim((string) $this->input('amount'))) : null,
        ]);
    }

    public function rules(): array
    {
        $new = $this->input('who') !== 'existing';
        $course = filled($this->input('course_id')) ? Course::query()->where('is_published', true)->find((int) $this->input('course_id')) : null;
        $gated = $course !== null && $course->requiresEnrollment();
        $feeAsked = $gated && $course->hasFee();
        $paid = $feeAsked && $this->input('fee_status') !== 'waived';
        $method = $this->input('payment_method');
        $cash = $method === CourseEnrollmentRequest::CASH;
        $attendance = $gated && $course->attendance_choice;

        return [
            'who' => ['required', Rule::in(['new', 'existing'])],
            'roll' => [Rule::requiredIf(! $new), 'nullable', 'string', 'max:50'],
            'name' => ['exclude_unless:who,new', 'required', 'string', 'max:150'],
            'name_en' => ['exclude_unless:who,new', 'nullable', 'string', 'max:150', self::ENGLISH],
            'guardian_name' => ['exclude_unless:who,new', 'required', 'string', 'max:150'],
            'guardian_name_en' => ['exclude_unless:who,new', 'nullable', 'string', 'max:150', self::ENGLISH],
            'phone' => ['exclude_unless:who,new', 'required', 'string', 'max:30', self::PHONE],
            'gender' => [Rule::requiredIf($new), 'nullable', Rule::in(User::GENDERS)],   // an existing student: only used when the account has none
            'confirm_new' => ['sometimes', 'boolean'],
            'course_id' => [Rule::requiredIf(! $new), 'nullable', 'integer', Rule::exists('courses', 'id')->where('is_published', true)],
            'attendance' => [Rule::excludeIf(! $attendance), 'required', Rule::in(Course::ATTENDANCES)],
            'attendance_reason' => [Rule::excludeIf(! $attendance), Rule::requiredIf($attendance && $course->online_needs_reason && $this->input('attendance') === 'online'),
                'nullable', 'string', 'max:500'],
            'fee_status' => [Rule::excludeIf(! $feeAsked), 'required', Rule::in(['paid', 'waived'])],
            'payment_method' => [Rule::excludeIf(! $paid), 'required', Rule::in(CourseEnrollmentRequest::PAYMENT_METHODS)],
            'payment_account_id' => [Rule::excludeIf(! $paid || $cash), Rule::requiredIf($paid && ! $cash && $course->paymentAccounts()->isNotEmpty()), 'nullable', 'integer'],
            'payment_via' => [Rule::excludeIf(! $paid || ! in_array($method, CourseEnrollmentRequest::NAMED_METHODS, true)), 'required', 'string', 'max:60'],
            'payer_number' => [Rule::excludeIf(! $paid || $cash), 'required', 'string', 'max:30', self::PHONE],
            'trx_id' => [Rule::excludeIf(! $paid), 'required', 'string', 'max:40', $cash ? 'regex:/^[A-Za-z0-9০-৯\s\/-]{1,40}$/u' : 'regex:/^[A-Za-z0-9\s-]{4,40}$/'],
            'amount' => [Rule::excludeIf(! $paid), 'required', 'integer', 'min:1', 'max:1000000'],
            'paid_on' => [Rule::excludeIf(! $paid), 'required', 'date', 'before_or_equal:today', 'after_or_equal:'.now()->subYear()->toDateString()],
        ];
    }

    public function messages(): array
    {
        $cash = $this->input('payment_method') === CourseEnrollmentRequest::CASH;

        return [
            'required' => __('registration.field_required'),
            'integer' => __('registration.field_number'),
            'date' => __('registration.field_date'),
            'phone.regex' => __('registration.phone_invalid'),
            'payer_number.regex' => __('registration.phone_invalid'),
            'name_en.regex' => __('signup.needs_english'),
            'guardian_name_en.regex' => __('signup.needs_english'),
            'trx_id.regex' => __($cash ? 'registration.receipt_invalid' : 'registration.trx_invalid'),
            'paid_on.before_or_equal' => __('registration.paid_on_future'),
        ];
    }
}
