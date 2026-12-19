<?php

namespace App\Models;

use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

#[Fillable(['slug', 'title', 'description', 'sort_order', 'is_published', 'free_lessons', 'cover_path', 'topper_rewards',
    'registration', 'class_starts_on', 'class_schedule', 'class_mode', 'fee', 'seats', 'registration_closes_at', 'eligibility',
    'payment_info', 'details', 'group_link'])]
class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'sort_order' => 'integer',
            'free_lessons' => 'integer',
            'topper_rewards' => 'array',
            'class_starts_on' => 'date',
            'registration_closes_at' => 'datetime',
            'fee' => 'integer',
            'seats' => 'integer',
        ];
    }

    /** Registration (owner 2026-12-20): none = an ordinary course; open = taking registrations; closed = not any more. */
    public const REGISTRATION_NONE = 'none';

    public const REGISTRATION_OPEN = 'open';

    public const REGISTRATION_CLOSED = 'closed';

    public const REGISTRATIONS = [self::REGISTRATION_NONE, self::REGISTRATION_OPEN, self::REGISTRATION_CLOSED];

    /**
     * A course that uses registration is open only to the students enrolled in it — every student, not only
     * self sign-ups (User::canAccessCourse). Staying "closed" keeps it that way after registration ends.
     */
    public function requiresEnrollment(): bool
    {
        return ($this->registration ?? self::REGISTRATION_NONE) !== self::REGISTRATION_NONE;
    }

    /** Ids of every course that uses registration (see requiresEnrollment). @return list<int> */
    public static function gatedIds(): array
    {
        return static::query()->where('registration', '!=', self::REGISTRATION_NONE)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Taking registrations right now: published, switched to open and before the deadline (server clock). */
    public function registrationOpenAt(?\Carbon\CarbonInterface $now = null): bool
    {
        $now ??= now();

        return $this->is_published
            && $this->registration === self::REGISTRATION_OPEN
            && ($this->registration_closes_at === null || $now->lte($this->registration_closes_at));
    }

    /** Seats in use: enrolled students + registrations waiting for a decision (not the waiting list). */
    public function seatsTaken(): int
    {
        return $this->students()->count()
            + CourseEnrollmentRequest::query()->where('course_id', $this->getKey())
                ->where('status', CourseEnrollmentRequest::PENDING)
                ->whereNotIn('user_id', $this->students()->select('users.id'))
                ->count();
    }

    /** Free seats, or null when the course has no seat limit. */
    public function seatsLeft(): ?int
    {
        return $this->seats ? max(0, $this->seats - $this->seatsTaken()) : null;
    }

    /** True when the fee must be paid (a fee is set). */
    public function hasFee(): bool
    {
        return (int) $this->fee > 0;
    }

    /** The registration details text as paragraphs + a numbered list (App\Support\PointList). */
    public function detailBlocks(): array
    {
        return \App\Support\PointList::parse($this->details);
    }

    /** Highest number of free classes staff may set (the admin form's limit). */
    public const MAX_FREE_LESSONS = 50;

    /** Icon per course (book / document / microphone / group), keyed by slug — the stable identifier. */
    public function icon(): string
    {
        return ['seerat' => 'courses', 'tafsir' => 'document', 'jummah' => 'microphone', 'halakah' => 'group'][$this->slug] ?? 'courses';
    }

    /**
     * Background image of the homepage card and the public course page: the staff upload, else the site's own
     * drawing for this course (public/images/courses/{slug}.webp, from scripts/course-covers.py), else null.
     */
    public function coverUrl(): ?string
    {
        if ($this->cover_path) {
            return Storage::disk(config('filesystems.uploads_disk'))->url($this->cover_path);
        }

        return is_file(public_path("images/courses/{$this->slug}.webp")) ? asset("images/courses/{$this->slug}.webp") : null;
    }

    /**
     * The course's published classes in display order: (sort_order, id) — the order the
     * student list, the admin builder and previous/next navigation use.
     *
     * @return Collection<int, Lesson>
     */
    public function publishedLessons(): Collection
    {
        return Lesson::query()
            ->where('course_id', $this->getKey())
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * The ONE rule for the public preview: the first `free_lessons` published classes of a
     * published course are open to anyone (guests included); every later class needs an account.
     *
     * @return Collection<int, int>
     */
    public function freeLessonIds(): Collection
    {
        if (! $this->is_published || $this->free_lessons < 1) {
            return collect();
        }

        return Lesson::query()
            ->where('course_id', $this->getKey())
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit($this->free_lessons)
            ->pluck('id');
    }

    /** @return HasMany<Lesson, $this> */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('sort_order');
    }

    /**
     * Students enrolled in this course (course_user). Used to address a course's students —
     * e.g. a feedback form — never to gate lessons or exams.
     *
     * @return BelongsToMany<User, $this>
     */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('enrolled_at');
    }

    /** @return HasMany<Quiz, $this> */
    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class);
    }

    /** @return HasMany<CourseCompletion, $this> */
    public function completions(): HasMany
    {
        return $this->hasMany(CourseCompletion::class);
    }

    /**
     * The configured position → points rewards, cleaned and sorted by position. Each row
     * is { position:int, points:int } with position ≥ 1 and points ≥ 1.
     *
     * @return array<int, array{position:int, points:int}>
     */
    public function topperRewardRows(): array
    {
        return collect($this->topper_rewards ?? [])
            ->map(fn ($r) => ['position' => (int) ($r['position'] ?? 0), 'points' => (int) ($r['points'] ?? 0)])
            ->filter(fn ($r) => $r['position'] >= 1 && $r['points'] >= 1)
            ->unique('position')
            ->sortBy('position')
            ->values()
            ->all();
    }
}
