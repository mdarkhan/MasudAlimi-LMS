<?php

namespace App\Http\Requests\Admin;

use App\Http\Controllers\Admin\StaffController;
use App\Rules\StaffLogin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StaffStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route middleware already gates this (perm:staff.manage); re-checked here as
        // defense in depth, matching every other admin Form Request in this codebase.
        return $this->user()?->hasPermission('staff.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'max:190', new StaffLogin, Rule::unique('users', 'email')],
            // A staff account is never assignable the student role from here — that
            // population is managed entirely by the Students area.
            'role_id' => ['required', 'integer', Rule::in(StaffController::assignableRoles($this->user())->pluck('id'))],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'নাম আবশ্যক।',
            'email.required' => 'ইমেইল বা লগইন নাম আবশ্যক।',
            'email.unique' => 'এই ইমেইল বা লগইন নামটি ইতিমধ্যে ব্যবহৃত হয়েছে।',
            'role_id.in' => 'এই রোলটি দেওয়া যাবে না।',
            'role_id.required' => 'একটি রোল বেছে নিন।',
        ];
    }
}
