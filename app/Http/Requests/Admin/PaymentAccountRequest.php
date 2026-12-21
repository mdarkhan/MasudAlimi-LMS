<?php

namespace App\Http\Requests\Admin;

use App\Models\PaymentAccount;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A payment account (owner 2026-12-21) — super admin only, like every other place money is pointed at. */
class PaymentAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(Role::SUPER_ADMIN) ?? false;
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(PaymentAccount::KINDS)],
            'label' => ['required', 'string', 'max:100'],
            'account_name' => ['nullable', 'string', 'max:120'],
            'number' => ['nullable', 'string', 'max:40', 'regex:/^[+০-৯0-9A-Za-z\s-]+$/u'],
            'merchant_id' => ['nullable', 'string', 'max:40', 'regex:/^[0-9A-Za-z-]+$/'],
            'terminal_id' => ['nullable', 'string', 'max:40', 'regex:/^[0-9A-Za-z-]+$/'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'qr' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_qr' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }

    /** The columns to save (QR handled by the controller); empty strings become null. */
    public function accountData(): array
    {
        $data = [];
        foreach (['kind', 'label', 'account_name', 'number', 'merchant_id', 'terminal_id', 'instructions'] as $key) {
            $value = $this->validated()[$key] ?? null;
            $data[$key] = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
        }
        $data['is_active'] = $this->boolean('is_active');
        $data['sort_order'] = (int) ($this->validated()['sort_order'] ?? 0);

        return $data;
    }
}
