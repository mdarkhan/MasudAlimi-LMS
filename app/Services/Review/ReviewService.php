<?php

namespace App\Services\Review;

use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Wrong-question practice (owner 2026-12-08) — the only writer of `review_items`.
 *
 * Source: questions the student answered WRONG in their own finished attempts (official or practice) of quizzes
 * whose official window has closed and whose results are released — so the answer key is already public to them
 * and nothing here can leak a live exam (CLAUDE.md rule 2). Legacy attempts have no stored answers and add nothing.
 *
 * Leitner boxes: right → next box, due after 1, then 3 days; three right in a row (right in box 3) → mastered (owner 2026-12-08). Wrong → back to box 1,
 * due again in 10 minutes. Checking is server-side; a foreign option id fails closed (like saveAnswer).
 * Practice only: never touches attempts, scores, points or rankings.
 */
class ReviewService
{
    public const SESSION_SIZE = 10;
    public const MAX_BOX = 3;
    private const DAYS = [1 => 1, 2 => 3];
    private const RETRY_MINUTES = 10;

    /** Ids of quizzes whose questions may be reviewed now (closed + released). */
    public function eligibleQuizIds(?CarbonImmutable $now = null): Collection
    {
        $now ??= CarbonImmutable::now();

        return Quiz::query()->where('status', '!=', Quiz::STATUS_DRAFT)->get()
            ->filter(fn (Quiz $q) => ! $q->isOpenAt($now) && $q->resultsReleasedAt($now))
            ->pluck('id');
    }

    /** Add any newly wrong questions to the student's list (idempotent). @return int added */
    public function sync(User $user): int
    {
        $quizIds = $this->eligibleQuizIds();
        if ($quizIds->isEmpty()) {
            return 0;
        }
        $questionIds = DB::table('quiz_answers as a')
            ->join('quiz_attempts as t', 't.id', '=', 'a.attempt_id')
            ->join('quiz_questions as q', 'q.id', '=', 'a.question_id')
            ->where('t.user_id', $user->id)
            ->whereIn('t.quiz_id', $quizIds)
            ->whereIn('t.status', QuizAttempt::RANKABLE_STATUSES)
            ->where('a.is_correct', false)
            ->where('q.is_active', true)
            ->distinct()->pluck('a.question_id');
        if ($questionIds->isEmpty()) {
            return 0;
        }
        $now = now();

        return DB::table('review_items')->insertOrIgnore($questionIds->map(fn ($id) => [
            'user_id' => $user->id, 'question_id' => $id, 'box' => 1, 'due_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ])->all());
    }

    /** @return array{due: int, learning: int, mastered: int} */
    public function counts(User $user): array
    {
        $base = DB::table('review_items')->where('user_id', $user->id);

        return [
            'due' => (clone $base)->whereNull('mastered_at')->where('due_at', '<=', now())->whereIn('question_id', $this->allowedQuestionIds())->count(),
            'learning' => (clone $base)->whereNull('mastered_at')->count(),
            'mastered' => (clone $base)->whereNotNull('mastered_at')->count(),
        ];
    }

    /**
     * The next questions due, with their options in authored order — WITHOUT the key.
     *
     * @return list<array<string, mixed>>
     */
    public function dueQuestions(User $user, int $limit = self::SESSION_SIZE): array
    {
        $items = DB::table('review_items')->where('user_id', $user->id)->whereNull('mastered_at')
            ->where('due_at', '<=', now())->whereIn('question_id', $this->allowedQuestionIds())
            ->orderBy('due_at')->limit($limit)->get();
        $questions = QuizQuestion::query()->whereIn('id', $items->pluck('question_id'))
            ->with(['options' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'), 'quiz:id,title'])->get()->keyBy('id');

        return $items->map(function ($item) use ($questions) {
            $q = $questions->get($item->question_id);

            return $q ? [
                'id' => (int) $item->id,
                'box' => (int) $item->box,
                'quiz' => $q->quiz?->title,
                'body' => $q->body,
                'multiple' => $q->type === QuizQuestion::TYPE_MULTIPLE,
                'options' => $q->options->map(fn (QuizOption $o) => ['id' => $o->id, 'body' => $o->body])->values()->all(),
            ] : null;
        })->filter()->values()->all();
    }

    /**
     * Check an answer and move the item between boxes.
     *
     * @param  list<int>  $optionIds
     * @return array{correct: bool, correct_ids: list<int>, explanation: ?string, box: int, mastered: bool}
     */
    public function answer(User $user, int $itemId, array $optionIds): array
    {
        $item = DB::table('review_items')->where('id', $itemId)->where('user_id', $user->id)->first();
        if (! $item || ! $this->allowedQuestionIds()->contains($item->question_id)) {
            abort(404);
        }
        $question = QuizQuestion::query()->with('options')->findOrFail($item->question_id);
        $own = $question->options->pluck('id')->map(fn ($i) => (int) $i);
        $picked = collect($optionIds)->map(fn ($i) => (int) $i)->unique()->values();
        if ($picked->isEmpty() || $picked->diff($own)->isNotEmpty()) {
            throw ValidationException::withMessages(['options' => __('review.bad_option')]);
        }
        $correctIds = $question->options->where('is_correct', true)->pluck('id')->map(fn ($i) => (int) $i)->sort()->values();
        $correct = $picked->sort()->values()->all() === $correctIds->all();

        $box = (int) $item->box;
        $mastered = false;
        if ($correct) {
            $mastered = $box >= self::MAX_BOX;
            $box = min(self::MAX_BOX, $box + 1);
            $due = now()->addDays(self::DAYS[$box - 1] ?? 30);
        } else {
            $box = 1;
            $due = now()->addMinutes(self::RETRY_MINUTES);
        }
        DB::table('review_items')->where('id', $item->id)->update([
            'box' => $box, 'due_at' => $due,
            'right_count' => DB::raw('right_count + '.($correct ? 1 : 0)),
            'wrong_count' => DB::raw('wrong_count + '.($correct ? 0 : 1)),
            'last_reviewed_at' => now(),
            'mastered_at' => $mastered ? now() : null,
            'updated_at' => now(),
        ]);

        return ['correct' => $correct, 'correct_ids' => $correctIds->all(), 'explanation' => $question->explanation, 'box' => $box, 'mastered' => $mastered];
    }

    /** Questions of currently eligible quizzes (a quiz reopened later drops out until it closes again). */
    private function allowedQuestionIds(): Collection
    {
        return QuizQuestion::query()->whereIn('quiz_id', $this->eligibleQuizIds())->where('is_active', true)->pluck('id');
    }
}
