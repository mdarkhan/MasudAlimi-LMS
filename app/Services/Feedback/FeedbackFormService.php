<?php

namespace App\Services\Feedback;

use App\Models\FeedbackAnswer;
use App\Models\FeedbackForm;
use App\Models\FeedbackOption;
use App\Models\FeedbackQuestion;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\NotificationService;
use App\Support\Slug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The only writer of a feedback form's structure and status.
 *
 * Structure (questions, options, types, anonymity) is editable only while the form has no
 * response — once a student has answered, every stored answer must keep meaning what that
 * student saw. Title, description, course and closing time stay editable.
 */
class FeedbackFormService
{
    public const NOTIFICATION_SUBJECT = 'feedback_form';

    // Open-link token: 10 random letters/digits (62^10 ≈ 8×10^17) — short to share, still unguessable behind
    // the per-IP throttle. Older 32-character links keep working (the route accepts 10–32).
    public const TOKEN_LENGTH = 10;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @param  array<string, mixed>  $meta  title, description, course_id, is_anonymous, closes_at
     * @param  list<array<string, mixed>>  $questions  type, body, help_text, is_required, options[]
     */
    public function create(array $meta, array $questions, User $actor): FeedbackForm
    {
        return DB::transaction(function () use ($meta, $questions, $actor) {
            // An anonymous form asks for no identity, so its one link always opens without logging in.
            $public = (bool) ($meta['is_public'] ?? false) || (bool) ($meta['is_anonymous'] ?? false);
            $form = FeedbackForm::query()->create([
                'title' => $meta['title'],
                'slug' => $this->uniqueSlug((string) $meta['title']),
                'description' => $meta['description'] ?? null,
                'course_id' => $meta['course_id'] ?? null,
                'is_anonymous' => (bool) ($meta['is_anonymous'] ?? false),
                'identity_optional' => (bool) ($meta['is_anonymous'] ?? false) && (bool) ($meta['identity_optional'] ?? false),
                'identity_default_given' => (bool) ($meta['is_anonymous'] ?? false) && (bool) ($meta['identity_optional'] ?? false)
                    && (bool) ($meta['identity_default_given'] ?? false),
                'closes_at' => $meta['closes_at'] ?? null,
                'audience' => $meta['audience'] ?? FeedbackForm::AUDIENCE_ALL,
                'is_public' => $public,
                'public_token' => $public ? $this->newToken() : null,
                'status' => FeedbackForm::STATUS_DRAFT,
                'created_by' => $actor->getKey(),
            ]);
            $this->syncRecipients($form, $meta['recipients'] ?? []);

            $this->writeQuestions($form, $questions);
            $this->audit->log('feedback.created', $form, null, ['title' => $form->title, 'questions' => count($questions)], $actor);

            return $form;
        });
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  list<array<string, mixed>>|null  $questions  null = leave the structure alone
     */
    public function update(FeedbackForm $form, array $meta, ?array $questions, User $actor): FeedbackForm
    {
        return DB::transaction(function () use ($form, $meta, $questions, $actor) {
            $form = FeedbackForm::query()->lockForUpdate()->findOrFail($form->getKey());
            $locked = $form->structureLocked();

            // Anonymity is a promise to whoever already answered — it never flips after responses.
            if ($locked && (bool) ($meta['is_anonymous'] ?? $form->is_anonymous) !== $form->is_anonymous) {
                throw ValidationException::withMessages(['questions' => __('feedback.locked_error')]);
            }

            $before = $form->only(['title', 'description', 'course_id', 'is_anonymous', 'identity_optional', 'identity_default_given', 'closes_at', 'audience', 'is_public']);
            $beforeAudience = $form->audienceQuery()->pluck('id');

            $form->fill([
                'title' => $meta['title'],
                'description' => $meta['description'] ?? null,
                'course_id' => $meta['course_id'] ?? null,
                'closes_at' => $meta['closes_at'] ?? null,
                'audience' => $meta['audience'] ?? $form->audience,
                'is_public' => (bool) ($meta['is_public'] ?? $form->is_public),
            ]);
            if (! $locked) {
                $form->is_anonymous = (bool) ($meta['is_anonymous'] ?? false);
            }
            // "Let respondents choose to give their identity" may be switched on or off even after responses:
            // it never exposes anyone (identity is only what a respondent typed, never their account).
            $form->identity_optional = $form->is_anonymous && (bool) ($meta['identity_optional'] ?? $form->identity_optional);
            // which choice the form starts on — only a preselection, the respondent can always switch
            $form->identity_default_given = $form->identity_optional && (bool) ($meta['identity_default_given'] ?? $form->identity_default_given);
            if ($form->is_anonymous) {
                $form->is_public = true;   // anonymous ⇒ the one link opens without logging in
            }
            if ($form->is_public && $form->public_token === null) {
                $form->public_token = $this->newToken();
            }
            if ($form->isDirty('closes_at')) {
                $form->closing_reminder_sent_at = null;   // a new deadline earns a new 24-hour reminder
            }
            $form->save();

            // A question list from a builder that does not send row ids (a page opened before this version was
            // deployed, or any other client) can only rebuild — on a form with responses that would delete every
            // answer, so it is ignored there and only the metadata above is saved.
            if ($locked && ! ($meta['builder_sync'] ?? false)) {
                $questions = null;
            }

            if ($questions !== null) {
                $changes = $this->syncQuestions($form, $questions);
                // Deleting answered rows was confirmed against the counts the builder showed. If responses arrived
                // since the page loaded, those counts are stale — refuse (the transaction rolls everything back).
                if ($changes['answers_removed'] > 0 && $meta['responses_seen'] !== null
                    && $form->responses()->count() !== $meta['responses_seen']) {
                    throw ValidationException::withMessages(['questions' => __('feedback.responses_arrived')]);
                }
                if ($locked && array_sum($changes) > 0) {
                    $this->audit->log('feedback.structure_edited', $form, null, $changes, $actor);
                }
            }
            $this->syncRecipients($form, $meta['recipients'] ?? []);

            // Open form, wider audience: tell the newly addressed students (nobody else is pinged again).
            if ($form->isOpenAt()) {
                $this->notifyNonResponders($form, 'উস্তায আপনার মতামত জানতে চেয়েছেন', $beforeAudience->all());
            }

            $this->audit->log('feedback.updated', $form, $before, $form->only(array_keys($before)), $actor);

            return $form;
        });
    }

    /** Start accepting responses and tell every active student who has not answered yet. */
    public function open(FeedbackForm $form, User $actor): void
    {
        if (! $form->questions()->exists()) {
            throw ValidationException::withMessages(['status' => __('feedback.open_needs_questions')]);
        }
        if ($form->closes_at !== null && $form->closes_at->lte(now())) {
            throw ValidationException::withMessages(['status' => __('feedback.open_past_close')]);
        }

        $form->forceFill([
            'status' => FeedbackForm::STATUS_OPEN,
            'published_at' => $form->published_at ?? now(),
        ])->save();

        $this->audit->log('feedback.opened', $form, null, ['title' => $form->title], $actor);

        $this->notifyNonResponders($form, 'উস্তায আপনার মতামত জানতে চেয়েছেন');
    }

    /**
     * Active students who have not answered (yet). The one definition used by the open
     * notification, both reminders and the results page's "not answered" list.
     *
     * @return Builder<User>
     */
    public function nonRespondersQuery(FeedbackForm $form)
    {
        return $form->audienceQuery()
            ->whereNotIn('id', $form->responses()->whereNotNull('user_id')->select('user_id'));
    }

    /** A fresh shareable link; the old one stops working at once. */
    public function regenerateLink(FeedbackForm $form, User $actor): void
    {
        $form->forceFill(['public_token' => $this->newToken()])->save();
        $this->audit->log('feedback.link_regenerated', $form, null, ['title' => $form->title], $actor);
    }

    /**
     * Rename the student link. English letters, digits and "-" only (spaces/symbols become "-",
     * capitals are lowered); Bengali is refused so the link never turns into %E0%A6… when copied.
     * An empty value goes back to the automatic name built from the title. A name another form
     * already uses is refused (not suffixed), so staff get exactly what they typed.
     */
    public function updateSlug(FeedbackForm $form, ?string $text, User $actor): FeedbackForm
    {
        $text = trim((string) $text);

        if ($text === '') {
            $slug = $this->uniqueSlug($form->title, $form);
        } else {
            if (preg_match('/[^\x00-\x7F]/', $text)) {
                throw ValidationException::withMessages(['slug' => __('feedback.slug_english_only')]);
            }
            $slug = trim(substr((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($text)), 0, 80), '-');
            if ($slug === '') {
                throw ValidationException::withMessages(['slug' => __('feedback.slug_invalid')]);
            }
            if (FeedbackForm::query()->where('slug', $slug)->whereKeyNot($form->getKey())->exists()) {
                throw ValidationException::withMessages(['slug' => __('feedback.slug_taken')]);
            }
        }

        $before = $form->slug;
        $form->forceFill(['slug' => $slug])->save();
        $this->audit->log('feedback.slug_changed', $form, ['slug' => $before], ['slug' => $slug], $actor);

        return $form;
    }

    /** The automatic student link: the title in English letters, -2/-3 on collision. */
    public function uniqueSlug(string $title, ?FeedbackForm $except = null): string
    {
        return Slug::unique(Slug::latin($title, 'form', 60), fn ($s) => FeedbackForm::query()
            ->where('slug', $s)
            ->when($except, fn ($q) => $q->whereKeyNot($except->getKey()))
            ->exists(), 'form');
    }

    private function newToken(): string
    {
        return Str::random(self::TOKEN_LENGTH);
    }

    /** @param list<int> $ids */
    private function syncRecipients(FeedbackForm $form, array $ids): void
    {
        $form->recipients()->sync(
            $form->audience === FeedbackForm::AUDIENCE_SELECTED
                ? User::query()->students()->whereIn('id', $ids)->pluck('id')->all()
                : []
        );
    }

    /**
     * Manual "remind the students who haven't answered". Only while open, at most once per
     * REMIND_COOLDOWN_MINUTES so a double click (or an impatient day) never spams anyone.
     *
     * @return int students reminded
     */
    public function remind(FeedbackForm $form, User $actor): int
    {
        if (! $form->isOpenAt()) {
            throw ValidationException::withMessages(['remind' => __('feedback.remind_closed')]);
        }
        if (($next = $form->nextReminderAt()) !== null) {
            throw ValidationException::withMessages(['remind' => __('feedback.remind_cooldown', ['time' => dt_label($next)])]);
        }

        $form->forceFill(['reminded_at' => now()])->save();
        $count = $this->notifyNonResponders($form, 'রিমাইন্ডার: উস্তায আপনার মতামতের অপেক্ষায় আছেন');
        $this->audit->log('feedback.reminded', $form, null, ['title' => $form->title, 'students' => $count], $actor);

        return $count;
    }

    /**
     * Automatic reminder for forms that close within the next 24 hours — once per deadline
     * (closing_reminder_sent_at), run from the scheduler. Returns the number of students reminded.
     */
    public function sendClosingReminders(): int
    {
        $total = 0;

        FeedbackForm::query()->openAt()
            ->whereNotNull('closes_at')
            ->where('closes_at', '<=', now()->addDay())
            ->whereNull('closing_reminder_sent_at')
            ->get()
            ->each(function (FeedbackForm $form) use (&$total) {
                // Claim the form first, so an overlapping run can never send twice.
                $claimed = FeedbackForm::query()->whereKey($form->getKey())->whereNull('closing_reminder_sent_at')
                    ->update(['closing_reminder_sent_at' => now()]);
                if ($claimed === 0) {
                    return;
                }

                $count = $this->notifyNonResponders($form, 'শেষ সুযোগ: মতামত ফর্ম '.dt_label($form->closes_at).' বন্ধ হবে');
                $this->audit->log('feedback.closing_reminder', $form, null, ['title' => $form->title, 'students' => $count]);
                $total += $count;
            });

        return $total;
    }

    /**
     * Bell notification (upserted per form) to every addressed student who has not answered.
     *
     * @param  list<int>|null  $skip  students to leave out (already addressed before an audience change)
     */
    private function notifyNonResponders(FeedbackForm $form, string $title, ?array $skip = null): int
    {
        $count = 0;
        $query = $this->nonRespondersQuery($form);
        if ($skip !== null) {
            $query->whereNotIn('id', $skip);
        }
        $query->chunkById(200, function ($students) use ($form, $title, &$count) {
            foreach ($students as $student) {
                $this->notifications->notify(
                    $student,
                    'feedback',
                    $title,
                    $form->title,
                    route('student.feedback.show', $form),
                    self::NOTIFICATION_SUBJECT,
                    (int) $form->getKey(),
                );
                $count++;
            }
        });

        return $count;
    }

    public function close(FeedbackForm $form, User $actor): void
    {
        $form->forceFill(['status' => FeedbackForm::STATUS_CLOSED])->save();
        $this->audit->log('feedback.closed', $form, null, ['title' => $form->title], $actor);
    }

    /** Delete the form with all its responses (the admin confirms this explicitly). */
    public function delete(FeedbackForm $form, User $actor): void
    {
        DB::transaction(function () use ($form, $actor) {
            $this->audit->log('feedback.deleted', $form, ['title' => $form->title, 'responses' => $form->responses()->count()], null, $actor);
            $this->notifications->forgetSubject(self::NOTIFICATION_SUBJECT, (int) $form->getKey());
            $form->delete();
        });
    }

    /** A fresh draft copy with the same questions and no responses — for recurring surveys. */
    public function duplicate(FeedbackForm $form, User $actor): FeedbackForm
    {
        $form->loadMissing('questions.options');

        $questions = $form->questions->map(fn (FeedbackQuestion $q) => [
            'type' => $q->type,
            'body' => $q->body,
            'help_text' => $q->help_text,
            'is_required' => $q->is_required,
            'allow_other' => $q->allow_other,
            'options' => $q->options->pluck('body')->all(),
        ])->all();

        return $this->create([
            'title' => mb_substr($form->title.' (কপি)', 0, 200),
            'description' => $form->description,
            'course_id' => $form->course_id,
            'is_anonymous' => $form->is_anonymous,
            'identity_optional' => $form->identity_optional,
            'identity_default_given' => $form->identity_default_given,
            'closes_at' => null,
            'audience' => $form->audience,
            'recipients' => $form->recipients()->pluck('users.id')->all(),
            'is_public' => false,
        ], $questions, $actor);
    }

    /**
     * Answer counts the builder shows next to each question/option, so staff can see what an edit touches.
     *
     * @return array{questions: array<int, int>, options: array<int, int>, other: array<int, int>}
     */
    public function answerCounts(FeedbackForm $form): array
    {
        $questionIds = $form->questions()->pluck('id');

        return [
            'questions' => FeedbackAnswer::query()->whereIn('feedback_question_id', $questionIds)
                ->selectRaw('feedback_question_id, COUNT(*) AS n')->groupBy('feedback_question_id')->pluck('n', 'feedback_question_id')
                ->map(fn ($n) => (int) $n)->all(),
            'options' => DB::table('feedback_answer_options')
                ->join('feedback_options', 'feedback_options.id', '=', 'feedback_answer_options.feedback_option_id')
                ->whereIn('feedback_options.feedback_question_id', $questionIds)
                ->selectRaw('feedback_option_id, COUNT(*) AS n')->groupBy('feedback_option_id')->pluck('n', 'feedback_option_id')
                ->map(fn ($n) => (int) $n)->all(),
            'other' => FeedbackAnswer::query()->whereIn('feedback_question_id', $questionIds)->whereNotNull('text_value')
                ->whereHas('question', fn ($q) => $q->whereIn('type', [FeedbackQuestion::TYPE_SINGLE, FeedbackQuestion::TYPE_MULTIPLE]))
                ->selectRaw('feedback_question_id, COUNT(*) AS n')->groupBy('feedback_question_id')->pluck('n', 'feedback_question_id')
                ->map(fn ($n) => (int) $n)->all(),
        ];
    }

    /**
     * Apply the builder's question list IN PLACE, matching rows by id, so stored answers keep pointing at
     * the same question/option after a spelling fix. Rules once a question has answers:
     *   - body, help text, required, order and option text may change (the builder warns about meaning);
     *   - options/questions may be added (earlier respondents simply did not see them);
     *   - deleting an answered option/question deletes those answers (the builder confirms first);
     *   - the type is frozen, except single → multiple (every single answer is a valid multiple answer);
     *   - "Other" cannot be switched off while "other" answers exist.
     * A posted id that is not this form's own row fails closed.
     *
     * @param  list<array<string, mixed>>  $questions
     * @return array<string, int> what changed, for the audit log
     */
    private function syncQuestions(FeedbackForm $form, array $questions): array
    {
        $existing = $form->questions()->with('options')->get()->keyBy('id');
        $counts = $this->answerCounts($form);
        $stats = ['questions_added' => 0, 'questions_edited' => 0, 'questions_deleted' => 0, 'options_added' => 0,
            'options_edited' => 0, 'options_deleted' => 0, 'answers_removed' => 0];
        $kept = [];

        foreach (array_values($questions) as $i => $q) {
            $id = isset($q['id']) ? (int) $q['id'] : null;
            if ($id === null) {
                $this->createQuestion($form, $q, $i + 1);
                $stats['questions_added']++;

                continue;
            }

            /** @var FeedbackQuestion|null $question */
            $question = $existing->get($id);
            if ($question === null || in_array($id, $kept, true)) {
                throw ValidationException::withMessages(['questions' => __('feedback.question_stale')]);
            }
            $kept[] = $id;
            $answered = ($counts['questions'][$id] ?? 0) > 0;

            if ($q['type'] !== $question->type && $answered
                && ! ($question->type === FeedbackQuestion::TYPE_SINGLE && $q['type'] === FeedbackQuestion::TYPE_MULTIPLE)) {
                throw ValidationException::withMessages(['questions' => __('feedback.type_locked', ['n' => bn($i + 1)])]);
            }
            $allowOther = FeedbackQuestion::supportsOther($q['type']) && (bool) ($q['allow_other'] ?? false);
            if ($question->allow_other && ! $allowOther && ($counts['other'][$id] ?? 0) > 0) {
                throw ValidationException::withMessages(['questions' => __('feedback.other_locked', ['n' => bn($i + 1)])]);
            }

            $typeChanged = $q['type'] !== $question->type;
            $question->fill([
                'type' => $q['type'],
                'body' => trim((string) $q['body']),
                'help_text' => filled($q['help_text'] ?? null) ? trim((string) $q['help_text']) : null,
                'is_required' => (bool) ($q['is_required'] ?? false),
                'allow_other' => $allowOther,
                'sort_order' => $i + 1,
            ]);
            if ($question->isDirty(['type', 'body', 'help_text', 'is_required', 'allow_other'])) {
                $stats['questions_edited']++;
            }
            $question->save();

            $this->syncOptions($question, $q['options'] ?? [], $counts['options'], $stats, $typeChanged);
        }

        foreach ($existing->except($kept) as $gone) {
            $stats['answers_removed'] += $counts['questions'][$gone->id] ?? 0;
            $stats['questions_deleted']++;
            $gone->delete();   // options and answers cascade
        }

        return $stats;
    }

    /**
     * @param  list<array{id?: int|null, body: string}|string>  $posted
     * @param  array<int, int>  $picks  answers per option id
     * @param  array<string, int>  $stats
     */
    private function syncOptions(FeedbackQuestion $question, array $posted, array $picks, array &$stats, bool $typeChanged = false): void
    {
        $current = $question->options->keyBy('id');

        if (! $question->hasOptions()) {
            $question->options()->delete();

            return;
        }
        if ($question->type === FeedbackQuestion::TYPE_YES_NO) {
            // Fixed options, never touched once saved (their answers point at them). Only a question that just
            // BECAME yes/no — possible only while it has no answers — gets its old choices replaced.
            if ($typeChanged || $current->isEmpty()) {
                $question->options()->delete();
                $this->writeOptions($question, FeedbackQuestion::YES_NO_OPTIONS);
            }

            return;
        }

        $kept = [];
        foreach (array_values($posted) as $j => $o) {
            $o = is_array($o) ? $o : ['id' => null, 'body' => (string) $o];
            $id = isset($o['id']) ? (int) $o['id'] : null;
            $body = trim((string) $o['body']);

            if ($id === null) {
                $question->options()->create(['body' => $body, 'sort_order' => $j + 1]);
                $stats['options_added']++;

                continue;
            }
            $option = $current->get($id);
            if ($option === null || in_array($id, $kept, true)) {
                throw ValidationException::withMessages(['questions' => __('feedback.question_stale')]);
            }
            $kept[] = $id;
            $option->fill(['body' => $body, 'sort_order' => $j + 1]);
            if ($option->isDirty('body')) {
                $stats['options_edited']++;
            }
            $option->save();
        }

        $gone = $current->except($kept);   // Eloquent except() = by primary key; result is re-indexed
        if ($gone->isNotEmpty()) {
            $stats['options_deleted'] += $gone->count();
            $stats['answers_removed'] += $gone->sum(fn ($o) => $picks[$o->id] ?? 0);
            FeedbackOption::query()->whereKey($gone->modelKeys())->delete();   // their picks cascade
            // An answer whose only pick was a deleted option (and has no "other" text) is no answer at all now.
            FeedbackAnswer::query()->where('feedback_question_id', $question->id)
                ->whereDoesntHave('options')->whereNull('text_value')->whereNull('rating_value')->delete();
        }
    }

    /** @param list<array<string, mixed>> $questions */
    private function writeQuestions(FeedbackForm $form, array $questions): void
    {
        foreach (array_values($questions) as $i => $q) {
            $this->createQuestion($form, $q, $i + 1);
        }
    }

    /** @param array<string, mixed> $q */
    private function createQuestion(FeedbackForm $form, array $q, int $order): FeedbackQuestion
    {
        $question = $form->questions()->create([
            'type' => $q['type'],
            'body' => trim((string) $q['body']),
            'help_text' => filled($q['help_text'] ?? null) ? trim((string) $q['help_text']) : null,
            'is_required' => (bool) ($q['is_required'] ?? false),
            'allow_other' => FeedbackQuestion::supportsOther($q['type']) && (bool) ($q['allow_other'] ?? false),
            'sort_order' => $order,
        ]);

        if ($question->hasOptions()) {
            $this->writeOptions($question, $question->type === FeedbackQuestion::TYPE_YES_NO
                ? FeedbackQuestion::YES_NO_OPTIONS
                : array_map(fn ($o) => is_array($o) ? (string) ($o['body'] ?? '') : (string) $o, $q['options'] ?? []));
        }

        return $question;
    }

    /** @param list<string> $bodies */
    private function writeOptions(FeedbackQuestion $question, array $bodies): void
    {
        foreach (array_values($bodies) as $j => $body) {
            $question->options()->create(['body' => trim($body), 'sort_order' => $j + 1]);
        }
    }
}
