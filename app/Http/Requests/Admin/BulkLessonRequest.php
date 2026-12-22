<?php

namespace App\Http\Requests\Admin;

use App\Models\Lesson;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One class of the bulk upload. A recording is accepted only once it has really arrived in the bucket. */
class BulkLessonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('lessons.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'action' => ['required', Rule::in(['create', 'attach'])],
            'lesson_id' => ['nullable', 'required_if:action,attach', 'integer',
                Rule::exists('lessons', 'id')->where('course_id', $this->integer('course_id'))],
            'number' => ['required', 'integer', 'min:1', 'max:999'],
            'title' => ['nullable', 'required_if:action,create', 'string', 'max:200'],
            'held_on' => ['nullable', 'date_format:Y-m-d'],
            'audio_file_id' => ['nullable', 'required_without:video_url', 'integer',
                Rule::exists('media_files', 'id')->where('status', 'ready')],
            'video_url' => ['nullable', 'url', 'max:500', function ($attribute, $value, $fail) {
                if (Lesson::parseYoutubeId($value) === null) {
                    $fail(__('lessons.video_not_youtube'));
                }
            }],
            'publish' => ['sometimes', 'boolean'],
            'known' => ['sometimes', 'array', 'max:500'],
            'known.*' => ['integer', 'min:1', 'max:999'],
        ];
    }
}
