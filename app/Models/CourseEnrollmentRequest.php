<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student's request to join a course. Written only by CourseEnrollmentService. */
#[Fillable(['user_id', 'course_id', 'status', 'message', 'phone', 'payment_method', 'payer_number', 'trx_id', 'scholarship',
    'decided_by', 'decided_at', 'decision_note'])]
class CourseEnrollmentRequest extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** A registration made while every seat was taken (owner 2026-12-20). Staff may still approve it. */
    public const WAITLISTED = 'waitlisted';

    public const PAYMENT_METHODS = ['bkash', 'nagad', 'rocket', 'other'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'scholarship' => 'boolean'];
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', self::PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /** Still waiting for staff: pending or on the waiting list. */
    public function isOpen(): bool
    {
        return in_array($this->status, [self::PENDING, self::WAITLISTED], true);
    }

    /** @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
