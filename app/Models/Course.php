<?php

namespace App\Models;

use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Fillable(['slug', 'title', 'description', 'sort_order', 'is_published', 'is_free', 'auto_certificate', 'certificate_lessons', 'free_lessons', 'cover_path', 'topper_rewards',
    'registration', 'class_starts_on', 'class_ends_on', 'class_schedule', 'class_mode', 'attendance_choice', 'online_needs_reason', 'fee', 'regular_fee', 'seats', 'seats_female', 'seats_male',
    'registration_closes_at', 'eligibility', 'audience_female', 'audience_male', 'audience_children', 'payment_info',
    'payment_account_ids', 'details', 'group_link'])]
class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'is_free' => 'boolean',
            'auto_certificate' => 'boolean',
            'certificate_lessons' => 'integer',
            'attendance_choice' => 'boolean',
            'online_needs_reason' => 'boolean',
            'sort_order' => 'integer',
            'free_lessons' => 'integer',
            'topper_rewards' => 'array',
            'class_starts_on' => 'date',
            'class_ends_on' => 'date',
            'registration_closes_at' => 'datetime',
            'fee' => 'integer',
            'regular_fee' => 'integer',
            'seats' => 'integer',
            'seats_female' => 'integer',
            'seats_male' => 'integer',
            'audience_female' => 'boolean',
            'audience_male' => 'boolean',
            'audience_children' => 'boolean',
            'payment_account_ids' => 'array',
            'presence_on' => 'boolean',
            'presence_public' => 'boolean',
            'presence_percent' => 'integer',
            'presence_hours' => 'integer',
            'presence_live_call' => 'boolean',
            'presence_from' => 'date',
        ];
    }

    /**
     * A free course (owner 2026-12-22) never takes registrations or a fee: students join and leave it themselves
     * with one click. Kept true here so no form or script can store a free course that also asks for a registration.
     */
    protected static function booted(): void
    {
        // হাজিরা is on from the start (owner 2027-01-02); staff may switch it off.
        static::creating(function (self $course) {
            $course->presence_on ??= true;
            if ($course->presence_on) {
                $course->presence_from ??= today();
            }
        });
        static::saving(function (self $course) {
            if ($course->is_free) {
                $course->registration = self::REGISTRATION_NONE;
                $course->fee = null;
            }
            // A regular fee is kept only while it is an offer: higher than the fee actually charged.
            if ((int) $course->fee <= 0 || (int) $course->regular_fee <= (int) $course->fee) {
                $course->regular_fee = null;
            }
        });
    }

    /** How a student attends: in person or online. */
    public const ATTENDANCES = ['offline', 'online'];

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

    /**
     * The one gender a course is limited to (owner 2026-12-21): "female" when only women are ticked, "male" when
     * only men are, otherwise null (both, neither, or children only = anyone).
     */
    public function onlyGender(): ?string
    {
        return match (true) {
            $this->audience_female && ! $this->audience_male => User::GENDER_FEMALE,
            $this->audience_male && ! $this->audience_female => User::GENDER_MALE,
            default => null,
        };
    }

    /** Seats are counted separately for women and men (a count was set for at least one of them). */
    public function hasGenderSeats(): bool
    {
        return $this->seats_female !== null || $this->seats_male !== null;
    }

    /** A registration must know the person's gender: a one-gender course, or seats counted per gender. */
    public function needsGender(): bool
    {
        return $this->onlyGender() !== null || $this->hasGenderSeats();
    }

    /** May a person of this gender register? (Unknown gender is asked for on the form, so it is not refused here.) */
    public function allowsGender(?string $gender): bool
    {
        return $this->onlyGender() === null || $gender === null || $gender === $this->onlyGender();
    }

    /** The seat limit that applies to a person of this gender, or null for no limit. */
    public function seatLimitFor(?string $gender): ?int
    {
        if ($this->hasGenderSeats()) {
            return match ($gender) {
                User::GENDER_FEMALE => $this->seats_female,
                User::GENDER_MALE => $this->seats_male,
                default => null,
            };
        }

        return $this->seats ?: null;
    }

    /**
     * Seats in use: enrolled students + registrations waiting for a decision or for the rest of the fee (not the waiting list). With seats per
     * gender, only people of that gender are counted.
     */
    public function seatsTaken(?string $gender = null): int
    {
        $byGender = $this->hasGenderSeats() && $gender !== null;

        return $this->students()->when($byGender, fn ($q) => $q->where('users.gender', $gender))->count()
            + CourseEnrollmentRequest::query()->where('course_id', $this->getKey())
                ->whereIn('status', [CourseEnrollmentRequest::PENDING, CourseEnrollmentRequest::PAYMENT_DUE])
                ->whereNotIn('user_id', $this->students()->select('users.id'))
                ->when($byGender, fn ($q) => $q->whereIn('user_id', User::query()->select('id')->where('gender', $gender)))
                ->count();
    }

    /**
     * Free seats for a person of this gender, or null when there is no limit for them. Without a gender, a course
     * with seats per gender answers for the whole course (sum of both limits) — only used for overviews.
     */
    public function seatsLeft(?string $gender = null): ?int
    {
        if ($this->hasGenderSeats() && $gender === null) {
            $rows = $this->seatRows();

            return $rows === [] ? null : array_sum(array_column($rows, 'left'));
        }
        $limit = $this->seatLimitFor($gender);

        return $limit ? max(0, $limit - $this->seatsTaken($gender)) : null;
    }

    /**
     * Seat lines for display: one per gender with a limit when seats are counted per gender, else one line for the
     * whole course. Men first (owner). Each row: key (all|male|female), total, left.
     *
     * @return list<array{key: string, total: int, left: int}>
     */
    public function seatRows(): array
    {
        if (! $this->hasGenderSeats()) {
            return $this->seats ? [['key' => 'all', 'total' => $this->seats, 'left' => (int) $this->seatsLeft()]] : [];
        }

        $rows = [];
        foreach ([User::GENDER_MALE => $this->seats_male, User::GENDER_FEMALE => $this->seats_female] as $gender => $total) {
            if ($total) {
                $rows[] = ['key' => $gender, 'total' => $total, 'left' => max(0, $total - $this->seatsTaken($gender))];
            }
        }

        return $rows;
    }

    /**
     * Who may take part, for display: "শুধু মহিলা", "নারী ও পুরুষ উভয়", "+ শিশু-কিশোর", then the free text.
     */
    public function audienceLabel(): string
    {
        $parts = [];
        if ($this->audience_female && $this->audience_male) {
            $parts[] = __('registration.audience_both');
        } elseif ($this->audience_female) {
            $parts[] = __('registration.audience_female_only');
        } elseif ($this->audience_male) {
            $parts[] = __('registration.audience_male_only');
        }
        if ($this->audience_children) {
            $parts[] = __('registration.audience_children');
        }
        $text = implode(', ', $parts);
        if (filled($this->eligibility)) {
            $text = $text === '' ? $this->eligibility : $text.' · '.$this->eligibility;
        }

        // Nothing ticked and nothing written = everyone may register, so say so.
        return $text === '' ? __('registration.audience_both') : $text;
    }

    /**
     * The avatars beside that text, men first. None when only a free text says who may take part.
     *
     * @return list<string>
     */
    public function audienceGenders(): array
    {
        $ticked = array_keys(array_filter([User::GENDER_MALE => $this->audience_male, User::GENDER_FEMALE => $this->audience_female]));

        return $ticked !== [] || $this->audience_children || filled($this->eligibility) ? $ticked : [User::GENDER_MALE, User::GENDER_FEMALE];
    }

    /**
     * The payment accounts shown on this course's registration form: the ones staff picked for it (still active), or
     * every active account when none were picked.
     *
     * @return Collection<int, PaymentAccount>
     */
    public function paymentAccounts(): Collection
    {
        $ids = array_map('intval', (array) ($this->payment_account_ids ?? []));

        return PaymentAccount::query()->active()->when($ids !== [], fn ($q) => $q->whereIn('id', $ids))->ordered()->get();
    }

    /**
     * The whole percent taken off the regular fee, or null when there is no offer (owner 2027-01-01). Display only:
     * `fee` stays the one amount that is asked for, recorded and counted.
     */
    public function discountPercent(): ?int
    {
        $fee = (int) $this->fee;
        $regular = (int) $this->regular_fee;

        return $fee > 0 && $regular > $fee ? max(1, (int) round(($regular - $fee) * 100 / $regular)) : null;
    }

    /** True when the fee must be paid (a fee is set). */
    public function hasFee(): bool
    {
        return (int) $this->fee > 0;
    }

    /**
     * The registration details as safe HTML (owner 2026-12-21: written in the rich editor — bold, italic, underline,
     * lists). Text saved before the editor (plain lines, "১. …") is turned into paragraphs + a numbered list.
     */
    public function detailsHtml(): string
    {
        return \App\Support\PointList::looksLikeHtml((string) $this->details)
            ? \App\Support\RichText::toHtml($this->details)
            : \App\Support\PointList::toHtml($this->details);
    }

    /** Highest number of free classes staff may set (the admin form's limit). */
    public const MAX_FREE_LESSONS = 50;

    /** Icon per course (book / document / microphone / group), keyed by slug — the stable identifier. */
    public function icon(): string
    {
        return ['seerat' => 'courses', 'tafsir' => 'document', 'jummah' => 'microphone', 'halakah' => 'group'][$this->slug] ?? 'courses';
    }

    /**
     * The line under the course name on its page: the first 20 words (owner 2026-12-23), ended at the last full
     * sentence inside them when there is one (closing quotes and a [source] stay with it), so it does not stop in
     * the middle of a thought.
     */
    public function heroIntro(): string
    {
        $text = trim((string) $this->description);
        $intro = Str::words($text, 20, '…');
        if ($intro !== $text && preg_match('/^.*[।?!]["”’»)]*(?:\s*\[[^\]]*\])?(?=\s|…)/us', $intro, $m) && count(preg_split('/\s+/u', trim($m[0]))) >= 4) {
            return trim($m[0]);
        }

        return $intro;
    }

    /**
     * Meta description: what staff wrote, or — while nothing (or only a word or two) is written — the plain facts of
     * the course, so a search result never shows an empty line.
     */
    public function seoDescription(): string
    {
        $written = \App\Support\StructuredData::plain((string) $this->description);
        if (mb_strlen($written) >= 50) {
            return $written;
        }
        $lessons = $this->publishedLessons()->count();
        $free = $this->freeLessonIds()->count();

        return trim(implode(' ', array_filter([
            __('public.course_seo', ['title' => $this->title]),
            $written,
            $lessons > 0 ? __('public.course_seo_classes', ['n' => bn($lessons)]) : null,
            // A course that takes registrations: when it starts, on which days and the fee, as staff entered them.
            $this->requiresEnrollment() && $this->class_starts_on ? __('public.course_seo_starts', ['date' => date_label($this->class_starts_on)]) : null,
            $this->requiresEnrollment() && filled($this->class_schedule) ? __('public.course_seo_schedule', ['days' => $this->class_schedule]) : null,
            $this->requiresEnrollment() && $this->hasFee() ? __('public.course_seo_fee', ['amount' => __('registration.fee_amount', ['amount' => bn(number_format($this->fee))])]) : null,
            match (true) {
                (bool) $this->is_free => __('public.course_seo_free'),
                $free > 0 => __('public.course_seo_open', ['n' => bn($free)]),
                default => null,
            },
        ])));
    }

    /** Page title for search results: "সীরাত" alone says little, so a title without the word gets it. */
    public function seoTitle(): string
    {
        return preg_match('/কোর্স|course/iu', $this->title) ? $this->title : __('public.course_seo_title', ['title' => $this->title]);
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
    /** Does a student with this mode (course_user.attendance, null = not asked) come to the room? Then staff mark them there. */
    public function attendsOffline(?string $attendance): bool
    {
        $mode = mb_strtolower((string) $this->class_mode);

        return $attendance === 'offline' || ($attendance === null
            && (str_contains($mode, 'অফলাইন') || str_contains($mode, 'offline'))
            && ! str_contains($mode, 'অনলাইন') && ! str_contains($mode, 'online'));
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('enrolled_at', 'attendance');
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

    /**
     * The one order of courses in every list and picker (owner 2027-01-02): paid first, then free, each in the order set on the
     * courses page.
     */
    public function scopeInOrder(Builder $query): Builder
    {
        return $query->orderBy('courses.is_free')->orderBy('courses.sort_order')->orderBy('courses.id');
    }

    /** The same order for courses already loaded: sortBy(fn ($c) => $c->place()). */
    public function place(): string
    {
        return sprintf('%d-%08d-%08d', (int) $this->is_free, (int) $this->sort_order, (int) $this->id);
    }
}
