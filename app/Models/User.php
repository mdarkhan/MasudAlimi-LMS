<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * points_balance is a cached mirror of the ledger and must only ever be written
 * by PointService, inside the same transaction as the point_transactions row.
 */
#[Fillable([
    'roll', 'name', 'name_en', 'guardian_name', 'guardian_name_en', 'gender', 'email', 'phone', 'password',
    'status', 'force_password_change', 'is_legacy_import', 'legacy_import_batch_id',
    'legacy_source_key', 'locale',
])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const STATUS_ACTIVE = 'active';

    /** Gender (owner 2026-12-21): asked at sign-up; a women-only course and seats per gender use it. */
    public const GENDER_FEMALE = 'female';

    public const GENDER_MALE = 'male';

    public const GENDERS = [self::GENDER_FEMALE, self::GENDER_MALE];

    /**
     * Where a password-reset code goes (owner 2026-12-21): the account's email when it is a real address; for staff
     * whose users.email is a login name (no "@"), the verified recovery_email they set on their account page.
     */
    public function resetAddress(): ?string
    {
        if (str_contains((string) $this->email, '@')) {
            return mb_strtolower((string) $this->email);
        }

        return filled($this->recovery_email) ? mb_strtolower((string) $this->recovery_email) : null;
    }

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_ARCHIVED = 'archived';

    /** Every course is open (admin-created, imported and all accounts that existed before self sign-up). */
    public const ACCESS_OPEN = 'open';

    /** Only courses staff approved an enrolment request for (self sign-ups). Practice stays open. */
    public const ACCESS_ENROLLMENT = 'enrollment';

    public const SIGNUP_EMAIL = 'email';

    public const SIGNUP_GOOGLE = 'google';

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'force_password_change' => 'boolean',
            'notify_by_email' => 'boolean',
            'is_legacy_import' => 'boolean',
            'points_balance' => 'integer',
        ];
    }

    /**
     * Roll numbers are compared in Latin digits: the legacy site matched
     * parseBanglaNumber(input) against parseBanglaNumber(stored), so a student who
     * has always typed "২৫" must still match the stored "25".
     */
    public static function normaliseRoll(?string $roll): ?string
    {
        if ($roll === null) {
            return null;
        }

        $roll = \Normalizer::normalize(trim($roll), \Normalizer::FORM_C) ?: trim($roll);

        return strtr($roll, [
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
            '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
        ]);
    }

    /**
     * The person's name for the CURRENT interface language: the English name in the English UI
     * when one is on file, otherwise the Bengali name (which every account has).
     */
    public function getDisplayNameAttribute(): string
    {
        return self::localisedName($this->name, $this->name_en);
    }

    /** Guardian (father / husband) name for the current interface language, or null. */
    public function getGuardianDisplayNameAttribute(): ?string
    {
        $name = self::localisedName((string) $this->guardian_name, $this->guardian_name_en);

        return $name !== '' ? $name : null;
    }

    /** Shared rule for places that only have the raw columns (e.g. leaderboard query rows). */
    public static function localisedName(?string $bn, ?string $en): string
    {
        if (app()->getLocale() === 'en' && filled($en)) {
            return trim((string) $en);
        }

        return (string) ($bn ?: $en);
    }

    /** Whether this student may open the lessons and official exams of the given course. */
    public function canAccessCourse(?int $courseId): bool
    {
        if ($courseId === null) {
            return true;
        }

        // Self sign-ups need enrolment for every course; everyone needs it for a course that uses registration.
        if ($this->course_access !== self::ACCESS_ENROLLMENT && ! in_array($courseId, Course::gatedIds(), true)) {
            return true;
        }

        return $this->enrolledCourses()->whereKey($courseId)->exists();
    }

    /**
     * Students who may take this course — canAccessCourse() as a query, for telling a course's students something.
     *
     * @param  Builder<User>  $query
     */
    public function scopeMayTakeCourse(Builder $query, int $courseId): void
    {
        $query->where(fn (Builder $w) => $w
            ->when(! in_array($courseId, Course::gatedIds(), true),
                fn (Builder $open) => $open->where('course_access', '!=', self::ACCESS_ENROLLMENT),
                fn (Builder $none) => $none->whereRaw('0 = 1'))
            ->orWhereHas('enrolledCourses', fn ($c) => $c->whereKey($courseId)));
    }

    /** Ids of the courses this student may open, or null when every course is open. @return list<int>|null */
    public function accessibleCourseIds(): ?array
    {
        $enrolled = fn () => $this->enrolledCourses()->pluck('courses.id')->map(fn ($id) => (int) $id)->all();

        if ($this->course_access === self::ACCESS_ENROLLMENT) {
            return $enrolled();
        }

        $gated = Course::gatedIds();
        if ($gated === []) {
            return null;
        }

        $blocked = array_diff($gated, $enrolled());

        return Course::query()->whereNotIn('id', $blocked)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * The password rule for THIS account. Staff/admin accounts guard the whole CRUD surface
     * and the answer key, so they need more than a student's 6-character minimum; students
     * keep the lower bar deliberately (young, roll-based, simple to memorise). The one
     * place this is decided — every "set my own password" screen uses it.
     */
    public function passwordRule(): Password
    {
        return $this->isAdmin()
            ? Password::min(10)->letters()->numbers()
            : Password::min(6);
    }

    /**
     * Invalidate any "remember me" cookie the browser is holding. A suspend, an
     * admin-issued password reset, or a self password change must all close this
     * door — the DB `sessions` row those call sites already delete only covers an
     * active session, not a remember cookie sitting on a signed-out browser.
     */
    public function rotateRememberToken(): void
    {
        $this->forceFill(['remember_token' => Str::random(60)])->save();
    }

    /** Users holding the student role — the population the admin student area manages. */
    public function scopeStudents(Builder $query): void
    {
        $query->whereHas('roles', fn ($r) => $r->where('name', Role::STUDENT));
    }

    /** Numeric roll order (1, 2, 10, 100) — `roll` is a string column, so a plain ORDER BY gives 1, 10, 100, 2. */
    public function scopeOrderByRoll(Builder $query): void
    {
        $query->orderByRaw('CAST(roll AS UNSIGNED)')->orderBy('roll');
    }

    /** Users holding any non-student role — the population the Staff admin area manages. */
    public function scopeStaff(Builder $query): void
    {
        $query->whereHas('roles', fn ($r) => $r->where('name', '!=', Role::STUDENT));
    }

    public function isStudent(): bool
    {
        return $this->hasRole(Role::STUDENT);
    }

    public function assignRole(string $name): void
    {
        $role = Role::query()->where('name', $name)->firstOrFail();
        $this->roles()->syncWithoutDetaching([$role->getKey()]);
        $this->unsetRelation('roles');
    }

    public function hasRole(string $name): bool
    {
        return $this->roles->contains('name', $name);
    }

    public function hasAnyRole(string ...$names): bool
    {
        return $this->roles->whereIn('name', $names)->isNotEmpty();
    }

    public function isAdmin(): bool
    {
        return $this->hasAnyRole(...Role::STAFF);
    }

    /** May this person change that staff account? Everyone their own; a super admin's or the ustaz's only a super admin. */
    public function mayManageStaff(self $staff): bool
    {
        return $this->hasRole(Role::SUPER_ADMIN) || $staff->is($this)
            || ($this->hasPermission('staff.manage') && ! $staff->hasAnyRole(...Role::GUARDED));
    }

    /** The caption of the admin area and the account page. */
    public function staffTitle(): string
    {
        return __('nav.context_'.match (true) {
            $this->hasRole(Role::SUPER_ADMIN) => 'super_admin',
            $this->hasRole(Role::USTAZ) => 'ustaz',
            default => 'admin',
        });
    }

    /** How a staff member is named beside something they did: the super admin by the role, everyone else by name. */
    public function staffName(): string
    {
        return $this->hasRole(Role::SUPER_ADMIN) ? __('nav.context_super_admin') : $this->display_name;
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->hasRole(Role::SUPER_ADMIN)) {
            return true;
        }

        return $this->roles->loadMissing('permissions')
            ->pluck('permissions')->flatten()
            ->contains('name', $permission);
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    /** @return HasMany<PointTransaction, $this> */
    public function pointTransactions(): HasMany
    {
        return $this->hasMany(PointTransaction::class);
    }

    /** @return HasMany<QuizAttempt, $this> */
    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    /** @return HasMany<RewardGrant, $this> */
    public function rewardGrants(): HasMany
    {
        return $this->hasMany(RewardGrant::class);
    }

    /** Courses this student is enrolled in (course_user). @return BelongsToMany<Course, $this> */
    public function enrolledCourses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class)->withPivot('enrolled_at');
    }
}
