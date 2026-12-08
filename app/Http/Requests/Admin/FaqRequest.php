<?php

namespace App\Http\Requests\Admin;

use App\Models\Faq;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FaqRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('faqs.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'max:500'],
            'answer' => ['required', 'string', 'max:3000'],
            'faq_section_id' => ['nullable', 'integer', Rule::exists('faq_sections', 'id')],
            'audience' => ['required', Rule::in(Faq::AUDIENCES)],
            'is_published' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'question.required' => __('faqs.question_required'),
            'answer.required' => __('faqs.answer_required'),
        ];
    }
}
