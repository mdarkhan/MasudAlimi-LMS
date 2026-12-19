<?php

namespace App\Http\Requests\Admin;

use App\Models\Notice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NoticeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('notices.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:3000'],
            'tone' => ['required', Rule::in(Notice::TONES)],
            'show_card' => ['sometimes', 'boolean'],
            'show_ticker' => ['sometimes', 'boolean'],
            // A site path or an http(s) address only — never javascript: or a protocol-relative //host.
            'link_url' => ['nullable', 'string', 'max:500', 'regex:#^(https?://|/(?!/))#i'],
            'link_label' => ['nullable', 'string', 'max:60'],
            'is_active' => ['sometimes', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            // Times are Asia/Dhaka (the app timezone). ends_at must be after starts_at
            // when both are given (brief §13).
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'priority' => ['required', 'integer', 'between:-100,100'],
            'audience' => ['required', Rule::in([Notice::AUDIENCE_PUBLIC, Notice::AUDIENCE_STUDENTS, Notice::AUDIENCE_ALL])],
        ];
    }

    /** A notice must show somewhere: the card, the scrolling line, or both. */
    public function after(): array
    {
        return [function ($validator) {
            if (! $this->boolean('show_card') && ! $this->boolean('show_ticker')) {
                $validator->errors()->add('show_card', __('notices.where_required'));
            }
        }];
    }

    /** The fields the controller saves (checkboxes resolved to booleans, empty link → null). */
    public function noticeData(): array
    {
        return array_merge($this->safe()->except(['show_card', 'show_ticker']), [
            'show_card' => $this->boolean('show_card'),
            'show_ticker' => $this->boolean('show_ticker'),
            'is_active' => $this->boolean('is_active'),
            'title' => trim((string) $this->input('title')) ?: null,
            'link_url' => trim((string) $this->input('link_url')) ?: null,
            'link_label' => trim((string) $this->input('link_label')) ?: null,
        ]);
    }

    public function messages(): array
    {
        return [
            'body.required' => 'নোটিশের বিষয়বস্তু আবশ্যক।',
            'ends_at.after' => 'শেষ সময় অবশ্যই শুরুর সময়ের পরে হতে হবে।',
            'link_url.regex' => __('notices.link_invalid'),
        ];
    }
}
