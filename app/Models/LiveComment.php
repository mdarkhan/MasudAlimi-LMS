<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A comment, or a reply to one, beside a live class. Written only by LiveCommentService. */
#[Fillable(['live_class_id', 'user_id', 'parent_id', 'reply_to_id', 'body', 'by_staff', 'anonymous', 'rev', 'answered_at', 'removed_at'])]
class LiveComment extends Model
{
    public const MAX_LENGTH = 500;

    protected function casts(): array
    {
        return ['by_staff' => 'boolean', 'anonymous' => 'boolean', 'rev' => 'integer', 'answered_at' => 'datetime', 'removed_at' => 'datetime'];
    }

    /** @return BelongsTo<LiveClass, $this> */
    public function liveClass(): BelongsTo
    {
        return $this->belongsTo(LiveClass::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function likers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'live_comment_likes');
    }
}
