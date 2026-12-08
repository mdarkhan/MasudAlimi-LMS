<?php

namespace App\Http\Requests\Admin;

use App\Models\FaqSection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FaqSectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('faqs.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'icon' => ['required', Rule::in(FaqSection::ICONS)],
            'color' => ['required', Rule::in(FaqSection::COLORS)],
        ];
    }
}
