<?php

namespace App\Models;

use Database\Factories\LessonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'course_id', 'slug', 'title', 'description', 'summary', 'syllabus',
    'held_on', 'date_label', 'duration_minutes', 'duration_label',
    'media_provider', 'media_url', 'media_file_id', 'audio_file_id', 'video_url',
    'sort_order', 'is_published', 'presence_on', 'legacy_id',
])]
class Lesson extends Model
{
    /** @use HasFactory<LessonFactory> */
    use HasFactory;

    /** The first time it is published: late হাজিরা and the "new class" notice count from then. */
    protected static function booted(): void
    {
        static::saving(function (Lesson $lesson) {
            if ($lesson->is_published && $lesson->published_at === null && $lesson->isDirty('is_published')) {
                $lesson->published_at = now();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'held_on' => 'date',
            'is_published' => 'boolean',
            'presence_on' => 'boolean',
            'published_at' => 'datetime',
            'announced_at' => 'datetime',
            'presence_reminded_at' => 'datetime',
            'duration_minutes' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /** Audio uploaded to Cloudflare R2 from the lesson form (played by the site's own player). */
    public function hasUploadedAudio(): bool
    {
        return $this->media_provider === 'r2' && $this->audioFile?->isReady();
    }

    /**
     * Address for the site's own audio player: uploaded (R2) audio from a public or short-lived
     * signed address, else a plain .mp3/.m4a "other" link. Null when the lesson has neither.
     */
    public function playableAudioUrl(): ?string
    {
        if ($this->hasUploadedAudio()) {
            try {
                return app(\App\Services\Media\AudioStorageService::class)->playUrl($this->audioFile);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $this->directAudioUrl();
    }

    /** @return BelongsTo<MediaFile, $this> */
    public function audioFile(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class, 'audio_file_id');
    }

    /** Derived, not stored, so changing storage provider needs no data rewrite. Null for R2 audio. */
    public function embedUrl(): ?string
    {
        if ($this->media_provider === 'r2' || $this->media_provider === 'none') {
            return null;
        }

        if ($this->media_provider === 'google_drive' && $this->media_file_id) {
            return 'https://drive.google.com/file/d/'.$this->media_file_id.'/preview';
        }

        return $this->media_url;
    }

    /** Extract the YouTube video ID and return a privacy-enhanced embed URL. */
    public function youtubeEmbedUrl(): ?string
    {
        $id = $this->youtubeVideoId();

        return $id ? 'https://www.youtube-nocookie.com/embed/'.$id : null;
    }

    /**
     * The 11-character video id from any common YouTube link: watch?v=, youtu.be/, embed/, shorts/, live/,
     * v/ (www, m. and music. hosts). Null for anything else.
     */
    public function youtubeVideoId(): ?string
    {
        $id = self::parseYoutubeId($this->video_url);

        // A class held live on YouTube is its own recording (only where the live class was loaded with it).
        return $id ?? ($this->relationLoaded('liveClass') && $this->liveClass?->hasRecording() ? $this->liveClass->youtubeId() : null);
    }

    /** Google Drive FILE id from …/file/d/ID/…, open?id=ID or uc?id=ID. Null for folders and other links. */
    public static function parseDriveFileId(?string $url): ?string
    {
        if (! $url || ! str_contains($url, 'drive.google.com') && ! str_contains($url, 'docs.google.com')) {
            return null;
        }

        return preg_match('#(?:/file/d/|[?&]id=)([A-Za-z0-9_-]{6,})#', $url, $m) ? $m[1] : null;
    }

    public static function parseYoutubeId(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        if (preg_match('#(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/|v/)|youtu\.be/)([a-zA-Z0-9_-]{11})#', $url, $m)) {
            return $m[1];
        }

        return null;
    }

    /** Start offset in seconds from a shared link's t= / start= (e.g. ?t=90, ?t=1m30s). */
    public function youtubeStart(): ?int
    {
        if (! $this->video_url || ! preg_match('#[?&](?:t|start)=((?:\d+h)?(?:\d+m)?\d+s?)\b#', $this->video_url, $m)) {
            return null;
        }

        preg_match('/^(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s?)?$/', $m[1], $p);
        $seconds = (int) ($p[1] ?? 0) * 3600 + (int) ($p[2] ?? 0) * 60 + (int) ($p[3] ?? 0);

        return $seconds > 0 ? $seconds : null;
    }

    /** A plain audio file link (…/x.mp3, .m4a …) given as an "other" link — played by the site's own player. */
    public function directAudioUrl(): ?string
    {
        if ($this->media_provider !== 'external' || ! $this->media_url) {
            return null;
        }

        $path = strtolower((string) parse_url($this->media_url, PHP_URL_PATH));

        return preg_match('/\.(mp3|m4a|aac|ogg|oga|opus|wav|webm|flac)$/', $path) ? $this->media_url : null;
    }

    /** Its live class, when it is (or was) held live: the newest one. @return HasOne<LiveClass, $this> */
    public function liveClass(): HasOne
    {
        return $this->hasOne(LiveClass::class)->latestOfMany();
    }

    /** Recordings of its live classes, newest class last. @return HasManyThrough<MediaFile, LiveClass, $this> */
    public function recordings(): HasManyThrough
    {
        return $this->hasManyThrough(MediaFile::class, LiveClass::class, 'lesson_id', 'live_class_id')
            ->where('media_files.status', MediaFile::STATUS_READY)->orderBy('media_files.recorded_at')->orderBy('media_files.id');
    }

    /** The live class to show on the class page: still to come or on now. */
    public function activeLive(): ?LiveClass
    {
        $live = \App\Support\Features::on('live_classes') ? $this->liveClass : null;

        return $live && in_array($live->stateAt(), [LiveClass::UPCOMING, LiveClass::OPEN], true) ? $live : null;
    }

    /** @return HasMany<LessonResource, $this> */
    public function resources(): HasMany
    {
        return $this->hasMany(LessonResource::class)->orderBy('sort_order');
    }

    /** @return HasMany<LessonPresence, $this> */
    public function presences(): HasMany
    {
        return $this->hasMany(LessonPresence::class);
    }

    /** @return HasMany<MediaProgress, $this> */
    public function mediaProgress(): HasMany
    {
        return $this->hasMany(MediaProgress::class);
    }

    /** The day this class counts for in হাজিরা: its class date, or the day it was added. */
    public function presenceDate(): \Carbon\CarbonImmutable
    {
        return \Carbon\CarbonImmutable::parse(($this->held_on ?? $this->created_at ?? now())->format('Y-m-d'), config('app.timezone'));
    }

    /** What the player can measure: 'audio' (our own file), 'video' (YouTube), or null (Drive, a link, nothing). */
    public function measurableKind(): ?string
    {
        $this->loadMissing('liveClass');   // a YouTube class held live is its own recording
        if ($this->hasUploadedAudio() || $this->directAudioUrl() !== null) {
            return 'audio';
        }

        return $this->youtubeVideoId() !== null ? 'video' : null;
    }

    /** @return HasMany<LessonView, $this> */
    public function views(): HasMany
    {
        return $this->hasMany(LessonView::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
