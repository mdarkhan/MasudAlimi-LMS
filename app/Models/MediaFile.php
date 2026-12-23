<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One audio file in the Cloudflare R2 bucket. Only `AudioStorageService` writes these rows.
 */
#[Fillable([
    'object_key', 'original_name', 'mime', 'size_bytes', 'duration_seconds',
    'status', 'uploaded_by', 'completed_at', 'live_class_id', 'recorded_at',
])]
class MediaFile extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_READY = 'ready';

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'duration_seconds' => 'integer',
            'completed_at' => 'datetime',
            'recorded_at' => 'datetime',
        ];
    }

    public function isReady(): bool
    {
        return $this->status === self::STATUS_READY;
    }

    /** @return HasMany<Lesson, $this> */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class, 'audio_file_id');
    }

    /** Set when it is the recording of a live class. @return BelongsTo<LiveClass, $this> */
    public function liveClass(): BelongsTo
    {
        return $this->belongsTo(LiveClass::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** "12.4 MB" — locale-aware digits through bn(). */
    public static function formatBytes(int|float $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        $number = number_format($bytes, ($i === 0 || $bytes >= 100) ? 0 : 1, '.', '');
        if (str_contains($number, '.')) {
            $number = rtrim(rtrim($number, '0'), '.');
        }

        return bn($number).' '.$units[$i];
    }

    /** "1:05:09" / "42:10". */
    public static function formatDuration(?int $seconds): ?string
    {
        if (! $seconds) {
            return null;
        }

        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;

        return bn($h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s));
    }

    public function sizeLabel(): string
    {
        return self::formatBytes($this->size_bytes);
    }

    public function durationLabel(): ?string
    {
        return self::formatDuration($this->duration_seconds);
    }
}
