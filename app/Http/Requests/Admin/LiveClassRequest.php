<?php

namespace App\Http\Requests\Admin;

use App\Models\LiveClass;
use App\Services\Live\RealtimeSfu;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LiveClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('lessons.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $audio = $this->input('mode') === LiveClass::MODE_AUDIO;
        $this->merge(['mode' => $this->input('mode', LiveClass::MODE_LINK), 'url' => $audio ? null : (trim((string) $this->input('url')) ?: null)]);
    }

    public function rules(): array
    {
        return [
            // "course:12", "students" or "public" — one list on the form.
            'target' => ['required', 'string', function ($attribute, $value, $fail) {
                if (! in_array($value, [LiveClass::AUDIENCE_STUDENTS, LiveClass::AUDIENCE_PUBLIC], true)
                    && ! (preg_match('/^course:(\d+)$/', (string) $value, $m) && \App\Models\Course::query()->whereKey($m[1])->exists())) {
                    $fail(__('live.target_invalid'));
                }
            }],
            'title' => ['required', 'string', 'max:200'],
            'note' => ['nullable', 'string', 'max:2000'],
            'mode' => ['required', Rule::in([LiveClass::MODE_LINK, LiveClass::MODE_AUDIO])],
            'url' => ['nullable', 'string', 'max:1000', 'url:https'],
            'starts_at' => ['required', 'date'],
            'duration' => ['nullable', 'integer', 'between:10,'.($this->input('mode') === 'audio' ? 300 : 480)],   // empty = no fixed length
            'may_run_over' => ['sometimes', 'boolean'],
            'send_email' => ['sometimes', 'boolean'],
            'following' => ['sometimes', 'boolean'],
            'repeat' => ['sometimes', 'boolean'],
            'repeat_days' => ['exclude_unless:repeat,1', 'required', 'array', 'min:1'],
            'repeat_days.*' => ['integer', 'between:0,6'],
            'repeat_until' => ['exclude_unless:repeat,1', 'required', 'date', 'after:starts_at'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if ($this->input('mode') === LiveClass::MODE_AUDIO) {
                if (! app(RealtimeSfu::class)->configured()) {
                    $validator->errors()->add('mode', __('live.audio_not_ready'));
                }
            } elseif ($error = LiveClass::linkError($this->input('url'), $this->input('target') === LiveClass::AUDIENCE_PUBLIC)) {
                $validator->errors()->add('url', __('live.'.$error));
            }

            // A new or moved class must still be ahead (or running); an old one may keep its time, e.g. to add its recording.
            $class = $this->route('live_class');
            $start = CarbonImmutable::parse($this->input('starts_at'));
            $kept = $class instanceof LiveClass && $class->starts_at->format('Y-m-d H:i') === $start->format('Y-m-d H:i');
            if (! $kept && $start->addMinutes((int) ($this->input('duration') ?: 60))->isPast()) {
                $validator->errors()->add('starts_at', __('live.start_past'));
            }
        }];
    }

    /** What LiveClassService saves. */
    public function classData(): array
    {
        $target = (string) $this->validated('target');
        $course = str_starts_with($target, 'course:') ? (int) substr($target, 7) : null;

        return [
            'title' => trim($this->validated('title')),
            'note' => trim((string) $this->validated('note')) ?: null,
            'mode' => $this->validated('mode'),
            'url' => $this->validated('url'),
            'audience' => $course ? LiveClass::AUDIENCE_COURSE : $target,
            'course_id' => $course,
            'starts_at' => CarbonImmutable::parse($this->validated('starts_at'))->startOfMinute(),
            'duration' => $this->filled('duration') ? (int) $this->validated('duration') : null,
            'may_run_over' => $this->boolean('may_run_over', true),
            'send_email' => $this->boolean('send_email'),
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => __('live.title'), 'url' => __('live.link'), 'starts_at' => __('live.starts_at'), 'duration' => __('live.duration'),
            'repeat_days' => __('live.repeat_days'), 'repeat_until' => __('live.repeat_until'), 'note' => __('live.note'),
        ];
    }
}
