<?php

namespace App\Services\Feedback;

use App\Models\FeedbackForm;
use App\Models\FeedbackQuestion;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\NotificationService;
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
            $form = FeedbackForm::query()->create([
                'title' => $meta['title'],
                'description' => $meta['description'] ?? null,
                'course_id' => $meta['course_id'] ?? null,
                'is_anonymous' => (bool) ($meta['is_anonymous'] ?? false),
                'closes_at' => $meta['closes_at'] ?? null,
                'audience' => $meta['audience'] ?? FeedbackForm::AUDIENCE_ALL,
                'is_public' => (bool) ($meta['is_public'] ?? false),
                'public_token' => ($meta['is_public'] ?? false) ? $this->newToken() : null,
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

            if ($locked && ($questions !== null || (bool) ($meta['is_anonymous'] ?? $form->is_anonymous) !== $form->is_anonymous)) {
                throw ValidationException::withMessages(['questions' => __('feedback.locked_error')]);
            }

            $before = $form->only(['title', 'description', 'course_id', 'is_anonymous', 'closes_at', 'audience', 'is_public']);
            $beforeAudience = $form->audienceQuery()->pluck('id');

            $form->fill([
                'title' => $meta['title'],
                'description' => $meta['description'] ?? null,
                'course_id' => $meta['course_id'] ?? null,
                'closes_at' => $meta['closes_at'] ?? null,
                'audience' => $meta['audience'] ?? $form->audience,
                'is_public' => (bool) ($meta['is_public'] ?? $form->is_public),
            ]);
            if ($form->is_public && $form->public_token === null) {
                $form->public_token = $this->newToken();
            }
            if (! $locked) {
                $form->is_anonymous = (bool) ($meta['is_anonymous'] ?? false);
            }
            if ($form->isDirty('closes_at')) {
                $form->closing_reminder_sent_at = null;   // a new deadline earns a new 24-hour reminder
            }
            $form->save();

            if ($questions !== null) {
                $form->questions()->delete();   // options cascade; no answers exist (not locked)
                $this->writeQuestions($form, $questions);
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

    private function newToken(): string
    {
        return Str::random(32);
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
            'closes_at' => null,
            'audience' => $form->audience,
            'recipients' => $form->recipients()->pluck('users.id')->all(),
            'is_public' => false,
        ], $questions, $actor);
    }

    /** @param list<array<string, mixed>> $questions */
    private function writeQuestions(FeedbackForm $form, array $questions): void
    {
        foreach (array_values($questions) as $i => $q) {
            $question = $form->questions()->create([
                'type' => $q['type'],
                'body' => trim((string) $q['body']),
                'help_text' => filled($q['help_text'] ?? null) ? trim((string) $q['help_text']) : null,
                'is_required' => (bool) ($q['is_required'] ?? false),
                'allow_other' => FeedbackQuestion::supportsOther($q['type']) && (bool) ($q['allow_other'] ?? false),
                'sort_order' => $i + 1,
            ]);

            if ($question->hasOptions()) {
                $options = $question->type === FeedbackQuestion::TYPE_YES_NO
                    ? FeedbackQuestion::YES_NO_OPTIONS
                    : ($q['options'] ?? []);
                foreach (array_values($options) as $j => $body) {
                    $question->options()->create(['body' => trim((string) $body), 'sort_order' => $j + 1]);
                }
            }
        }
    }
}
