<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One live class: on Google Meet, Zoom or YouTube Live (mode "link"), or as the site's own live audio (mode "audio",
 * LiveBroadcastService). It may belong to a course's class (lesson_id, owner 2026-12-24). Its state follows the server clock — no cron
 * opens or closes it. The meeting link is never printed in a page: students go through the join route, which checks
 * access and time first (LiveClassController::join).
 */
#[Fillable(['series_id', 'audience', 'course_id', 'lesson_id', 'title', 'mode', 'note', 'url', 'starts_at', 'ends_at', 'may_run_over', 'send_email', 'record', 'cancelled_at', 'ended_at', 'staff_alerted_at', 'created_by'])]
class LiveClass extends Model
{
    public const MODE_LINK = 'link';

    public const MODE_AUDIO = 'audio';

    /** The broadcasting page reports every 20 s; after this long without a word the ustaz is off air. */
    public const ON_AIR_SECONDS = 70;

    protected $hidden = ['broadcast_key', 'broadcast_session'];

    protected $attributes = ['mode' => self::MODE_LINK, 'may_run_over' => true, 'record' => false, 'comments_on' => true, 'comments_rev' => 0];

    public const AUDIENCE_COURSE = 'course';

    public const AUDIENCE_STUDENTS = 'students';

    public const AUDIENCE_PUBLIC = 'public';

    public const UPCOMING = 'upcoming';

    public const OPEN = 'open';

    public const ENDED = 'ended';

    public const CANCELLED = 'cancelled';

    /** Joining opens this long before the start … */
    public const JOIN_BEFORE_MINUTES = 10;

    /** … and, for a class that may run over, stays open this long after the planned end and after the last sound. */
    public const JOIN_AFTER_MINUTES = 30;

    /** A class without a fixed length that nobody ends closes by itself this long after its start (or last sound). */
    public const OPEN_ENDED_HOURS = 5;

    /** closes_at is always derived, so stateAt() and the SQL scopes read one and the same moment. */
    protected static function booted(): void
    {
        static::saving(function (LiveClass $class) {
            if ($class->closes_at === null || $class->isDirty(['starts_at', 'ends_at', 'may_run_over'])) {
                $class->closes_at = $class->plannedClose();
                if ($class->onAir()) {
                    $class->keepOpen();
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'closes_at' => 'datetime',
            'may_run_over' => 'boolean',
            'record' => 'boolean',
            'comments_on' => 'boolean',
            'cancelled_at' => 'datetime',
            'ended_at' => 'datetime',
            'staff_alerted_at' => 'datetime',
            'broadcast_seen_at' => 'datetime',
            'send_email' => 'boolean',
            'aired_seconds' => 'integer',
            'presence_calls' => 'integer',
            'presence_call_until' => 'datetime',
        ];
    }

    public function opensAt(): CarbonInterface
    {
        return $this->starts_at->copy()->subMinutes(self::JOIN_BEFORE_MINUTES);
    }

    /** No fixed length: it goes on until the ustaz ends it. */
    public function openEnded(): bool
    {
        return $this->ends_at === null;
    }

    /** Over at the planned minute, whoever is still talking. */
    public function endsSharp(): bool
    {
        return $this->ends_at !== null && ! $this->may_run_over;
    }

    private function plannedClose(): CarbonInterface
    {
        return match (true) {
            $this->openEnded() => $this->starts_at->copy()->addHours(self::OPEN_ENDED_HOURS),
            $this->endsSharp() => $this->ends_at->copy(),
            default => $this->ends_at->copy()->addMinutes(self::JOIN_AFTER_MINUTES),
        };
    }

    /** The ustaz is talking: the class cannot close under them, unless it ends sharp. */
    public function keepOpen(): void
    {
        $until = now()->addMinutes(self::JOIN_AFTER_MINUTES);
        if (! $this->endsSharp() && $this->closes_at->lt($until)) {
            $this->closes_at = $until;
        }
    }

    public function stateAt(?CarbonInterface $now = null): string
    {
        $now ??= now();

        return match (true) {
            $this->cancelled_at !== null => self::CANCELLED,
            $this->ended_at !== null || $now->gt($this->closes_at) => self::ENDED,
            $now->gte($this->opensAt()) => self::OPEN,
            default => self::UPCOMING,
        };
    }

    public function isOpen(?CarbonInterface $now = null): bool
    {
        return $this->stateAt($now) === self::OPEN;
    }

    public function isAudio(): bool
    {
        return $this->mode === self::MODE_AUDIO;
    }

    /** Recorded in the ustaz's browser and kept with the course's class it belongs to. */
    public function isRecorded(): bool
    {
        return $this->record && $this->isAudio() && $this->lesson_id !== null;
    }

    /** The ustaz's microphone is connected right now. */
    public function onAir(?CarbonInterface $now = null): bool
    {
        return $this->isAudio() && $this->broadcast_session !== null && $this->cancelled_at === null && $this->ended_at === null
            && $this->broadcast_seen_at?->gte(($now ?? now())->copy()->subSeconds(self::ON_AIR_SECONDS)) === true;
    }

    /** There is something to join: a link, or the ustaz on air. */
    public function canJoin(?CarbonInterface $now = null): bool
    {
        return $this->isAudio() ? $this->onAir($now) : $this->url !== null;
    }

    /**
     * Where the class stands, as a lang/live.php state_* key, the same words everywhere: upcoming | open (may be joined, not
     * begun) | live | waiting (no link yet) | ustaz (our own audio, the ustaz not on air) | ended | cancelled.
     */
    public function phase(?CarbonInterface $now = null): string
    {
        $now ??= now();
        $state = $this->stateAt($now);

        return match (true) {
            $state !== self::OPEN => $state,
            $this->isAudio() => $this->onAir($now) ? 'live' : 'ustaz',
            $this->url === null => 'waiting',
            default => $now->gte($this->starts_at) ? 'live' : self::OPEN,
        };
    }

    /** The words on the button that leads to the class. */
    public function actionLabel(?CarbonInterface $now = null): string
    {
        return __('live.'.match (true) {
            // Our own audio is joined before the ustaz is on air too: the sound then starts by itself on that page.
            $this->isAudio() && $this->isOpen($now) => $this->onAir($now) ? 'listen' : 'join',
            ! $this->isOpen($now) || ! $this->canJoin($now) => 'details',
            $this->youtubeId() !== null => 'watch',
            default => 'join',
        });
    }

    /** The next moment its badge or button changes by itself: joining opens, it begins, it closes. */
    public function nextChangeAt(?CarbonInterface $now = null): ?CarbonInterface
    {
        $now ??= now();

        return in_array($this->stateAt($now), [self::ENDED, self::CANCELLED], true) ? null
            : collect([$this->opensAt(), $this->starts_at, $this->closes_at])->filter(fn ($at) => $at->gt($now))->min();
    }

    /** The same for the page it is followed on: once the sound or video is there, nothing may be put in its place. */
    public function nextStageChangeAt(): ?CarbonInterface
    {
        return $this->isOpen() && ($this->isAudio() || $this->youtubeId() !== null) ? null : $this->nextChangeAt();
    }

    /** Open, but still without its link or the ustaz: that comes at no set time, so pages look again now and then. */
    public function isAwaited(): bool
    {
        return in_array($this->phase(), ['waiting', 'ustaz'], true);
    }

    /** What the countdown needs (liveCountdown in live.js). @return array{now: int, starts: int, units: array<string, string>} */
    public function clock(): array
    {
        return self::clockTo($this->starts_at);
    }

    /** @return array{now: int, starts: int, units: array<string, string>} */
    public static function clockTo(CarbonInterface $at): array
    {
        return ['now' => (int) now()->getTimestampMs(), 'starts' => (int) $at->getTimestampMs(),
            'units' => ['d' => __('live.unit_d'), 'h' => __('live.unit_h'), 'm' => __('live.unit_m'), 's' => __('live.unit_s')]];
    }

    public function durationMinutes(): ?int
    {
        return $this->ends_at ? (int) round($this->starts_at->diffInMinutes($this->ends_at)) : null;
    }

    public function durationLabel(): string
    {
        return $this->ends_at ? __('live.minutes', ['n' => bn($this->durationMinutes())]) : __('live.no_limit');
    }

    /** audio | meet | zoom | youtube | other, the last four read from the link; null while there is none. */
    public function provider(): ?string
    {
        return $this->isAudio() ? self::MODE_AUDIO : self::providerOf($this->url);
    }

    public static function providerOf(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $is = fn (string $domain) => $host === $domain || str_ends_with($host, '.'.$domain);

        return match (true) {
            $host === 'meet.google.com' => 'meet',
            $is('zoom.us') || $is('zoom.com') => 'zoom',
            $is('youtube.com') || $is('youtu.be') || $is('youtube-nocookie.com') => 'youtube',
            default => 'other',
        };
    }

    /** What is wrong with a class link, as a lang/live.php key; null when it is fine. */
    public static function linkError(?string $url, bool $public): ?string
    {
        $provider = self::providerOf($url);

        return match (true) {
            blank($url) => null,
            // meet.google.com/new opens a different meeting for everyone who clicks it.
            $provider === 'meet' && ! preg_match('#^/(?:[a-z]{3}-[a-z]{4}-[a-z]{3}|lookup/[\w-]+)/?$#i', (string) parse_url($url, PHP_URL_PATH)) => 'link_meet',
            $provider === 'youtube' && Lesson::parseYoutubeId($url) === null => 'link_youtube',
            // Anyone on the internet could walk into a Meet / Zoom room; a public class is on our own page.
            $provider !== 'youtube' && $public => 'link_public',
            default => null,
        };
    }

    public function youtubeId(): ?string
    {
        return $this->isAudio() ? null : Lesson::parseYoutubeId($this->url);
    }

    /** After a YouTube class ends, the same video is its recording. */
    public function hasRecording(?CarbonInterface $now = null): bool
    {
        return $this->stateAt($now) === self::ENDED && $this->youtubeId() !== null;
    }

    /** Who it is for, in words. */
    public function audienceLabel(): string
    {
        return $this->audience === self::AUDIENCE_COURSE
            ? (string) $this->course?->title
            : __('live.audience_'.$this->audience);
    }

    /** Not cancelled, not over. @param  Builder<LiveClass>  $query */
    public function scopeCurrent(Builder $query, ?CarbonInterface $now = null): void
    {
        $now ??= now();
        $query->whereNull('cancelled_at')->whereNull('ended_at')
            ->where('closes_at', '>=', $now);
    }

    /** SQL form of onAir(), for classes neither cancelled nor ended. @param  Builder<LiveClass>  $query */
    public function scopeOnAirAt(Builder $query, ?CarbonInterface $now = null): void
    {
        $query->where('mode', self::MODE_AUDIO)->whereNotNull('broadcast_session')
            ->where('broadcast_seen_at', '>=', ($now ?? now())->copy()->subSeconds(self::ON_AIR_SECONDS));
    }

    /** SQL form of isOpen() and canJoin() together. @param  Builder<LiveClass>  $query */
    public function scopeJoinableAt(Builder $query, ?CarbonInterface $now = null): void
    {
        $now ??= now();
        $query->openAt($now)->where(fn (Builder $q) => $q
            ->where(fn (Builder $link) => $link->where('mode', self::MODE_LINK)->whereNotNull('url'))
            ->orWhere(fn (Builder $on) => $on->onAirAt($now)));
    }

    /** Not part of a draft: a course's live class shows only once the class and its course are published. @param  Builder<LiveClass>  $query */
    public function scopeReleased(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('lesson_id')
            ->orWhereHas('lesson', fn ($l) => $l->where('is_published', true)->whereHas('course', fn ($c) => $c->where('is_published', true))));
    }

    /** What anyone may open without an account. @param  Builder<LiveClass>  $query */
    public function scopeOpenToEveryone(Builder $query): void
    {
        $query->where('audience', self::AUDIENCE_PUBLIC)->released();
    }

    /** Joinable right now. @param  Builder<LiveClass>  $query */
    public function scopeOpenAt(Builder $query, ?CarbonInterface $now = null): void
    {
        $now ??= now();
        $query->current($now)->where('starts_at', '<=', $now->copy()->addMinutes(self::JOIN_BEFORE_MINUTES));
    }

    /**
     * The classes this student may see: everyone's, and those of the courses they may take (User::canAccessCourse).
     * With audienceQuery() the only definition of who a class is for.
     *
     * @param  Builder<LiveClass>  $query
     */
    public function scopeVisibleTo(Builder $query, User $student): void
    {
        $allowed = $student->accessibleCourseIds();
        $query->released()->where(fn (Builder $q) => $q
            ->whereIn('audience', [self::AUDIENCE_STUDENTS, self::AUDIENCE_PUBLIC])
            ->orWhere(fn (Builder $c) => $c->where('audience', self::AUDIENCE_COURSE)
                ->whereHas('course', fn ($course) => $course->where('is_published', true))
                ->when($allowed !== null, fn (Builder $w) => $w->whereIn('course_id', $allowed))));
    }

    /**
     * The next live classes of these courses, for the course pages (owner 2026-12-29). With $student only what they may see.
     *
     * @param  array<int, int>  $courseIds
     * @return \Illuminate\Support\Collection<int, LiveClass>
     */
    public static function comingFor(array $courseIds, ?User $student = null, int $limit = 3): \Illuminate\Support\Collection
    {
        if (! \App\Support\Features::on('live_classes')) {
            return collect();
        }

        return self::query()->current()->released()->whereIn('course_id', $courseIds)
            ->when($student, fn (Builder $q) => $q->visibleTo($student))
            ->with('course')->orderBy('starts_at')->orderBy('id')->limit($limit)->get();
    }

    /** May this person open the class: anyone for a public one, a student it is meant for, or staff who manage classes. */
    public function followableBy(?User $user): bool
    {
        return match (true) {
            self::query()->openToEveryone()->whereKey($this->getKey())->exists() => true,
            $user === null => false,
            $user->isStudent() => $user->status === User::STATUS_ACTIVE && self::query()->visibleTo($user)->whereKey($this->getKey())->exists(),
            default => $user->hasPermission('lessons.manage'),
        };
    }

    /** Followed on our own page (our audio, or a YouTube video), so comments stand beside it. Meet and Zoom have their own chat. */
    public function hasComments(): bool
    {
        return \App\Support\Features::on('live_comments') && $this->cancelled_at === null && ($this->isAudio() || $this->youtubeId() !== null);
    }

    /** While the class is open; afterwards only what was written. */
    public function showsComments(): bool
    {
        return $this->hasComments() && match ($this->stateAt()) {
            self::OPEN => true,
            self::ENDED => $this->comments()->whereNull('removed_at')->exists(),
            default => false,
        };
    }

    /** @return HasMany<LiveComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(LiveComment::class);
    }

    /** The active students to tell about this class. @return Builder<User> */
    public function audienceQuery(): Builder
    {
        return User::query()->students()->where('status', User::STATUS_ACTIVE)
            // A course's class that is open to everyone still reminds only that course's students.
            ->when($this->audience === self::AUDIENCE_COURSE || $this->lesson_id !== null, fn (Builder $q) => $this->course?->is_published && ($this->lesson_id === null || $this->lesson?->is_published)
                ? $q->mayTakeCourse((int) $this->course_id)
                : $q->whereRaw('0 = 1'));
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /** @return HasMany<MediaFile, $this> */
    public function recordings(): HasMany
    {
        return $this->hasMany(MediaFile::class)->where('status', MediaFile::STATUS_READY)->orderBy('recorded_at')->orderBy('id');
    }

    /** @return HasMany<LiveClassDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(LiveClassDelivery::class);
    }

    /** @return HasMany<LiveClassEmail, $this> */
    public function emails(): HasMany
    {
        return $this->hasMany(LiveClassEmail::class);
    }
}
