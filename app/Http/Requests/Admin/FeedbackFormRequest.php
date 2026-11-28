<?php

namespace App\Http\Requests\Admin;

use App\Models\FeedbackForm;
use App\Models\FeedbackQuestion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The builder posts the form's details plus, unless the structure is locked, the whole
 * question list (questions[i][type|body|help_text|is_required|options[]]).
 */
class FeedbackFormRequest extends FormRequest
{
    public const MAX_QUESTIONS = 50;

    public const MAX_OPTIONS = 20;

    public function authorize(): bool
    {
        return $this->user()?->hasPermission('feedback.manage') ?? false;
    }

    /** Whether this request carries a question list (false when editing a locked form). */
    public function carriesQuestions(): bool
    {
        $form = $this->route('feedbackForm');

        return ! ($form instanceof FeedbackForm && $form->structureLocked());
    }

    protected function prepareForValidation(): void
    {
        // Drop blank option rows the builder may leave behind, so "add option" never fails validation.
        $questions = $this->input('questions');
        if (is_array($questions)) {
            foreach ($questions as $i => $q) {
                if (is_array($q) && isset($q['options']) && is_array($q['options'])) {
                    $questions[$i]['options'] = array_values(array_filter($q['options'], fn ($o) => is_string($o) && trim($o) !== ''));
                }
            }
            $this->merge(['questions' => $questions]);
        }

        $this->merge([
            'is_anonymous' => $this->boolean('is_anonymous'),
            'is_public' => $this->boolean('is_public'),
            'audience' => $this->input('audience', FeedbackForm::AUDIENCE_ALL),
        ]);
    }

    public function rules(): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'course_id' => ['nullable', 'integer', Rule::exists('courses', 'id'), 'required_if:audience,'.FeedbackForm::AUDIENCE_COURSE],
            'audience' => ['required', Rule::in(FeedbackForm::AUDIENCES)],
            'recipients' => ['nullable', 'array', 'required_if:audience,'.FeedbackForm::AUDIENCE_SELECTED],
            'recipients.*' => ['integer'],
            'is_public' => ['boolean'],
            'is_anonymous' => ['boolean'],
            'closes_at' => ['nullable', 'date'],
        ];

        if ($this->carriesQuestions()) {
            $rules += [
                'questions' => ['required', 'array', 'min:1', 'max:'.self::MAX_QUESTIONS],
                'questions.*.type' => ['required', Rule::in(FeedbackQuestion::TYPES)],
                'questions.*.body' => ['required', 'string', 'max:2000'],
                'questions.*.help_text' => ['nullable', 'string', 'max:500'],
                'questions.*.is_required' => ['nullable', 'boolean'],
                'questions.*.allow_other' => ['nullable', 'boolean'],
                'questions.*.options' => ['nullable', 'array', 'max:'.self::MAX_OPTIONS],
                'questions.*.options.*' => ['string', 'max:500'],
            ];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (! $this->carriesQuestions()) {
                return;
            }
            foreach ((array) $this->input('questions', []) as $i => $q) {
                $type = $q['type'] ?? null;
                // Yes/No gets its two fixed options server-side; only admin-written option lists are checked.
                if (! in_array($type, [FeedbackQuestion::TYPE_SINGLE, FeedbackQuestion::TYPE_MULTIPLE, FeedbackQuestion::TYPE_DROPDOWN], true)) {
                    continue;
                }
                $options = array_map(fn ($o) => mb_strtolower(trim((string) $o)), (array) ($q['options'] ?? []));
                if (count($options) < 2) {
                    $validator->errors()->add("questions.$i.options", __('feedback.options_min', ['n' => bn($i + 1)]));
                } elseif (count($options) !== count(array_unique($options))) {
                    $validator->errors()->add("questions.$i.options", __('feedback.options_unique', ['n' => bn($i + 1)]));
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'questions.required' => __('feedback.questions_required'),
            'questions.min' => __('feedback.questions_required'),
            'questions.*.body.required' => __('feedback.question_body_required'),
            'course_id.required_if' => __('feedback.audience_course_required'),
            'recipients.required_if' => __('feedback.audience_selected_required'),
        ];
    }

    /** @return array<string, mixed> */
    public function meta(): array
    {
        $meta = $this->safe()->only(['title', 'description', 'course_id', 'is_anonymous', 'closes_at', 'audience', 'is_public']);
        $meta['recipients'] = array_map('intval', (array) $this->validated('recipients', []));

        return $meta;
    }

    /** @return list<array<string, mixed>>|null */
    public function questions(): ?array
    {
        if (! $this->carriesQuestions()) {
            return null;
        }

        return array_values(array_map(fn ($q) => [
            'type' => $q['type'],
            'body' => $q['body'],
            'help_text' => $q['help_text'] ?? null,
            'is_required' => (bool) ($q['is_required'] ?? false),
            'allow_other' => (bool) ($q['allow_other'] ?? false),
            'options' => $q['options'] ?? [],
        ], $this->validated('questions')));
    }
}
