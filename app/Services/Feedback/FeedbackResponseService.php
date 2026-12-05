<?php

namespace App\Services\Feedback;

use App\Models\FeedbackAnswer;
use App\Models\FeedbackForm;
use App\Models\FeedbackQuestion;
use App\Models\FeedbackResponse;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only writer of feedback_responses / answers, and the one place that summarises them.
 *
 * A submission is validated here, against the form's stored questions — never against
 * anything the browser claims about the form. One response per student per form (the
 * unique key is the final guard), and only while the form is open.
 */
class FeedbackResponseService
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function responseFor(FeedbackForm $form, User $student): ?FeedbackResponse
    {
        return FeedbackResponse::query()
            ->where('feedback_form_id', $form->getKey())
            ->where('user_id', $student->getKey())
            ->first();
    }

    /** Open forms this student has not answered yet — the sidebar badge. */
    public function pendingCountFor(User $student): int
    {
        return $this->pendingQuery($student)->count();
    }

    /**
     * The same forms, for the dashboard card: closing soonest first (no deadline last), then newest.
     *
     * @return Collection<int, FeedbackForm>
     */
    public function pendingFormsFor(User $student): Collection
    {
        return $this->pendingQuery($student)
            ->with('course:id,title')
            ->withCount('questions')
            ->orderByRaw('closes_at IS NULL')
            ->orderBy('closes_at')
            ->latest('published_at')
            ->get();
    }

    /** @return Builder<FeedbackForm> */
    private function pendingQuery(User $student)
    {
        return FeedbackForm::query()->openAt()->addressedTo($student)
            ->whereDoesntHave('responses', fn ($q) => $q->where('user_id', $student->getKey()));
    }

    /**
     * @param  array<int|string, mixed>  $answers  question id => string | option id(s) (or "other") | number
     * @param  array<int|string, mixed>  $otherAnswers  question id => the text of an "other" choice
     */
    public function submit(FeedbackForm $form, User $student, array $answers, array $otherAnswers = [], array $identity = []): FeedbackResponse
    {
        if (! $form->isOpenAt()) {
            throw ValidationException::withMessages(['form' => __('feedback.closed_error')]);
        }
        if (! $form->isAddressedTo($student)) {
            throw ValidationException::withMessages(['form' => __('feedback.not_for_you')]);
        }
        if ($this->responseFor($form, $student) !== null) {
            throw ValidationException::withMessages(['form' => __('feedback.already_answered')]);
        }

        try {
            $response = $this->store($form, [
                'user_id' => $student->getKey(),
                'source' => FeedbackResponse::SOURCE_STUDENT,
                ...$this->volunteered($form, $identity),
            ], $answers, $otherAnswers);
        } catch (UniqueConstraintViolationException) {
            // A double-click raced the check above; the first submission stands.
            throw ValidationException::withMessages(['form' => __('feedback.already_answered')]);
        }

        $this->notifications->markReadForSubject($student, FeedbackFormService::NOTIFICATION_SUBJECT, (int) $form->getKey());

        return $response;
    }

    /**
     * Someone answering through the form's public link (no account). Their name/phone/email are
     * asked first — except on an anonymous form, where nothing identifying is collected.
     *
     * @param  array{name?: string|null, phone?: string|null, email?: string|null}  $respondent
     * @param  array<int|string, mixed>  $answers
     * @param  array<int|string, mixed>  $otherAnswers
     */
    public function submitPublic(FeedbackForm $form, array $respondent, array $answers, array $otherAnswers = [], array $identity = []): FeedbackResponse
    {
        if (! $form->publicLinkOpenAt()) {
            throw ValidationException::withMessages(['form' => __('feedback.closed_error')]);
        }

        return $this->store($form, $form->is_anonymous ? ['source' => FeedbackResponse::SOURCE_PUBLIC, ...$this->volunteered($form, $identity)] : [
            'source' => FeedbackResponse::SOURCE_PUBLIC,
            'respondent_name' => $respondent['name'] ?? null,
            'respondent_phone' => $respondent['phone'] ?? null,
            'respondent_email' => $respondent['email'] ?? null,
        ], $answers, $otherAnswers);
    }

    /**
     * Validation rules for the "give your identity" part of an optional-identity form (posted as
     * `identify` = 1 plus `respondent[...]`). Only the name is required, and only when identifying.
     *
     * @return array<string, mixed>
     */
    public static function identityRules(): array
    {
        return [
            'identify' => ['nullable', 'boolean'],
            'respondent' => ['nullable', 'array'],
            'respondent.name' => ['nullable', 'required_if:identify,1', 'string', 'max:150'],
            'respondent.roll' => ['nullable', 'string', 'max:30'],
            'respondent.guardian' => ['nullable', 'string', 'max:150'],
            'respondent.phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9০-৯+\-\s()]{6,30}$/u'],
            'respondent.email' => ['nullable', 'email:rfc', 'max:190'],
        ];
    }

    /**
     * What a respondent chose to tell about themselves — stored ONLY on an optional-identity form and only
     * when they picked "give my identity". Never filled from the account, so anonymity is theirs to give up.
     *
     * @param  array<string, mixed>  $identity  identify + name/roll/guardian/phone/email
     * @return array<string, string|null>
     */
    private function volunteered(FeedbackForm $form, array $identity): array
    {
        $name = trim((string) ($identity['name'] ?? ''));
        if (! $form->identityOptional() || ! filter_var($identity['identify'] ?? false, FILTER_VALIDATE_BOOLEAN) || $name === '') {
            return [];
        }
        $clean = fn (string $key) => ($v = trim((string) ($identity[$key] ?? ''))) === '' ? null : $v;
        $roll = $clean('roll');

        return [
            'respondent_name' => $name,
            'respondent_roll' => $roll === null ? null : User::normaliseRoll($roll),
            'respondent_guardian' => $clean('guardian'),
            'respondent_phone' => $clean('phone'),
            'respondent_email' => $clean('email'),
        ];
    }

    /**
     * Validate against the stored questions, then write the response and its answers in one transaction.
     *
     * @param  array<string, mixed>  $who
     * @param  array<int|string, mixed>  $answers
     * @param  array<int|string, mixed>  $otherAnswers
     */
    private function store(FeedbackForm $form, array $who, array $answers, array $otherAnswers): FeedbackResponse
    {
        $questions = $form->questions()->with('options')->get();
        $clean = $this->validate($questions, $answers, $otherAnswers);

        return DB::transaction(function () use ($form, $who, $questions, $clean) {
            $response = FeedbackResponse::query()->create([
                'feedback_form_id' => $form->getKey(),
                ...$who,
                'submitted_at' => now(),
            ]);

            foreach ($questions as $question) {
                $value = $clean[$question->getKey()] ?? null;
                if ($value === null) {
                    continue;   // optional and left blank
                }

                $answer = FeedbackAnswer::query()->create([
                    'feedback_response_id' => $response->getKey(),
                    'feedback_question_id' => $question->getKey(),
                    'text_value' => match (true) {
                        $question->isText() => $value,
                        $question->hasOptions() => $value['other'],
                        default => null,
                    },
                    'rating_value' => $question->isNumeric() ? $value : null,
                ]);

                if ($question->hasOptions() && $value['ids'] !== []) {
                    $answer->options()->attach($value['ids']);
                }
            }

            return $response;
        });
    }

    /**
     * Normalise and check every answer against the stored question. Errors are keyed
     * answers.{question id} so the form can show them under the right question.
     *
     * @param  Collection<int, FeedbackQuestion>  $questions
     * @param  array<int|string, mixed>  $answers
     * @param  array<int|string, mixed>  $otherAnswers  question id => the "other" text
     * @return array<int, string|int|array{ids: list<int>, other: string|null}>
     */
    private function validate(Collection $questions, array $answers, array $otherAnswers = []): array
    {
        $clean = [];
        $errors = [];

        foreach ($questions as $q) {
            $raw = $answers[$q->getKey()] ?? null;
            $key = 'answers.'.$q->getKey();

            if ($q->isText()) {
                $text = is_string($raw) ? trim($raw) : '';
                $max = $q->type === FeedbackQuestion::TYPE_SHORT_TEXT ? FeedbackQuestion::SHORT_TEXT_MAX : FeedbackQuestion::PARAGRAPH_MAX;
                if ($text === '') {
                    if ($q->is_required) {
                        $errors[$key] = __('feedback.answer_required');
                    }
                } elseif (mb_strlen($text) > $max) {
                    $errors[$key] = __('feedback.answer_too_long', ['max' => bn($max)]);
                } else {
                    $clean[$q->getKey()] = $text;
                }

                continue;
            }

            if ($q->isNumeric()) {
                $rating = is_scalar($raw) ? filter_var($raw, FILTER_VALIDATE_INT) : false;
                if ($raw === null || $raw === '') {
                    if ($q->is_required) {
                        $errors[$key] = __('feedback.answer_required');
                    }
                } elseif ($rating === false || $rating < 1 || $rating > $q->maxValue()) {
                    $errors[$key] = __('feedback.answer_invalid');
                } else {
                    $clean[$q->getKey()] = $rating;
                }

                continue;
            }

            // Choice questions — every id must be one of THIS question's options (fail closed).
            // "other" is accepted only where the question allows it, and then needs its text.
            $values = collect(is_array($raw) ? $raw : ($raw === null || $raw === '' ? [] : [$raw]));
            $wantsOther = $values->contains(fn ($v) => $v === FeedbackQuestion::OTHER);
            $ids = $values->reject(fn ($v) => $v === FeedbackQuestion::OTHER)
                ->map(fn ($id) => is_scalar($id) ? filter_var($id, FILTER_VALIDATE_INT) : false)
                ->unique()->values();
            $otherText = trim((string) (is_string($otherAnswers[$q->getKey()] ?? null) ? $otherAnswers[$q->getKey()] : ''));
            $valid = $q->options->modelKeys();

            if ($ids->isEmpty() && ! $wantsOther) {
                if ($q->is_required) {
                    $errors[$key] = __('feedback.answer_required');
                }
            } elseif ($ids->contains(fn ($id) => $id === false || ! in_array($id, $valid, true))) {
                $errors[$key] = __('feedback.answer_invalid');
            } elseif ($wantsOther && ! $q->acceptsOther()) {
                $errors[$key] = __('feedback.answer_invalid');
            } elseif ($q->isSingleChoice() && $ids->count() + ($wantsOther ? 1 : 0) > 1) {
                $errors[$key] = __('feedback.answer_invalid');
            } elseif ($wantsOther && $otherText === '') {
                $errors[$key] = __('feedback.other_required');
            } elseif ($wantsOther && mb_strlen($otherText) > FeedbackQuestion::OTHER_MAX) {
                $errors[$key] = __('feedback.answer_too_long', ['max' => bn(FeedbackQuestion::OTHER_MAX)]);
            } else {
                $clean[$q->getKey()] = ['ids' => $ids->all(), 'other' => $wantsOther ? $otherText : null];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    /**
     * Everything the results page draws: response rate, and per question the option counts,
     * the rating distribution, or the written answers. Names are attached only when the form
     * is not anonymous.
     *
     * @return array{responses: int, student_responses: int, public_responses: int, eligible: int, rate: int, questions: list<array<string, mixed>>}
     */
    public function report(FeedbackForm $form): array
    {
        $questions = $form->questions()->with('options')->get();
        $responses = $form->responses()->count();
        // The response RATE is about the students the form was addressed to; public-link answers are counted apart.
        $publicResponses = $form->responses()->where('source', FeedbackResponse::SOURCE_PUBLIC)->count();
        $studentResponses = $form->audienceQuery()->whereIn('id', $form->responses()->whereNotNull('user_id')->select('user_id'))->count();
        $eligible = $form->audienceQuery()->count();

        $answers = FeedbackAnswer::query()
            ->whereIn('feedback_question_id', $questions->modelKeys())
            ->with(['options:id', 'response:id,user_id,source,respondent_name,respondent_roll,submitted_at', 'response.student:id,name,name_en,roll'])
            ->get()
            ->groupBy('feedback_question_id');

        $out = [];
        foreach ($questions as $q) {
            /** @var Collection<int, FeedbackAnswer> $qa */
            $qa = $answers->get($q->getKey(), collect());
            $answered = $qa->count();
            $row = ['question' => $q, 'answered' => $answered, 'skipped' => max(0, $responses - $answered)];

            if ($q->hasOptions()) {
                $counts = $qa->flatMap(fn (FeedbackAnswer $a) => $a->options->modelKeys())->countBy();
                $pct = fn (int $n) => $answered > 0 ? (int) round($n * 100 / $answered) : 0;
                $row['options'] = $q->options->map(fn ($o) => [
                    'body' => $o->body,
                    'count' => (int) ($counts[$o->getKey()] ?? 0),
                    'percent' => $pct((int) ($counts[$o->getKey()] ?? 0)),
                ])->all();

                // "Other: ____" answers — counted like an option, their texts listed below the chart.
                $others = $qa->filter(fn (FeedbackAnswer $a) => filled($a->text_value));
                if ($q->allow_other || $others->isNotEmpty()) {
                    $row['options'][] = ['body' => __('feedback.other'), 'count' => $others->count(), 'percent' => $pct($others->count()), 'is_other' => true];
                    $row['other_texts'] = $this->texts($others, $form);
                }
            } elseif ($q->isNumeric()) {
                $counts = $qa->countBy('rating_value');
                $row['average'] = $answered > 0 ? round($qa->avg('rating_value'), 1) : null;
                $row['max'] = $q->maxValue();
                $row['distribution'] = collect(range($q->maxValue(), 1))->map(fn ($star) => [
                    'star' => $star,
                    'count' => (int) ($counts[$star] ?? 0),
                    'percent' => $answered > 0 ? (int) round(($counts[$star] ?? 0) * 100 / $answered) : 0,
                ])->all();
            } else {
                $row['texts'] = $this->texts($qa, $form);
            }

            $out[] = $row;
        }

        return [
            'responses' => $responses,
            'student_responses' => $studentResponses,
            'public_responses' => $publicResponses,
            'eligible' => $eligible,
            'rate' => $eligible > 0 ? (int) round($studentResponses * 100 / $eligible) : 0,
            'questions' => $out,
        ];
    }

    /**
     * Written answers, newest first, with the author only on a named form.
     *
     * @param  Collection<int, FeedbackAnswer>  $answers
     * @return list<array{text: string|null, name: string|null, roll: string|null}>
     */
    private function texts(Collection $answers, FeedbackForm $form): array
    {
        return $answers->sortByDesc(fn ($a) => [$a->response?->submitted_at, $a->getKey()])->map(fn (FeedbackAnswer $a) => [
            'text' => $a->text_value,
            'name' => $form->is_anonymous ? ($form->identityOptional() ? $a->response?->respondent_name : null) : $a->response?->respondentName(),
            'roll' => $form->is_anonymous ? ($form->identityOptional() ? $a->response?->respondent_roll : null) : $a->response?->student?->roll,
            'public' => (bool) $a->response?->isPublic(),
        ])->values()->all();
    }
}
