<?php

namespace App\Http\Requests;

use App\Services\Zakat\ZakatDayService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A Zakat day and its reminder choices (owner 2026-12-10). Only a date and choices — never an amount. */
class ZakatDayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1950-01-01', 'before_or_equal:'.now()->addYear()->toDateString()],
            'remind_days' => ['nullable', 'array'],
            'remind_days.*' => ['integer', Rule::in(ZakatDayService::REMIND_OPTIONS)],
            'email' => ['nullable', 'boolean'],
        ];
    }
}
