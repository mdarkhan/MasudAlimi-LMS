<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A Google-Forms-style survey sent to students. Written only by FeedbackFormService
 * (structure, status) and FeedbackResponseService (submissions).
 *
 * Open = status "open" AND closes_at not yet passed — window-governed by the server
 * clock, no cron (same posture as quizzes and notices).
 */
#[Fillable(['title', 'slug', 'description', 'course_id', 'audience', 'is_public', 'public_token', 'status', 'is_anonymous', 'identity_optional', 'identity_default_given', 'closes_at', 'published_at', 'reminded_at', 'closing_reminder_sent_at', 'created_by'])]
class FeedbackForm extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_OPEN, self::STATUS_CLOSED];

    /** Every active student. */
    public const AUDIENCE_ALL = 'all';

    /** Active students enrolled in course_id. */
    public const AUDIENCE_COURSE = 'course';

    /** Hand-picked students (feedback_form_recipients). */
    public const AUDIENCE_SELECTED = 'selected';

    public const AUDIENCES = [self::AUDIENCE_ALL, self::AUDIENCE_COURSE, self::AUDIENCE_SELECTED];

    protected function casts(): array
    {
        return [
            'is_anonymous' => 'boolean',
            'identity_optional' => 'boolean',
            'identity_default_given' => 'boolean',
            'is_public' => 'boolean',
            'closes_at' => 'datetime',
            'published_at' => 'datetime',
            'reminded_at' => 'datetime',
            'closing_reminder_sent_at' => 'datetime',
        ];
    }

    /** Who answers: every response named, every response anonymous, or anonymous unless the respondent chooses to give their identity. */
    public const IDENTITY_NAMED = 'named';

    public const IDENTITY_ANONYMOUS = 'anonymous';

    public const IDENTITY_OPTIONAL = 'optional';

    public const IDENTITY_MODES = [self::IDENTITY_NAMED, self::IDENTITY_ANONYMOUS, self::IDENTITY_OPTIONAL];

    /**
     * An "optional" form is still `is_anonymous` — nothing is ever derived from an account (so no earlier
     * respondent can be exposed); a respondent's identity is only what they themselves typed in.
     */
    public function identityMode(): string
    {
        return ! $this->is_anonymous ? self::IDENTITY_NAMED
            : ($this->identity_optional ? self::IDENTITY_OPTIONAL : self::IDENTITY_ANONYMOUS);
    }

    public function identityOptional(): bool
    {
        return $this->is_anonymous && $this->identity_optional;
    }

    /** Minutes between two manual reminders, so students are not spammed by repeated clicks. */
    public const REMIND_COOLDOWN_MINUTES = 60;

    /** When the next manual reminder may go out (null = now). */
    public function nextReminderAt(): ?CarbonInterface
    {
        $next = $this->reminded_at?->copy()->addMinutes(self::REMIND_COOLDOWN_MINUTES);

        return $next !== null && $next->isFuture() ? $next : null;
    }

    /** Accepting responses right now. */
    public function isOpenAt(?\DateTimeInterface $now = null): bool
    {
        $now ??= now();

        return $this->status === self::STATUS_OPEN
            && ($this->closes_at === null || $this->closes_at->gt($now));
    }

    /** What students and staff should see as the state (an open form past closes_at reads as closed). */
    public function effectiveStatus(?\DateTimeInterface $now = null): string
    {
        if ($this->status === self::STATUS_OPEN && ! $this->isOpenAt($now)) {
            return self::STATUS_CLOSED;
        }

        return $this->status;
    }

    /** Questions/options/type/anonymity freeze once anyone has answered. */
    public function structureLocked(): bool
    {
        return $this->responses()->exists();
    }

    /** @param Builder<FeedbackForm> $query */
    public function scopeOpenAt(Builder $query, ?\DateTimeInterface $now = null): void
    {
        $now ??= now();

        $query->where('status', self::STATUS_OPEN)
            ->where(fn (Builder $q) => $q->whereNull('closes_at')->orWhere('closes_at', '>', $now));
    }

    /** Forms a student may see: anything that has ever been published (never a draft). @param Builder<FeedbackForm> $query */
    public function scopeVisibleToStudents(Builder $query): void
    {
        $query->whereIn('status', [self::STATUS_OPEN, self::STATUS_CLOSED])->whereNotNull('published_at');
    }

    /**
     * Staff inside a student's panel (StudentActing) never see an anonymous form there: whether the student has answered it
     * would tell who wrote an answer.
     *
     * @param  Builder<FeedbackForm>  $query
     */
    public function scopeHiddenFromStaffVisit(Builder $query): void
    {
        $query->when(\App\Services\Students\StudentActing::active(), fn (Builder $q) => $q->where('is_anonymous', false));
    }

    /**
     * Forms addressed to this student (whatever their status — combine with visibleToStudents/openAt).
     * The single definition of "is this form for me", used by the list, the badge, the dashboard,
     * the form page and the submit guard.
     *
     * @param  Builder<FeedbackForm>  $query
     */
    public function scopeAddressedTo(Builder $query, User $student): void
    {
        $query->hiddenFromStaffVisit();
        $query->where(fn (Builder $q) => $q
            ->where('audience', self::AUDIENCE_ALL)
            ->orWhere(fn (Builder $c) => $c->where('audience', self::AUDIENCE_COURSE)
                ->whereIn('course_id', $student->enrolledCourses()->select('courses.id')))
            ->orWhere(fn (Builder $s) => $s->where('audience', self::AUDIENCE_SELECTED)
                ->whereIn('id', DB::table('feedback_form_recipients')
                    ->select('feedback_form_id')->where('user_id', $student->getKey()))));
    }

    /**
     * The active students this form is addressed to — the mirror of scopeAddressedTo, used for
     * notifications, reminders, the non-responder list and the response rate.
     *
     * @return Builder<User>
     */
    public function audienceQuery(): Builder
    {
        $query = User::query()->students()->where('status', User::STATUS_ACTIVE);

        return match ($this->audience) {
            self::AUDIENCE_COURSE => $query->whereIn('id', DB::table('course_user')
                ->select('user_id')->where('course_id', $this->course_id ?? 0)),
            self::AUDIENCE_SELECTED => $query->whereIn('id', DB::table('feedback_form_recipients')
                ->select('user_id')->where('feedback_form_id', $this->getKey())),
            default => $query,
        };
    }

    public function isAddressedTo(User $student): bool
    {
        return self::query()->whereKey($this->getKey())->addressedTo($student)->exists();
    }

    /** Anyone with the link may answer right now. */
    public function publicLinkOpenAt(?\DateTimeInterface $now = null): bool
    {
        return $this->is_public && $this->public_token !== null && $this->isOpenAt($now);
    }

    /** THE one share link: /f/{slug} (FeedbackShareController decides who needs to log in). */
    public function shareUrl(): ?string
    {
        return $this->slug ? route('feedback.share', $this->slug) : null;
    }

    public function publicUrl(): ?string
    {
        return $this->public_token ? route('feedback.share', $this->public_token) : null;
    }

    /** @return BelongsToMany<User, $this> */
    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'feedback_form_recipients');
    }

    /** @return HasMany<FeedbackQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(FeedbackQuestion::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<FeedbackResponse, $this> */
    public function responses(): HasMany
    {
        return $this->hasMany(FeedbackResponse::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
