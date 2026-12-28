<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person in a live audio class. Written only by LiveListenerService. */
#[Fillable(['live_class_id', 'user_id', 'who', 'listening', 'session', 'mid', 'joined_at', 'seen_at', 'removed_at'])]
class LiveListener extends Model
{
    protected $hidden = ['who', 'session', 'mid'];

    protected function casts(): array
    {
        return ['listening' => 'boolean', 'joined_at' => 'datetime', 'seen_at' => 'datetime', 'removed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
