<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student's request to join a course. Written only by CourseEnrollmentService. */
#[Fillable(['user_id', 'course_id', 'status', 'message', 'entered_by', 'phone', 'attendance', 'attendance_reason', 'attendance_granted', 'payment_account_id', 'payment_method', 'payment_via', 'payer_number', 'trx_id',
    'amount', 'fund_amount', 'paid_on', 'course_fee', 'scholarship', 'scholarship_percent', 'scholarship_granted', 'decided_by', 'decided_at', 'decision_note'])]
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

    /**
     * How the money was sent: an app (a Bangla QR can be paid from any of them), or CASH handed to the ustaz in person
     * (owner 2026-12-21) — then trx_id holds the number on the ustaz's paper receipt and there is no sender number.
     */
    public const PAYMENT_METHODS = ['bkash', 'nagad', 'rocket', 'upay', 'bank', 'other', 'cash'];

    public const CASH = 'cash';

    /** Methods that ask for a name (payment_via): the bank of a bank app, or a channel not in the list. */
    public const NAMED_METHODS = ['bank', 'other'];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime', 'scholarship' => 'boolean', 'paid_on' => 'date',
            'amount' => 'integer', 'fund_amount' => 'integer', 'course_fee' => 'integer', 'scholarship_percent' => 'integer', 'scholarship_granted' => 'integer',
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

    /** Online or offline as it stands: what staff allowed, else what the student asked for (null = never asked). */
    public function attendanceMode(): ?string
    {
        return $this->attendance_granted ?? $this->attendance;
    }

    /** The student asked to attend online but staff allowed offline only. */
    public function onlineRefused(): bool
    {
        return $this->attendance === 'online' && $this->attendance_granted === 'offline';
    }

    /** Paid in cash to the ustaz: trx_id is his receipt number. */
    public function isCash(): bool
    {
        return $this->payment_method === self::CASH;
    }

    /** The method as shown: "বিকাশ", or "অন্যান্য (SureCash)" when the student named a channel not in the list. */
    public function methodLabel(): string
    {
        $label = __('registration.method_'.$this->payment_method);

        return filled($this->payment_via) ? $label.' ('.$this->payment_via.')' : $label;
    }

    /** What trx_id means for this payment: the transaction id, or the cash receipt number. */
    public function refLabel(): string
    {
        return __($this->isCash() ? 'registration.receipt_no' : 'registration.trx_id');
    }

    /** The app used is the same brand as the account paid to (bKash → bKash): show one badge, not two. */
    public function sameChannel(): bool
    {
        return $this->account !== null && $this->account->kind === $this->payment_method;
    }

    /** Paid less than due (a flag for staff, never an automatic refusal). */
    /** Paid (fully or partly) by the masjid's সমাজ কল্যাণ ফান্ড — Zakat (owner 2026-12-27). */
    public function fromFund(): bool
    {
        return (int) $this->fund_amount > 0;
    }

    /** How the course fee is covered, in the words of the office form: paid | fund_full | fund_part | scholarship | waived. */
    public function feeKind(): string
    {
        $percent = $this->scholarship ? (int) ($this->scholarship_granted ?? $this->scholarship_percent ?? 100) : 0;

        return match (true) {
            $percent >= 100 => 'waived',
            $percent > 0 => 'scholarship',
            ! $this->fromFund() => 'paid',
            default => $this->fund_amount >= (int) $this->amount ? 'fund_full' : 'fund_part',
        };
    }

    /** The part of the payment that is the student's own money. */
    public function ownAmount(): ?int
    {
        return $this->amount === null ? null : max(0, (int) $this->amount - (int) $this->fund_amount);
    }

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

    /** The staff member who typed it in; null = the student registered themselves. @return BelongsTo<User, $this> */
    public function enterer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
