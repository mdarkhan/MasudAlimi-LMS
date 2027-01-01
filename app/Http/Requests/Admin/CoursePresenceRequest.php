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
        // The window is typed as a number of hours or of days; it is kept in hours.
        $amount = (int) $this->input('presence_window', 0);
        $this->merge([
            'presence_on' => $this->boolean('presence_on'),
            'presence_public' => $this->boolean('presence_public'),
            'presence_live_call' => $this->boolean('presence_live_call'),
            'presence_hours' => $this->input('presence_unit') === 'hours' ? $amount : $amount * 24,
        ]);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'presence_on' => ['boolean'],
            'presence_public' => ['boolean'],
            'presence_percent' => ['required', 'integer', 'min:10', 'max:100'],
            'presence_live_call' => ['boolean'],
            'presence_unit' => ['required', 'in:hours,days'],
            'presence_window' => ['required', 'integer', 'min:1'],
            'presence_hours' => ['required', 'integer', 'min:1', 'max:'.\App\Services\Attendance\PresenceService::MAX_HOURS],
            'presence_from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'presence_percent' => __('presence.need_percent'),
            'presence_window' => __('presence.window'),
            'presence_hours' => __('presence.window'),
            'presence_from' => __('presence.from'),
        ];
    }
}
