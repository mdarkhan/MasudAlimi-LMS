<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class CourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('courses.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_published' => ['sometimes', 'boolean'],

            // Free or paid (owner 2026-12-22). A payment still waiting for a decision must be settled before a course becomes free.
            'is_free' => ['sometimes', 'boolean', function (string $attribute, mixed $value, \Closure $fail) {
                $course = $this->route('course');
                if ($this->boolean('is_free') && $course instanceof \App\Models\Course && ! $course->is_free
                    && \App\Models\CourseEnrollmentRequest::query()->where('course_id', $course->getKey())->whereNotNull('trx_id')
                        ->whereIn('status', [\App\Models\CourseEnrollmentRequest::PENDING, \App\Models\CourseEnrollmentRequest::WAITLISTED])->exists()) {
                    $fail(__('courses.free_blocked_payment'));
                }
            }],
            'auto_certificate' => ['sometimes', 'boolean'],
            'certificate_lessons' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'attendance_choice' => ['sometimes', 'boolean'],
            'online_needs_reason' => ['sometimes', 'boolean'],

            // Public preview (owner 2026-12-19): free first classes + the card's background image.
            'free_lessons' => ['nullable', 'integer', 'min:0', 'max:'.\App\Models\Course::MAX_FREE_LESSONS],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_cover' => ['sometimes', 'boolean'],

            // Registration (owner 2026-12-20): none | open | closed, the facts shown to visitors, how to pay.
            'registration' => ['sometimes', \Illuminate\Validation\Rule::in(\App\Models\Course::REGISTRATIONS)],
            'class_starts_on' => ['nullable', 'date'],
            'class_ends_on' => ['nullable', 'date', 'after_or_equal:class_starts_on'],
            'class_schedule' => ['nullable', 'string', 'max:150'],
            'class_mode' => ['nullable', 'string', 'max:100'],
            'fee' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            // The price before an offer; `fee` is what is actually charged.
            'regular_fee' => ['nullable', 'integer', 'min:0', 'max:1000000', function (string $attribute, mixed $value, \Closure $fail) {
                if ($this->boolean('is_free') || (int) $value <= 0) {
                    return;
                }
                if ((int) $this->input('fee') <= 0) {
                    $fail(__('registration.regular_fee_needs_fee'));
                } elseif ((int) $value < (int) $this->input('fee')) {
                    $fail(__('registration.regular_fee_low'));
                }
            }],
            'seats' => ['nullable', 'integer', 'min:1', 'max:60000'],
            'seats_by_gender' => ['sometimes', 'boolean'],
            'seats_female' => ['nullable', 'integer', 'min:1', 'max:60000'],
            'seats_male' => ['nullable', 'integer', 'min:1', 'max:60000'],
            'audience_female' => ['sometimes', 'boolean'],
            'audience_male' => ['sometimes', 'boolean'],
            'audience_children' => ['sometimes', 'boolean'],
            'payment_account_ids' => ['nullable', 'array'],
            'payment_account_ids.*' => ['integer', 'exists:payment_accounts,id'],
            'registration_closes_at' => ['nullable', 'date'],
            'eligibility' => ['nullable', 'string', 'max:150'],
            'payment_info' => ['nullable', 'string', 'max:1000'],
            'details' => ['nullable', 'string', 'max:20000'],
            'group_link' => ['nullable', 'url:https', 'max:500'],

            // Course-topper rewards: position → points.
            'topper_rewards' => ['nullable', 'array', 'max:50'],
            'topper_rewards.*.position' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'topper_rewards.*.points' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /** The registration fields to save: empty strings become null; the details HTML is cleaned to the allow-list. */
    public function registrationData(): array
    {
        $keys = ['class_starts_on', 'class_ends_on', 'class_schedule', 'class_mode', 'fee', 'regular_fee', 'seats', 'registration_closes_at',
            'eligibility', 'group_link'];
        $data = ['registration' => $this->input('registration', \App\Models\Course::REGISTRATION_NONE)];
        foreach ($keys as $key) {
            $value = $this->validated()[$key] ?? null;
            $data[$key] = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
        }
        $data['is_free'] = $this->boolean('is_free');
        // The ustaz's choice per free course (off until ticked); the class count only together with it, empty = every class.
        $data['auto_certificate'] = $data['is_free'] && $this->boolean('auto_certificate');
        $needed = $this->validated()['certificate_lessons'] ?? null;
        $data['certificate_lessons'] = $data['auto_certificate'] && filled($needed) ? (int) $needed : null;
        foreach (['attendance_choice', 'online_needs_reason', 'audience_female', 'audience_male', 'audience_children'] as $key) {
            $data[$key] = $this->boolean($key);
        }
        // Seats per gender only when that choice is ticked; then the single total is not used.
        $byGender = $this->boolean('seats_by_gender');
        $data['seats_female'] = $byGender ? ($this->validated()['seats_female'] ?? null) : null;
        $data['seats_male'] = $byGender ? ($this->validated()['seats_male'] ?? null) : null;
        if ($byGender && ($data['seats_female'] || $data['seats_male'])) {
            $data['seats'] = null;
        }
        $ids = array_values(array_unique(array_map('intval', $this->validated()['payment_account_ids'] ?? [])));
        $data['payment_account_ids'] = $ids === [] ? null : $ids;

        $details = \App\Support\RichText::toHtml($this->validated()['details'] ?? null);
        $data['details'] = $details === '' ? null : $details;

        return $data;
    }
}
