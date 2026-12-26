<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\CourseFeeRules;
use App\Models\User;
use App\Services\Import\BengaliText;
use App\Support\Features;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** A new student entered by staff, with or without a course and its fee (owner 2026-12-25). Payment details are checked again by CourseEnrollmentService. */
class StudentStoreRequest extends FormRequest
{
    use CourseFeeRules;

    private const ENGLISH = 'regex:/^[A-Za-z][A-Za-z .\'\-]*$/';

    public function authorize(): bool
    {
        return $this->user()?->hasPermission('students.create') ?? false;
    }

    /** Course and fee may be entered here only by staff who may manage courses, and while the feature is on. */
    public static function withCourse(?User $staff): bool
    {
        return Features::on('paper_admission') && ($staff?->hasPermission('courses.manage') ?? false);
    }

    /** The roll is normalised (Bengali → Latin) before the uniqueness check, so "২৫" and "25" cannot both be created. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'roll' => trim((string) User::normaliseRoll((string) $this->input('roll'))) ?: null,
            'password_mode' => $this->input('password_mode') ?: 'generate',
            'course_id' => self::withCourse($this->user()) ? $this->input('course_id') : null,
            'amount' => filled($this->input('amount')) ? BengaliText::toLatinDigits(trim((string) $this->input('amount'))) : null,
            'scholarship_percent' => filled($this->input('scholarship_percent')) ? BengaliText::toLatinDigits(trim((string) $this->input('scholarship_percent'))) : null,
            'fund_amount' => filled($this->input('fund_amount')) ? BengaliText::toLatinDigits(trim((string) $this->input('fund_amount'))) : null,
        ]);
    }

    public function rules(): array
    {
        $course = $this->chosenCourse();
        $gated = $course !== null && $course->requiresEnrollment();

        return [
            'roll' => ['nullable', 'string', 'max:50', Rule::unique('users', 'roll')],
            'name' => ['required', 'string', 'max:150'],
            'name_en' => ['nullable', 'string', 'max:150', self::ENGLISH],
            'guardian_name' => ['required', 'string', 'max:150'],
            'guardian_name_en' => ['nullable', 'string', 'max:150', self::ENGLISH],
            'phone' => [Rule::requiredIf($gated), 'nullable', 'string', 'max:30', self::PHONE],
            'gender' => ['required', Rule::in(User::GENDERS)],
            'email' => ['nullable', 'email', 'max:190', Rule::unique('users', 'email')],
            'password_mode' => ['required', Rule::in(['manual', 'generate'])],
            'password' => ['exclude_unless:password_mode,manual', 'required', Password::min(6)],
            'confirm_new' => ['sometimes', 'boolean'],
        ] + $this->courseFeeRules($course);
    }

    public function messages(): array
    {
        return [
            'roll.unique' => __('admission.roll_taken', ['roll' => bn((string) $this->input('roll'))]),
            'gender.required' => __('admission.gender_required'),
            'email.email' => __('admission.email_invalid'),
            'email.unique' => __('admission.email_taken'),
            'name_en.regex' => __('signup.needs_english'),
            'guardian_name_en.regex' => __('signup.needs_english'),
        ] + $this->courseFeeMessages();
    }
}
