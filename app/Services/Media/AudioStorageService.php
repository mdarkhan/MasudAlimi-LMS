<?php

namespace App\Services\Media;

use App\Models\Lesson;
use App\Models\MediaFile;
use App\Models\Role;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use App\Services\Settings\SettingService;
use App\Support\Slug;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lesson audio in Cloudflare R2 — the ONLY writer of `media_files`.
 *
 * Upload flow (the file never passes through this server, so FlyNode's request limits do not apply):
 *   1. begin()    — checks type/size/quota, writes a `pending` row, returns a signed PUT URL (30 min)
 *   2. the browser PUTs the file straight to R2, with a progress bar
 *   3. complete() — confirms the object exists, records its real size, marks the row `ready`
 * A lesson then points at the row (lessons.audio_file_id). Pending rows older than a day are swept.
 */
class AudioStorageService
{
    /** extension => the Content-Type the object is stored (and later served) with */
    public const TYPES = [
        'mp3' => 'audio/mpeg',
        'm4a' => 'audio/mp4',
        'aac' => 'audio/aac',
        'ogg' => 'audio/ogg',
        'oga' => 'audio/ogg',
        'opus' => 'audio/ogg',
        'wav' => 'audio/wav',
        'webm' => 'audio/webm',
        'flac' => 'audio/flac',
    ];

    public const ALERT_LEVELS = [80, 95, 100];

    private const UPLOAD_MINUTES = 30;

    private const PLAY_MINUTES = 360;

    public function __construct(
        private readonly SettingService $settings,
        private readonly NotificationService $notifications,
    ) {}

    public function configured(): bool
    {
        return filled($this->settings->get('r2_account_id'))
            && filled($this->settings->get('r2_access_key_id'))
            && filled($this->settings->get('r2_secret_access_key'))
            && filled($this->settings->get('r2_bucket'));
    }

    public function bucket(): AudioBucket
    {
        return app(AudioBucket::class);
    }

    public function quotaBytes(): int
    {
        return max(1, (int) $this->settings->get('r2_quota_gb')) * 1024 ** 3;
    }

    public function maxFileBytes(): int
    {
        return max(1, (int) $this->settings->get('r2_max_file_mb')) * 1024 ** 2;
    }

    /** Bytes counted against the quota: finished files plus uploads still in flight. */
    public function usedBytes(): int
    {
        return (int) MediaFile::query()
            ->where(fn ($q) => $q->where('status', MediaFile::STATUS_READY)
                ->orWhere('created_at', '>=', now()->subDay()))
            ->sum('size_bytes');
    }

    /**
     * Step 1: reserve a key and hand back a signed upload URL.
     *
     * @param  array{live_class_id?: int, recorded_at?: \DateTimeInterface}  $recording  set for a recording of a live class
     * @return array{file: MediaFile, url: string, headers: array<string, string>}
     */
    public function begin(User $by, string $filename, int $size, ?int $durationSeconds, array $recording = []): array
    {
        if (! $this->configured()) {
            throw ValidationException::withMessages(['file' => __('media.not_configured')]);
        }

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $type = self::TYPES[$ext] ?? null;
        if ($type === null) {
            throw ValidationException::withMessages(['file' => __('media.bad_type', ['types' => implode(', ', array_keys(self::TYPES))])]);
        }
        if ($size <= 0) {
            throw ValidationException::withMessages(['file' => __('media.empty_file')]);
        }
        // A recording is as long as the class was; only the free space limits it.
        if (! $recording && $size > $this->maxFileBytes()) {
            throw ValidationException::withMessages(['file' => __('media.too_big', ['max' => MediaFile::formatBytes($this->maxFileBytes())])]);
        }
        if ($this->usedBytes() + $size > $this->quotaBytes()) {
            throw ValidationException::withMessages(['file' => __('media.quota_full', [
                'free' => MediaFile::formatBytes(max(0, $this->quotaBytes() - $this->usedBytes())),
            ])]);
        }

        $base = Slug::latin(pathinfo($filename, PATHINFO_FILENAME), 'audio', 50);
        $key = 'lessons/'.now()->format('Y/m').'/'.Str::lower(Str::random(12)).'-'.$base.'.'.$ext;

        $file = MediaFile::query()->create([
            'object_key' => $key,
            'original_name' => Str::limit($filename, 250, ''),
            'mime' => $type,
            'size_bytes' => $size,
            'duration_seconds' => $durationSeconds && $durationSeconds > 0 ? min($durationSeconds, 86400) : null,
            'status' => MediaFile::STATUS_PENDING,
            'uploaded_by' => $by->getKey(),
            ...$recording,
        ]);

        $signed = $this->bucket()->presignUpload($key, $type, self::UPLOAD_MINUTES);

        return ['file' => $file, 'url' => $signed['url'], 'headers' => $signed['headers']];
    }

    /** Step 3: the browser says it finished — believe the bucket, not the browser. */
    public function complete(MediaFile $file): MediaFile
    {
        if ($file->isReady()) {
            return $file;
        }

        $size = $this->bucket()->size($file->object_key);
        if ($size === null) {
            throw ValidationException::withMessages(['file' => __('media.not_arrived')]);
        }

        $file->forceFill([
            'size_bytes' => $size,
            'status' => MediaFile::STATUS_READY,
            'completed_at' => now(),
        ])->save();

        $this->checkAlerts();

        return $file;
    }

    /** The address the student's player streams from. */
    public function playUrl(MediaFile $file): string
    {
        $public = rtrim((string) $this->settings->get('r2_public_url'), '/');
        if ($public !== '') {
            return $public.'/'.implode('/', array_map('rawurlencode', explode('/', $file->object_key)));
        }

        return $this->bucket()->presignDownload($file->object_key, self::PLAY_MINUTES);
    }

    /**
     * Remove a file from the bucket and its row. A file still used by another lesson is kept.
     */
    public function delete(MediaFile $file, ?int $exceptLessonId = null): bool
    {
        $inUse = Lesson::query()->where('audio_file_id', $file->getKey())
            ->when($exceptLessonId, fn ($q) => $q->whereKeyNot($exceptLessonId))
            ->exists();
        if ($inUse) {
            return false;
        }

        if ($this->configured()) {
            try {
                $this->bucket()->delete($file->object_key);
            } catch (\Throwable $e) {
                // Keep the row so the space stays counted and a later sweep can retry.
                Log::warning('R2 delete failed', ['key' => $file->object_key, 'error' => $e::class]);

                return false;
            }
        }

        DB::table('lessons')->where('audio_file_id', $file->getKey())->update(['audio_file_id' => null]);
        $file->delete();
        $this->resetAlertsIfBelow();

        return true;
    }

    /** Delete abandoned uploads (pending for over a day) and the objects they may have left behind. */
    public function sweepAbandoned(): int
    {
        $count = 0;
        MediaFile::query()->where('status', MediaFile::STATUS_PENDING)
            ->where('created_at', '<', now()->subDay())
            ->each(function (MediaFile $file) use (&$count) {
                if ($this->delete($file)) {
                    $count++;
                }
            });

        return $count;
    }

    /** Re-count the real bucket and remember the result for the dashboard. */
    public function recount(): array
    {
        $usage = $this->bucket()->usage();
        $this->settings->set(['r2_bucket_bytes' => $usage['bytes'], 'r2_bucket_objects' => $usage['objects']]);

        return $usage;
    }

    /**
     * Ping super admins once per level as the bucket fills (80%, 95%, 100%).
     */
    public function checkAlerts(): void
    {
        $percent = $this->usedBytes() / $this->quotaBytes() * 100;
        $sent = (int) $this->settings->get('r2_alert_level');
        $level = collect(self::ALERT_LEVELS)->filter(fn ($l) => $percent >= $l)->max() ?? 0;

        if ($level <= $sent) {
            return;
        }

        $this->settings->set(['r2_alert_level' => $level]);

        $admins = User::query()->whereHas('roles', fn ($q) => $q->where('name', Role::SUPER_ADMIN))->get();
        foreach ($admins as $admin) {
            $this->notifications->notify(
                $admin,
                'storage_alert',
                __('media.alert_title', ['percent' => bn($level)]),
                __('media.alert_body', [
                    'used' => MediaFile::formatBytes($this->usedBytes()),
                    'quota' => MediaFile::formatBytes($this->quotaBytes()),
                ]),
                route('admin.audio-storage.index'),
                'storage_alert',
                1,
            );
        }
    }

    private function resetAlertsIfBelow(): void
    {
        $percent = $this->usedBytes() / $this->quotaBytes() * 100;
        $sent = (int) $this->settings->get('r2_alert_level');
        $level = collect(self::ALERT_LEVELS)->filter(fn ($l) => $percent >= $l)->max() ?? 0;

        if ($level < $sent) {
            $this->settings->set(['r2_alert_level' => $level]);
        }
    }

    /**
     * Everything the storage dashboard draws.
     *
     * @return array<string, mixed>
     */
    public function stats(): array
    {
        $ready = MediaFile::query()->where('status', MediaFile::STATUS_READY);
        $used = $this->usedBytes();
        $quota = $this->quotaBytes();
        $seconds = (int) (clone $ready)->sum('duration_seconds');
        $bytesWithDuration = (int) (clone $ready)->whereNotNull('duration_seconds')->sum('size_bytes');

        // Bytes per hour of audio, from files whose length is known (fallback: 64 kbps speech).
        $bytesPerHour = $seconds > 0 && $bytesWithDuration > 0 ? $bytesWithDuration / ($seconds / 3600) : 28_800_000;

        $byCourse = DB::table('media_files')
            ->join('lessons', 'lessons.audio_file_id', '=', 'media_files.id')
            ->join('courses', 'courses.id', '=', 'lessons.course_id')
            ->where('media_files.status', MediaFile::STATUS_READY)
            ->groupBy('courses.id', 'courses.title')
            ->selectRaw('courses.title as title, COUNT(DISTINCT media_files.id) as files, SUM(media_files.size_bytes) as bytes, SUM(media_files.duration_seconds) as seconds')
            ->orderByDesc('bytes')
            ->get();

        $unattachedQuery = (clone $ready)->whereDoesntHave('lessons');
        $unattachedBytes = (int) (clone $unattachedQuery)->sum('size_bytes');

        $months = collect(range(5, 0))->map(function (int $ago) {
            $start = now()->startOfMonth()->subMonths($ago);
            $row = MediaFile::query()->where('status', MediaFile::STATUS_READY)
                ->whereBetween('completed_at', [$start, (clone $start)->endOfMonth()])
                ->selectRaw('COUNT(*) as files, COALESCE(SUM(size_bytes), 0) as bytes')->first();

            return ['label' => $start, 'files' => (int) $row->files, 'bytes' => (int) $row->bytes];
        });

        return [
            'used' => $used,
            'quota' => $quota,
            'free' => max(0, $quota - $used),
            'percent' => min(100, round($used / $quota * 100, 1)),
            'files' => (clone $ready)->count(),
            'pending' => MediaFile::query()->where('status', MediaFile::STATUS_PENDING)->count(),
            'seconds' => $seconds,
            'hours_left' => max(0, ($quota - $used) / $bytesPerHour),
            'by_course' => $byCourse,
            'unattached_bytes' => $unattachedBytes,
            'unattached' => (clone $unattachedQuery)->latest('completed_at')->limit(50)->get(),
            'months' => $months,
            'largest' => (clone $ready)->with('lessons.course')->orderByDesc('size_bytes')->limit(8)->get(),
            'recent' => (clone $ready)->with(['lessons.course', 'uploader'])->latest('completed_at')->limit(8)->get(),
            'bucket_bytes' => $this->settings->get('r2_bucket_bytes'),
            'bucket_objects' => $this->settings->get('r2_bucket_objects'),
            'bucket_counted_at' => $this->settings->updatedAt('r2_bucket_bytes'),
        ];
    }
}
