<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One day's puzzle of one game. Written only by GameService. `answer` is the key — hidden from every serialisation. */
#[Fillable(['game', 'puzzle_date', 'payload', 'answer'])]
#[Hidden(['answer'])]
class GamePuzzle extends Model
{
    protected function casts(): array
    {
        return ['puzzle_date' => 'immutable_date', 'payload' => 'array', 'answer' => 'array'];
    }

    public function plays(): HasMany
    {
        return $this->hasMany(GamePlay::class, 'puzzle_id');
    }
}
