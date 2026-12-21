<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student's request to join a course. Written only by CourseEnrollmentService. */
#[Fillable(['user_id', 'course_id', 'status', 'message', 'phone', 'payment_account_id', 'payment_method', 'payer_number', 'trx_id',
    'amount', 'paid_on', 'course_fee', 'scholarship', 'scholarship_percent', 'scholarship_granted', 'decided_by', 'decided_at', 'decision_note'])]
class CourseEnrollmentRequest extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** A registration made while every seat was taken (owner 2026-12-20). Staff may still approve it. */
    public const WAITLISTED = 'waitlisted';

    /**
     * A scholarship was granted below 100 % (owner 2026-12-21): the student now pays the rest from the registration
     * page, then staff check that payment and approve. Holds a seat like "pending".
     */
    public const PAYMENT_DUE = 'payment_due';

    /** The app the money was sent with (a Bangla QR can be paid from any of them). */
    public const PAYMENT_METHODS = ['bkash', 'nagad', 'rocket', 'upay', 'bank', 'other'];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime', 'scholarship' => 'boolean', 'paid_on' => 'date',
            'amount' => 'integer', 'course_fee' => 'integer', 'scholarship_percent' => 'integer', 'scholarship_granted' => 'integer',
        ];
    }

    /**
     * What this registration should pay: the course fee at the time, less the scholarship GRANTED by the ustaz.
     * Null while a scholarship request is still undecided (the amount is not known yet) or there is no fee.
     */
    public function amountDue(): ?int
    {
        if (! $this->course_fee) {
            return null;
        }
        if ($this->scholarship && $this->scholarship_granted === null) {
            return null;
        }
        $percent = $this->scholarship ? (int) $this->scholarship_granted : 0;

        return (int) round($this->course_fee * (100 - min(100, $percent)) / 100);
    }

    /** The app used is the same brand as the account paid to (bKash → bKash): show one badge, not two. */
    public function sameChannel(): bool
    {
        return $this->account !== null && $this->account->kind === $this->payment_method;
    }

    /** Paid less than due (a flag for staff, never an automatic refusal). */
    public function isUnderpaid(): bool
    {
        $due = $this->amountDue();

        return $due !== null && $due > 0 && (int) $this->amount < $due;
    }

    /** Receipt number shown in mails and the ledger: MA-REG-2026-00042. */
    public function receiptNo(): string
    {
        return 'MA-REG-'.($this->created_at ?? now())->format('Y').'-'.str_pad((string) $this->getKey(), 5, '0', STR_PAD_LEFT);
    }

    /** @return BelongsTo<PaymentAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(PaymentAccount::class, 'payment_account_id');
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', self::PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /** Not decided for good yet: pending, on the waiting list, or a granted scholarship waiting for the rest of the fee. */
    public function isOpen(): bool
    {
        return in_array($this->status, [self::PENDING, self::WAITLISTED, self::PAYMENT_DUE], true);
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
