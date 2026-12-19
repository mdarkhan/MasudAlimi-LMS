<?php

namespace App\Services\Games;

use App\Models\GamePuzzle;
use Carbon\CarbonImmutable;

/**
 * One game of the খেলাঘর. The engine (GameService) owns puzzles, plays, streaks and scoring totals; a game only knows
 * how to build a day's puzzle, what the browser may see of it, and how to check one round. A new game = a new class
 * here + its entry in GameRegistry + its screen in resources/views/games/.
 */
interface GameType
{
    public function key(): string;

    /** May someone who is not signed in play it? */
    public function guestsMayPlay(): bool;

    /**
     * Build the puzzle for a Dhaka day — deterministic for the date, so a race between two first visitors makes the
     * same puzzle. Null = nothing to build from (the game shows "not available today").
     *
     * @return array{payload: array<string, mixed>, answer: array<string, mixed>}|null
     */
    public function generate(CarbonImmutable $date): ?array;

    /** Number of rounds a play of this puzzle has. */
    public function rounds(GamePuzzle $puzzle): int;

    /**
     * What the browser may see — NEVER the key of a round that has not been answered.
     *
     * @return list<array<string, mixed>>
     */
    public function present(GamePuzzle $puzzle): array;

    /**
     * Check one round on the server. A malformed or foreign answer throws a ValidationException (fails closed).
     *
     * @return array{correct: bool, reveal: array<string, mixed>}
     */
    public function check(GamePuzzle $puzzle, int $round, mixed $given): array;
}
