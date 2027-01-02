<?php

namespace App\Http\Requests\Admin;

use App\Models\Lesson;
use App\Models\LiveClass;
use App\Services\Live\RealtimeSfu;
use App\Support\Features;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LessonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('lessons.manage') ?? false;
    }

    /**
     * The legacy placeholder "#" is not a real URL — normalise it (and blanks) to an
     * empty string so it passes the nullable url rule and the controller can store
     * it as NULL, rather than being rejected as an invalid URL.
     */
    protected function prepareForValidation(): void
    {
        $resources = $this->input('resources', []);

        foreach ($resources as $i => $row) {
            $url = trim((string) ($row['url'] ?? ''));
            if ($url === '#') {
                $resources[$i]['url'] = '';
            }
        }

        if ($resources !== []) {
            $this->merge(['resources' => $resources]);
        }

        // Staff often paste YouTube's whole "Embed" code (<iframe src="…">) — keep just its link.
        $video = trim((string) $this->input('video_url', ''));
        if (preg_match('/<iframe[^>]+src=["\']([^"\']+)["\']/i', $video, $m)) {
            $video = html_entity_decode($m[1]);
        }
        if ($video !== '' && ! preg_match('#^https?://#i', $video)) {
            $video = 'https://'.$video;
        }
        $this->merge(['video_url' => $video === '' ? null : $video]);

        if ($this->isLive()) {
            $audio = $this->input('live_mode') === LiveClass::MODE_AUDIO;
            // The recorded parts of the form are hidden for a live class; whatever they hold must not get in the way.
            $this->merge([
                'media_provider' => 'none', 'audio_file_id' => null, 'media_url' => null, 'video_url' => null,
                'live_url' => $audio ? null : (trim((string) $this->input('live_url')) ?: null),
            ]);
        }
    }

    public function isLive(): bool
    {
        return $this->input('class_type') === 'live' && Features::on('live_classes');
    }

    /** False for a page opened before this field existed: then the live class is left alone. */
    public function saysClassType(): bool
    {
        return in_array($this->input('class_type'), ['live', 'recorded'], true) && Features::on('live_classes');
    }

    public function after(): array
    {
        return [function ($validator) {
            if (! $this->isLive() || $validator->errors()->isNotEmpty()) {
                return;
            }
            if ($this->input('live_mode') === LiveClass::MODE_AUDIO) {
                if (! app(RealtimeSfu::class)->configured()) {
                    $validator->errors()->add('live_mode', __('live.audio_not_ready'));
                }
            } elseif ($error = LiveClass::linkError($this->input('live_url'), $this->input('live_audience') === LiveClass::AUDIENCE_PUBLIC)) {
                $validator->errors()->add('live_url', __('live.'.$error));
            }
            $start = CarbonImmutable::parse($this->input('live_starts_at'));
            $lesson = $this->route('lesson');
            $current = $lesson instanceof Lesson ? $lesson->activeLive() : null;
            $kept = $current?->starts_at->format('Y-m-d H:i') === $start->format('Y-m-d H:i');
            if (! $kept && $start->addMinutes((int) ($this->input('live_duration') ?: 60))->isPast()) {
                $validator->errors()->add('live_starts_at', __('live.start_past'));
            }
        }];
    }

    /** What LiveClassService::syncLesson() saves; null for a recorded class. */
    public function liveData(): ?array
    {
        return $this->isLive() ? [
            'mode' => $this->validated('live_mode'),
            'url' => $this->validated('live_url'),
            'audience' => $this->validated('live_audience'),
            'starts_at' => CarbonImmutable::parse($this->validated('live_starts_at'))->startOfMinute(),
            'duration' => $this->filled('live_duration') ? (int) $this->validated('live_duration') : null,
            'may_run_over' => $this->boolean('live_may_run_over', true),
            'record' => $this->boolean('live_record'),
            'send_email' => $this->boolean('live_send_email'),
        ] : null;
    }

    public function rules(): array
    {
        return [
            'course_id' => ['required', 'exists:courses,id'],
            'presence_on' => ['sometimes', 'boolean'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'syllabus' => ['nullable', 'string', 'max:5000'],
            // date_label is not submitted: it is always derived from held_on
            // (BengaliText::formatDateLabel) so the calendar is the single source
            // of truth for what students see.
            'held_on' => ['nullable', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:6000'],
            'duration_label' => ['nullable', 'string', 'max:100'],
            'media_provider' => ['required', Rule::in(['google_drive', 'external', 'r2', 'none'])],
            // An uploaded file is only accepted once it has really arrived in the bucket.
            'audio_file_id' => ['nullable', 'required_if:media_provider,r2', 'integer',
                Rule::exists('media_files', 'id')->where('status', 'ready')],
            // A Drive source must be a FILE link (a folder link cannot be played).
            'media_url' => ['nullable', 'url', 'max:500', function ($attribute, $value, $fail) {
                if ($this->input('media_provider') === 'google_drive' && Lesson::parseDriveFileId($value) === null) {
                    $fail(__('lessons.drive_not_file'));
                }
            }],
            // Only YouTube is embedded; any other link would silently show nothing, so it is refused.
            'video_url' => ['nullable', 'url', 'max:500', function ($attribute, $value, $fail) {
                if (Lesson::parseYoutubeId($value) === null) {
                    $fail(__('lessons.video_not_youtube'));
                }
            }],
            'is_published' => ['sometimes', 'boolean'],
            ...($this->isLive() ? [
                'live_mode' => ['required', Rule::in([LiveClass::MODE_AUDIO, LiveClass::MODE_LINK])],
                'live_audience' => ['required', Rule::in([LiveClass::AUDIENCE_COURSE, LiveClass::AUDIENCE_PUBLIC])],
                'live_url' => ['nullable', 'string', 'max:1000', 'url:https'],
                'live_starts_at' => ['required', 'date'],
                'live_duration' => ['nullable', 'integer', 'between:10,'.($this->input('live_mode') === 'audio' ? 300 : 480)],   // empty = no fixed length
                'live_may_run_over' => ['sometimes', 'boolean'],
                'live_record' => ['sometimes', 'boolean'],
            ] : []),
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],

            // Inline resources. A row with no label is dropped by the controller, so
            // label is simply optional here; only the URL format and kind are checked.
            'resources' => ['array'],
            'resources.*.label' => ['nullable', 'string', 'max:500'],
            'resources.*.url' => ['nullable', 'url', 'max:500'],
            'resources.*.kind' => ['nullable', Rule::in(['book', 'link', 'file', 'note'])],
        ];
    }

    public function attributes(): array
    {
        return ['live_url' => __('live.link'), 'live_starts_at' => __('live.starts_at'), 'live_duration' => __('live.duration'), 'live_audience' => __('live.target')];
    }

    public function messages(): array
    {
        return [
            'resources.*.url.url' => 'রিসোর্স লিংকটি সঠিক নয়।',
            'audio_file_id.required_if' => __('media.need_file'),
            'audio_file_id.exists' => __('media.need_file'),
        ];
    }
}
