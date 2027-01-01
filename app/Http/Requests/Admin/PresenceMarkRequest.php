<?php

namespace App\Http\Requests\Admin;

use App\Models\LessonPresence;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Roll call: one student's mark for one class (owner 2027-01-01). An empty status takes the mark away. */
class PresenceMarkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('presence.manage') ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::in(LessonPresence::STATUSES)],
            'mode' => ['nullable', Rule::in(LessonPresence::MODES)],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
