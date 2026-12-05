<?php

namespace App\Http\Requests\Admin;

use App\Models\FeedbackForm;
use App\Models\FeedbackQuestion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The builder posts the form's details plus the whole question list:
 * questions[i][id|type|body|help_text|is_required|allow_other|options[j][id|body]]. Ids tie an edit to the
 * existing row so answers survive; a plain string option (older clients, tests) is a new option.
 */
class FeedbackFormRequest extends FormRequest
{
    public const MAX_QUESTIONS = 50;

    public const MAX_OPTIONS = 20;

    public function authorize(): bool
    {
        return $this->user()?->hasPermission('feedback.manage') ?? false;
    }

    /** Whether this request carries a question list. The builder always posts one; a metadata-only post may not. */
    public function carriesQuestions(): bool
    {
        // Creating always needs questions; an edit without a question list keeps the existing ones.
        return $this->has('questions') || ! $this->route('feedbackForm') instanceof FeedbackForm;
    }

    protected function prepareForValidation(): void
    {
        // Options become {id, body}; blank rows the builder may leave behind are dropped, so "add option"
        // never fails validation.
        $questions = $this->input('questions');
        if (is_array($questions)) {
            foreach ($questions as $i => $q) {
                if (is_array($q) && isset($q['options']) && is_array($q['options'])) {
                    $options = array_map(fn ($o) => is_array($o)
                        ? ['id' => filled($o['id'] ?? null) ? $o['id'] : null, 'body' => is_string($o['body'] ?? null) ? $o['body'] : '']
                        : ['id' => null, 'body' => is_string($o) ? $o : ''], $q['options']);
                    // A blank NEW row is dropped; a blank SAVED row (it has an id) is kept so validation refuses it —
                    // clearing an option's text must never silently delete it and the answers that chose it.
                    $questions[$i]['options'] = array_values(array_filter($options, fn ($o) => trim($o['body']) !== '' || $o['id'] !== null));
                }
                if (is_array($q) && array_key_exists('id', $q) && ! filled($q['id'])) {
                    $questions[$i]['id'] = null;
                }
            }
            $this->merge(['questions' => $questions]);
        }

        // The builder posts one "who answers" choice; older clients still post the is_anonymous checkbox.
        $mode = $this->input('identity_mode');
        $anonymous = in_array($mode, FeedbackForm::IDENTITY_MODES, true) ? $mode !== FeedbackForm::IDENTITY_NAMED : $this->boolean('is_anonymous');
        $optional = in_array($mode, FeedbackForm::IDENTITY_MODES, true) ? $mode === FeedbackForm::IDENTITY_OPTIONAL : $this->boolean('identity_optional');

        $this->merge([
            'is_anonymous' => $anonymous,
            'identity_optional' => $anonymous && $optional,
            'identity_default_given' => $anonymous && $optional && $this->input('identity_default') === 'given',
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
            'identity_optional' => ['boolean'],
            'identity_default_given' => ['boolean'],
            'closes_at' => ['nullable', 'date'],
        ];

        if ($this->carriesQuestions()) {
            $rules += [
                'questions' => ['required', 'array', 'min:1', 'max:'.self::MAX_QUESTIONS],
                'questions.*.id' => ['nullable', 'integer'],
                'questions.*.type' => ['required', Rule::in(FeedbackQuestion::TYPES)],
                'questions.*.body' => ['required', 'string', 'max:2000'],
                'questions.*.help_text' => ['nullable', 'string', 'max:500'],
                'questions.*.is_required' => ['nullable', 'boolean'],
                'questions.*.allow_other' => ['nullable', 'boolean'],
                'questions.*.options' => ['nullable', 'array', 'max:'.self::MAX_OPTIONS],
                'questions.*.options.*' => ['array'],
                'questions.*.options.*.id' => ['nullable', 'integer'],
                'questions.*.options.*.body' => ['required', 'string', 'max:500'],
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
                $options = array_map(fn ($o) => mb_strtolower(trim((string) (is_array($o) ? ($o['body'] ?? '') : $o))), (array) ($q['options'] ?? []));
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
            'questions.*.options.*.body.required' => __('feedback.option_blank'),
            'course_id.required_if' => __('feedback.audience_course_required'),
            'recipients.required_if' => __('feedback.audience_selected_required'),
        ];
    }

    /** @return array<string, mixed> */
    public function meta(): array
    {
        $meta = $this->safe()->only(['title', 'description', 'course_id', 'is_anonymous', 'identity_optional', 'identity_default_given', 'closes_at', 'audience', 'is_public']);
        // The id-aware builder marks its posts and says how many responses it saw when it loaded (see syncQuestions).
        $meta['builder_sync'] = $this->boolean('builder_sync');
        $meta['responses_seen'] = $this->filled('responses_seen') ? (int) $this->input('responses_seen') : null;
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
            'id' => isset($q['id']) ? (int) $q['id'] : null,
            'type' => $q['type'],
            'body' => $q['body'],
            'help_text' => $q['help_text'] ?? null,
            'is_required' => (bool) ($q['is_required'] ?? false),
            'allow_other' => (bool) ($q['allow_other'] ?? false),
            'options' => array_map(fn ($o) => ['id' => isset($o['id']) ? (int) $o['id'] : null, 'body' => $o['body']], $q['options'] ?? []),
        ], $this->validated('questions')));
    }
}
