<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One student's হাজিরা for one class, as staff marked it in the roll call or the student gave it themselves for a class
 * with nothing to measure. Only PresenceService writes it; a class without a row is worked out from what they played.
 */
#[Fillable(['lesson_id', 'user_id', 'status', 'mode', 'source', 'marked_by', 'note', 'ticked', 'firm'])]
class LessonPresence extends Model
{
    public const STATUSES = ['present', 'absent', 'excused'];

    public const MODES = ['offline', 'online'];

    protected function casts(): array
    {
        return ['ticked' => 'boolean', 'firm' => 'boolean'];
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function marker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}
