<?php

namespace App\Services\Live;

use App\Models\Lesson;
use App\Models\LiveClass;
use App\Models\MediaFile;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Import\BengaliText;
use App\Services\Media\AudioStorageService;
use App\Services\Settings\SettingService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Recordings of live audio classes (owner 2026-12-24). The ustaz's own browser records the microphone (Cloudflare keeps
 * nothing) and uploads it when the class is over; staff listen first, and students get it only once it is published.
 */
class LiveRecordingService
{
    /** Offered qualities, in kbps. One hour is about kbps × 0.45 MB. */
    public const KBPS = [32, 48, 64, 96, 128];

    public const EXTENSIONS = ['m4a', 'webm', 'ogg'];

    public function __construct(
        private readonly AudioStorageService $storage,
        private readonly SettingService $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function kbps(): int
    {
        $kbps = (int) $this->settings->get('rtc_record_kbps');

        return in_array($kbps, self::KBPS, true) ? $kbps : 48;
    }

    /** Hours of recording the free storage still holds at a quality. */
    public function hoursLeft(int $kbps): int
    {
        return (int) floor(max(0, $this->storage->quotaBytes() - $this->storage->usedBytes()) / ($kbps * 450_000));
    }

    /** Is "record" ticked on a new class? */
    public function byDefault(): bool
    {
        return (bool) $this->settings->get('rtc_record_default');
    }

    /** @return array{file: MediaFile, url: string, headers: array<string, string>} */
    public function begin(LiveClass $class, User $by, string $extension, int $size, int $seconds, CarbonImmutable $startedAt): array
    {
        return $this->storage->begin($by, "{$class->title} {$startedAt->format('Y-m-d H-i')}.{$extension}", $size, $seconds, [
            'live_class_id' => $class->getKey(), 'recorded_at' => $startedAt,
        ]);
    }

    /** Make it the class's audio. What it replaces is deleted, unless that is another recording of the same class. */
    public function publish(MediaFile $file): Lesson
    {
        $lesson = $this->lessonOf($file);
        $old = $lesson->audioFile;
        $seconds = (int) $file->duration_seconds;
        $minutes = max(1, (int) round($seconds / 60));

        $lesson->update([
            'media_provider' => 'r2', 'media_url' => null, 'media_file_id' => null, 'audio_file_id' => $file->getKey(),
            ...($seconds > 0 ? ['duration_minutes' => $minutes, 'duration_label' => BengaliText::toBengaliDigits((string) $minutes).' মিনিট'] : []),
        ]);
        $this->audit->log('live_class.recording_published', $lesson, after: ['name' => $file->original_name]);
        if ($old && $old->isNot($file) && $old->live_class_id === null) {
            $this->storage->delete($old);
        }

        return $lesson;
    }

    public function delete(MediaFile $file): void
    {
        $lesson = $this->lessonOf($file);
        if (! $this->storage->delete($file)) {
            throw ValidationException::withMessages(['recording' => __('live.rec_delete_failed')]);
        }
        $this->audit->log('live_class.recording_deleted', $lesson, before: ['name' => $file->original_name]);
    }

    private function lessonOf(MediaFile $file): Lesson
    {
        $lesson = $file->isReady() ? $file->liveClass?->lesson : null;
        abort_if($lesson === null, 404);

        return $lesson;
    }
}
