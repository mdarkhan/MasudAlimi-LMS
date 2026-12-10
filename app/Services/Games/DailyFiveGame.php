<?php

namespace App\Services\Games;

use App\Models\GamePuzzle;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Services\Review\ReviewService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * দৈনিক ৫ প্রশ্ন — five questions a day from the institution's own exam bank, signed-in players only.
 *
 * Source = the questions ReviewService may already show: active questions of quizzes that are closed AND released
 * (ReviewService::eligibleQuizIds), so a live exam's key can never leak (CLAUDE.md rule 2). Re-checked at every view and
 * answer, so a quiz that is reopened drops out. Questions used in the last REPEAT_DAYS are avoided while the bank allows.
 * Scoring follows the exam rule (exact set → right). The key is read live, so a regrade is followed.
 */
class DailyFiveGame implements GameType
{
    public const KEY = 'daily_five';
    public const SIZE = 5;
    public const REPEAT_DAYS = 120;

    public function __construct(private readonly ReviewService $review) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function guestsMayPlay(): bool
    {
        return false;
    }

    public function generate(CarbonImmutable $date): ?array
    {
        $candidates = $this->eligible()->pluck('id')->map(fn ($id) => (int) $id)->sort()->values();
        if ($candidates->isEmpty()) {
            return null;
        }
        $recent = GamePuzzle::query()->where('game', self::KEY)
            ->where('puzzle_date', '>=', $date->subDays(self::REPEAT_DAYS)->toDateString())
            ->where('puzzle_date', '<', $date->toDateString())->pluck('payload')
            ->flatMap(fn ($p) => $p['questions'] ?? [])->map(fn ($id) => (int) $id);
        $fresh = $candidates->diff($recent)->values();
        $pool = $fresh->count() >= self::SIZE ? $fresh : $candidates;

        $rng = new Randomizer(new Mt19937(crc32(self::KEY.'|'.$date->toDateString())));
        $pick = $rng->shuffleArray($pool->all());

        return ['payload' => ['questions' => array_slice($pick, 0, min(self::SIZE, count($pick)))], 'answer' => ['source' => 'quiz_options.is_correct']];
    }

    public function rounds(GamePuzzle $puzzle): int
    {
        return $this->live($puzzle)->count();
    }

    public function present(GamePuzzle $puzzle): array
    {
        return $this->live($puzzle)->map(fn (QuizQuestion $q) => [
            'body' => $q->body,
            'quiz' => $q->quiz?->title,
            'multiple' => $q->type === QuizQuestion::TYPE_MULTIPLE,
            'options' => $q->options->map(fn (QuizOption $o) => ['id' => $o->id, 'body' => $o->body])->values()->all(),
        ])->values()->all();
    }

    public function check(GamePuzzle $puzzle, int $round, mixed $given): array
    {
        $question = $this->live($puzzle)->values()->get($round);
        abort_if($question === null, 404);
        $own = $question->options->pluck('id')->map(fn ($i) => (int) $i);
        $picked = collect(is_array($given) ? $given : [])->filter(fn ($i) => is_int($i) || ctype_digit((string) $i))
            ->map(fn ($i) => (int) $i)->unique()->values();
        if ($picked->isEmpty() || ! is_array($given) || $picked->count() !== count($given) || $picked->diff($own)->isNotEmpty()) {
            throw ValidationException::withMessages(['given' => __('games.bad_answer')]);
        }
        $correctIds = $question->options->where('is_correct', true)->pluck('id')->map(fn ($i) => (int) $i)->sort()->values();

        return [
            'correct' => $picked->sort()->values()->all() === $correctIds->all(),
            'reveal' => ['correct_ids' => $correctIds->all(), 'explanation' => $question->explanation],
        ];
    }

    /** The puzzle's questions that are still eligible, in the puzzle's order, options in authored order. */
    private function live(GamePuzzle $puzzle): Collection
    {
        $ids = collect($puzzle->payload['questions'] ?? [])->map(fn ($id) => (int) $id);
        $found = $this->eligible()->whereIn('id', $ids)
            ->with(['options' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'), 'quiz:id,title'])->get()->keyBy('id');

        return $ids->map(fn ($id) => $found->get($id))->filter()->values();
    }

    private function eligible()
    {
        return QuizQuestion::query()->whereIn('quiz_id', $this->review->eligibleQuizIds())->where('is_active', true)
            ->whereHas('options', fn ($q) => $q->where('is_correct', true))
            ->has('options', '>=', 2);
    }
}
