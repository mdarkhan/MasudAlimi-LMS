<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One player's go at one puzzle. Written only by GameService. `answers` = one entry per answered round. */
#[Fillable(['puzzle_id', 'user_id', 'guest_token', 'answers', 'score', 'max_score', 'finished_at'])]
class GamePlay extends Model
{
    protected function casts(): array
    {
        return ['answers' => 'array', 'finished_at' => 'datetime'];
    }

    public function puzzle(): BelongsTo
    {
        return $this->belongsTo(GamePuzzle::class, 'puzzle_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
