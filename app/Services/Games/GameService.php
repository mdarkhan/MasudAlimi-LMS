<?php

namespace App\Services\Games;

use App\Models\GamePlay;
use App\Models\GamePuzzle;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * খেলাঘর engine (owner 2026-12-11) — the ONLY writer of `game_puzzles` and `game_plays`.
 *
 * - One puzzle per game per Dhaka day, built lazily on the first visit (deterministic for the date, so no cron and a
 *   race just meets the unique index). Its number (#১, #২ …) counts days since EPOCH.
 * - A play is answered round by round, in order; each round is checked on the server and can never be answered again.
 *   The key of a round reaches the browser only after it is answered. Only today's puzzle can be answered.
 * - Streak = consecutive days with at least one finished game (an unfinished today does not break it); derived, never stored.
 * - Practice only: never writes points, attempts, scores or rankings.
 */
class GameService
{
    public const EPOCH = '2026-12-11';

    public function __construct(private readonly GameRegistry $games) {}

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now()->startOfDay();
    }

    public function number(GamePuzzle $puzzle): int
    {
        return (int) CarbonImmutable::parse(self::EPOCH)->startOfDay()->diffInDays($puzzle->puzzle_date->startOfDay()) + 1;
    }

    /** Today's (or a given day's) puzzle, built on first use; null when the game has nothing to build from. */
    public function puzzle(string $game, ?CarbonImmutable $date = null): ?GamePuzzle
    {
        $type = $this->games->get($game);
        $date = ($date ?? $this->today())->startOfDay();
        $find = fn () => GamePuzzle::query()->where('game', $game)->whereDate('puzzle_date', $date->toDateString())->first();
        if ($existing = $find()) {
            return $existing;
        }
        $built = $type->generate($date);
        if ($built === null) {
            return null;
        }
        try {
            return GamePuzzle::create(['game' => $game, 'puzzle_date' => $date->toDateString(), 'payload' => $built['payload'], 'answer' => $built['answer']]);
        } catch (UniqueConstraintViolationException) {
            return $find();
        }
    }

    public function playOf(GamePuzzle $puzzle, GamePlayer $player): ?GamePlay
    {
        if (! $player->known()) {
            return null;
        }

        return $this->ownPlays(GamePlay::query()->where('puzzle_id', $puzzle->id), $player)->first();
    }

    /**
     * Answer the next round of today's puzzle.
     *
     * @return array{correct: bool, reveal: array<string, mixed>, score: int, max_score: int, finished: bool}
     */
    public function answer(GamePuzzle $puzzle, GamePlayer $player, int $round, mixed $given): array
    {
        $type = $this->games->get($puzzle->game);
        abort_unless($player->known() && (! $player->isGuest() || $type->guestsMayPlay()), 403);
        if (! $puzzle->puzzle_date->isSameDay($this->today())) {
            throw ValidationException::withMessages(['puzzle' => __('games.stale')]);
        }
        $rounds = $type->rounds($puzzle);

        return DB::transaction(function () use ($puzzle, $player, $round, $given, $type, $rounds) {
            DB::table('game_plays')->insertOrIgnore([
                'puzzle_id' => $puzzle->id, ...$player->key(), 'answers' => '[]', 'score' => 0, 'max_score' => $rounds,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            /** @var GamePlay $play */
            $play = $this->ownPlays(GamePlay::query()->where('puzzle_id', $puzzle->id), $player)->lockForUpdate()->firstOrFail();
            $answers = $play->answers ?? [];
            if ($play->finished_at !== null || $round !== count($answers) || $round >= $rounds) {
                throw ValidationException::withMessages(['round' => __('games.bad_round')]);
            }

            $result = $type->check($puzzle, $round, $given);
            $answers[] = ['given' => $given, 'correct' => $result['correct'], 'reveal' => $result['reveal']];
            $finished = count($answers) >= $rounds;
            $play->forceFill([
                'answers' => $answers,
                'score' => $play->score + ($result['correct'] ? 1 : 0),
                'max_score' => $rounds,
                'finished_at' => $finished ? now() : null,
            ])->save();

            return [...$result, 'score' => (int) $play->score, 'max_score' => $rounds, 'finished' => $finished];
        });
    }

    /** Consecutive days (ending today, or yesterday while today is still unplayed) with a finished game. */
    public function streak(GamePlayer $player): int
    {
        if (! $player->known()) {
            return 0;
        }
        $days = $this->ownPlays(GamePlay::query()->join('game_puzzles as p', 'p.id', '=', 'game_plays.puzzle_id'), $player, 'game_plays.')
            ->whereNotNull('game_plays.finished_at')
            ->where('p.puzzle_date', '>', $this->today()->subDays(400)->toDateString())
            ->distinct()->orderByDesc('p.puzzle_date')->pluck('p.puzzle_date')
            ->map(fn ($d) => CarbonImmutable::parse($d)->toDateString())->flip();

        $day = $this->today();
        if (! $days->has($day->toDateString())) {
            $day = $day->subDay();
        }
        $streak = 0;
        while ($days->has($day->toDateString())) {
            $streak++;
            $day = $day->subDay();
        }

        return $streak;
    }

    /**
     * The hub: every game's today state for this player.
     *
     * @return list<array{key: string, available: bool, guests: bool, number: ?int, played: bool, finished: bool, score: ?int, max: ?int}>
     */
    public function hub(GamePlayer $player): array
    {
        return array_map(function (string $key) use ($player) {
            $type = $this->games->get($key);
            $puzzle = $this->puzzle($key);
            $play = $puzzle ? $this->playOf($puzzle, $player) : null;

            return [
                'key' => $key,
                'available' => $puzzle !== null,
                'guests' => $type->guestsMayPlay(),
                'number' => $puzzle ? $this->number($puzzle) : null,
                'played' => $play !== null,
                'finished' => $play?->finished_at !== null,
                'score' => $play?->score,
                'max' => $puzzle ? $type->rounds($puzzle) : null,
            ];
        }, $this->games->keys());
    }

    private function ownPlays(Builder $query, GamePlayer $player, string $prefix = ''): Builder
    {
        return $player->userId !== null
            ? $query->where($prefix.'user_id', $player->userId)
            : $query->whereNull($prefix.'user_id')->where($prefix.'guest_token', $player->guestToken);
    }
}
