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

            // Public preview (owner 2026-12-19): free first classes + the card's background image.
            'free_lessons' => ['nullable', 'integer', 'min:0', 'max:'.\App\Models\Course::MAX_FREE_LESSONS],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_cover' => ['sometimes', 'boolean'],

            // Registration (owner 2026-12-20): none | open | closed, the facts shown to visitors, how to pay.
            'registration' => ['sometimes', \Illuminate\Validation\Rule::in(\App\Models\Course::REGISTRATIONS)],
            'class_starts_on' => ['nullable', 'date'],
            'class_schedule' => ['nullable', 'string', 'max:150'],
            'class_mode' => ['nullable', 'string', 'max:100'],
            'fee' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:60000'],
            'registration_closes_at' => ['nullable', 'date'],
            'eligibility' => ['nullable', 'string', 'max:150'],
            'payment_info' => ['nullable', 'string', 'max:1000'],
            'details' => ['nullable', 'string', 'max:5000'],
            'group_link' => ['nullable', 'url:https', 'max:500'],

            // Course-topper rewards: position → points.
            'topper_rewards' => ['nullable', 'array', 'max:50'],
            'topper_rewards.*.position' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'topper_rewards.*.points' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /** The registration fields to save: empty strings become null. */
    public function registrationData(): array
    {
        $keys = ['class_starts_on', 'class_schedule', 'class_mode', 'fee', 'seats', 'registration_closes_at',
            'eligibility', 'payment_info', 'details', 'group_link'];
        $data = ['registration' => $this->input('registration', \App\Models\Course::REGISTRATION_NONE)];
        foreach ($keys as $key) {
            $value = $this->validated()[$key] ?? null;
            $data[$key] = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
        }

        return $data;
    }
}
