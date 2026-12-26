<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\CourseFeeRules;
use App\Models\User;
use App\Services\Import\BengaliText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** An existing student put on a course by staff, with the fee or a scholarship (owner 2026-12-26). The student comes from the route. */
class StudentCourseAdmissionRequest extends FormRequest
{
    use CourseFeeRules;

    public function authorize(): bool
    {
        $student = $this->route('student');
        abort_unless($student instanceof User && $student->isStudent(), 404);   // staff accounts are never put on a course here

        return StudentStoreRequest::withCourse($this->user());
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount' => filled($this->input('amount')) ? BengaliText::toLatinDigits(trim((string) $this->input('amount'))) : null,
            'scholarship_percent' => filled($this->input('scholarship_percent')) ? BengaliText::toLatinDigits(trim((string) $this->input('scholarship_percent'))) : null,
            'fund_amount' => filled($this->input('fund_amount')) ? BengaliText::toLatinDigits(trim((string) $this->input('fund_amount'))) : null,
        ]);
    }

    public function rules(): array
    {
        $course = $this->chosenCourse();
        $student = $this->route('student');

        return [
            'course_id' => ['required', 'integer', Rule::exists('courses', 'id')->where('is_published', true)],
            // Optional (owner 2026-12-26): offered only when the account has none; it then fills the account's empty number.
            'phone' => ['nullable', 'string', 'max:30', self::PHONE],
            'gender' => [Rule::requiredIf($student instanceof User && $student->gender === null && $course?->needsGender()), 'nullable', Rule::in(User::GENDERS)],
            'note' => ['nullable', 'string', 'max:300'],
        ] + $this->courseFeeRules($course);
    }

    public function messages(): array
    {
        return ['gender.required' => __('admission.gender_required'), 'course_id.required' => __('admission.course_required')] + $this->courseFeeMessages();
    }
}
