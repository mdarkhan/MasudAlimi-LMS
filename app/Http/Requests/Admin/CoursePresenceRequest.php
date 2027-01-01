<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** A course's হাজিরা rules (owner 2027-01-01). */
class CoursePresenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ($this->user()?->hasPermission('courses.manage') && $this->user()->hasPermission('presence.manage')) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['presence_on' => $this->boolean('presence_on'), 'presence_public' => $this->boolean('presence_public')]);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'presence_on' => ['boolean'],
            'presence_public' => ['boolean'],
            'presence_percent' => ['required', 'integer', 'min:10', 'max:100'],
            'presence_days' => ['required', 'integer', 'min:0', 'max:60'],
            'presence_from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'presence_percent' => __('presence.need_percent'),
            'presence_days' => __('presence.days'),
            'presence_from' => __('presence.from'),
        ];
    }
}
