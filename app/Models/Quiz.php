<?php

namespace App\Models;

use Database\Factories\QuizFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'course_id', 'lesson_id', 'slug', 'title', 'description', 'status',
    'practice_enabled', 'practice_timer_enabled', 'point_cost', 'duration_seconds',
    'starts_at', 'ends_at', 'result_release_at', 'results_released_at',
    'leaderboard_visible', 'counts_toward_overall', 'manual_result', 'shuffle_per_student', 'max_official_attempts', 'created_by',
    'bonus_enabled', 'bonus_threshold_type', 'bonus_threshold_marks', 'bonus_points',
    'legacy_import_batch_id', 'legacy_source_key',
])]
class Quiz extends Model
{
    /** @use HasFactory<QuizFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'result_release_at' => 'datetime',
            'results_released_at' => 'datetime',
            'published_at' => 'datetime',
            'practice_enabled' => 'boolean',
            'practice_timer_enabled' => 'boolean',
            'leaderboard_visible' => 'boolean',
            'counts_toward_overall' => 'boolean',
            'manual_result' => 'boolean',
            'shuffle_per_student' => 'boolean',
            'point_cost' => 'integer',
            'duration_seconds' => 'integer',
            'total_marks' => 'integer',
            'max_official_attempts' => 'integer',
            'bonus_enabled' => 'boolean',
            'bonus_threshold_marks' => 'integer',
            'bonus_points' => 'integer',
        ];
    }

    public const BONUS_THRESHOLD_FULL = 'full';
    public const BONUS_THRESHOLD_MARKS = 'marks';

    /** True when this quiz grants an achievement bonus and the config is usable. */
    public function bonusActive(): bool
    {
        return $this->bonus_enabled && $this->bonus_points > 0 && $this->bonusThreshold() > 0;
    }

    /**
     * The mark a student's obtained score must reach to earn the bonus: the quiz's full
     * marks, or the admin-set threshold when that mode is chosen.
     */
    public function bonusThreshold(): int
    {
        if ($this->bonus_threshold_type === self::BONUS_THRESHOLD_MARKS) {
            return (int) ($this->bonus_threshold_marks ?? 0);
        }

        return (int) ($this->total_marks ?? 0);
    }

    // Student-facing lifecycle states (computed from status + the clock).
    public const STATE_DRAFT = 'draft';        // admin-only, never visible

    public const STATE_UPCOMING = 'upcoming';  // scheduled/published, before starts_at

    public const STATE_OPEN = 'open';          // scheduled/published, within the window

    public const STATE_CLOSED = 'closed';      // scheduled/published, past ends_at

    public const STATE_ARCHIVED = 'archived';  // no new official attempt (practice may remain)

    /**
     * Whether a new official attempt may START now.
     *
     * Both `scheduled` and `published` are live-eligible; the time window governs
     * actual openness, so a quiz opens at `starts_at` and closes at `ends_at`
     * WITHOUT any status mutation — nothing depends on a cron job flipping a flag.
     * `draft` and `archived` are never open. Server clock is authoritative.
     */
    public function isOpenAt(\DateTimeInterface $now): bool
    {
        if (! in_array($this->status, [self::STATUS_SCHEDULED, self::STATUS_PUBLISHED], true)) {
            return false;
        }
        if ($this->starts_at && $now < $this->starts_at) {
            return false;
        }
        if ($this->ends_at && $now >= $this->ends_at) {
            return false;
        }

        return true;
    }

    /**
     * The student-facing state used for grouping on the Exams page. Presentation
     * only — QuizAttemptService remains authoritative for actually starting one.
     */
    public function officialState(\DateTimeInterface $now): string
    {
        if ($this->status === self::STATUS_DRAFT) {
            return self::STATE_DRAFT;
        }
        if ($this->status === self::STATUS_ARCHIVED) {
            return self::STATE_ARCHIVED;
        }
        if ($this->starts_at && $now < $this->starts_at) {
            return self::STATE_UPCOMING;
        }
        if ($this->ends_at && $now >= $this->ends_at) {
            return self::STATE_CLOSED;
        }

        return self::STATE_OPEN;
    }

    /** Draft quizzes are never shown to students; every other state may appear. */
    public function isVisibleToStudents(): bool
    {
        return $this->status !== self::STATUS_DRAFT;
    }

    /**
     * The central Practice-availability rule (brief §10). Practice reveals correct
     * answers and explanations the instant an attempt is submitted, so it must NEVER be
     * openable while the official answer key is still secret. It becomes available only
     * once the key is safe to reveal:
     *
     *   - practice is enabled and the quiz is not a draft;
     *   - no official attempt may currently START (the live official window is closed,
     *     or the quiz is archived) — so opening practice cannot hand a student the key
     *     for an exam they could still sit; and
     *   - official results have been released (same gate as the answer sheet), so the
     *     key is already public to those who took it.
     *
     * A "practice-only" quiz is therefore expressed as an archived (or past-window)
     * quiz with practice_enabled — its official window is closed, so practice opens.
     */
    public function practiceAvailableAt(\DateTimeInterface $now): bool
    {
        return $this->practice_enabled
            && $this->status !== self::STATUS_DRAFT
            && ! $this->isOpenAt($now)
            && $this->resultsReleasedAt($now);
    }

    /**
     * The central per-quiz leaderboard-visibility rule (brief §19). A quiz leaderboard
     * appears only once results are released AND the admin has left it visible. The
     * controller relies on this so a direct-route request cannot see it early.
     */
    public function leaderboardVisibleAt(\DateTimeInterface $now): bool
    {
        return $this->leaderboard_visible && $this->resultsReleasedAt($now);
    }

    /**
     * Whether Practice Mode should run with a countdown. Admin opt-in per quiz; it needs
     * a duration to count. When off (the default), practice is untimed. The official
     * `ends_at` is never used here — only the quiz's own `duration_seconds`.
     */
    public function practiceTimerActive(): bool
    {
        return $this->practice_timer_enabled && $this->duration_seconds !== null && $this->duration_seconds > 0;
    }

    /**
     * True when the official window has closed but results still aren't visible —
     * an admin action item (a delayed `result_release_at` hasn't arrived yet). Never
     * true while the window is still open, since that's a different situation
     * entirely (no release decision to make yet).
     */
    public function isPendingRelease(\DateTimeInterface $now): bool
    {
        return $this->status !== self::STATUS_DRAFT
            && ! $this->isOpenAt($now)
            && ! $this->resultsReleasedAt($now);
    }

    public function resultsReleasedAt(\DateTimeInterface $now): bool
    {
        if ($this->results_released_at !== null) {
            return true;   // released early by an admin
        }

        $due = $this->resultsDueAt();

        return $due === null || $now >= $due;
    }

    /** When the results come out by themselves: the time staff set, else the exam's end (null = no wait at all). */
    public function resultsDueAt(): ?\Carbon\CarbonInterface
    {
        return $this->result_release_at ?? $this->ends_at;
    }

    /** The next moment a student's page about this exam changes by itself: it opens, it closes, its results come out. */
    public function nextChangeAt(\DateTimeInterface $now): ?\Carbon\CarbonInterface
    {
        return collect([
            ...(in_array($this->status, [self::STATUS_SCHEDULED, self::STATUS_PUBLISHED], true) ? [$this->starts_at, $this->ends_at] : []),
            $this->status !== self::STATUS_DRAFT && ! $this->resultsReleasedAt($now) ? $this->resultsDueAt() : null,
        ])->filter(fn ($at) => $at !== null && $at > $now)->min();
    }

    /** For the short countdown to its start (liveCountdown in live.js), as LiveClass::clock(). */
    public function clock(): array
    {
        return LiveClass::clockTo($this->starts_at);
    }

    /**
     * The points THIS student pays to sit the exam (owner 2026-12-25). A paid course's fee covers all of its exams, however many
     * are added later: a student enrolled in it pays none. Being on the course's list is what counts, so an approved
     * scholarship or a student staff added counts too. The one rule: the debit and the exam list both ask here.
     */
    public function pointCostFor(User $user): int
    {
        if ($this->point_cost <= 0 || $this->coveredByCourseFee() && $user->enrolledCourses()->whereKey($this->course_id)->exists()) {
            return 0;
        }

        return (int) $this->point_cost;
    }

    /** An exam of a paid course: its enrolled students need no points. */
    public function coveredByCourseFee(): bool
    {
        return $this->course !== null && ! $this->course->is_free;
    }

    /** Recompute the cached total from the questions, which remain the truth. */
    public function recalculateTotalMarks(): int
    {
        // A result-only exam (oral…) has no questions: its total is set by staff and must never be reset to 0.
        if ($this->manual_result) {
            return (int) $this->total_marks;
        }

        $total = (int) $this->questions()->where('is_active', true)->sum('marks');
        $this->forceFill(['total_marks' => $total])->save();

        return $total;
    }

    /**
     * Whether any official attempt exists. Once one does, scoring-sensitive fields
     * (questions, options, correct answers, marks, type) are locked in the builder —
     * changing them would leave stored scores stale. Corrections then go through the
     * dedicated Regrade workflow (a later phase), not casual edits.
     */
    public function hasOfficialAttempts(): bool
    {
        return $this->attempts()->where('kind', QuizAttempt::KIND_OFFICIAL)->exists();
    }

    /** Alias that reads well at call sites guarding destructive scoring changes. */
    public function scoringLocked(): bool
    {
        return $this->hasOfficialAttempts();
    }

    /** @return HasMany<QuizQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('sort_order');
    }

    /** @return HasMany<QuizAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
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
}
