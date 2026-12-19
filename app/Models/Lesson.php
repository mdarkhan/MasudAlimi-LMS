<?php

namespace App\Models;

use Database\Factories\LessonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'course_id', 'slug', 'title', 'description', 'summary', 'syllabus',
    'held_on', 'date_label', 'duration_minutes', 'duration_label',
    'media_provider', 'media_url', 'media_file_id', 'audio_file_id', 'video_url',
    'sort_order', 'is_published', 'legacy_id',
])]
class Lesson extends Model
{
    /** @use HasFactory<LessonFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'held_on' => 'date',
            'is_published' => 'boolean',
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
        return self::parseYoutubeId($this->video_url);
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

    /** @return HasMany<LessonResource, $this> */
    public function resources(): HasMany
    {
        return $this->hasMany(LessonResource::class)->orderBy('sort_order');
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
