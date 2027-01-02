<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much of one class one student actually played (audio, YouTube video, or the live broadcast). It measures playing,
 * not attention: a muted tab that keeps playing still counts. Only MediaProgressService writes it.
 */
#[Fillable(['user_id', 'lesson_id', 'kind', 'duration_seconds', 'heard_seconds', 'in_time_seconds', 'played_seconds',
    'segments', 'sessions', 'first_at', 'last_at', 'beat_at'])]
class MediaProgress extends Model
{
    protected $table = 'media_progress';

    public const KINDS = ['audio', 'video', 'live'];

    protected function casts(): array
    {
        return [
            'segments' => 'array',
            'duration_seconds' => 'integer',
            'heard_seconds' => 'integer',
            'in_time_seconds' => 'integer',
            'played_seconds' => 'integer',
            'sessions' => 'integer',
            'first_at' => 'datetime',
            'last_at' => 'datetime',
            'beat_at' => 'datetime',
        ];
    }

    /** Share of the class heard, 0–100. */
    /** @param  int|null  $length  the class's length when it grew after this row was saved (a live class still on air) */
    public function percent(bool $inTime = false, ?int $length = null): int
    {
        $duration = max((int) $this->duration_seconds, (int) $length);
        if ($duration <= 0) {
            return 0;
        }

        return (int) min(100, floor(($inTime ? $this->in_time_seconds : $this->heard_seconds) * 100 / $duration));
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
}
