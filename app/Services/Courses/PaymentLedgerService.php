<?php

namespace App\Services\Courses;

use App\Models\CourseEnrollmentRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The payment ledger (owner 2026-12-21) — read-only, nothing stored. Every registration that carries a payment is a
 * ledger line, dated by the day the student says they paid (paid_on; the submission day if missing).
 *
 *  - "received" = APPROVED lines only: staff matched the transaction id, so only these count as money in.
 *  - "unverified" = pending / waiting-list lines: claimed, not yet checked.
 *  - rejected lines are listed apart and never counted.
 * Flags help staff catch mistakes: a transaction id used in more than one live registration, and a line that paid
 * less than was due (the course fee at registration time less the scholarship asked for).
 */
class PaymentLedgerService
{
    public const STATUSES = ['approved', 'open', 'rejected', 'all'];

    /** Where the money came from (owner 2026-12-27): the student's own, or the masjid's সমাজ কল্যাণ ফান্ড (Zakat) in whole or part. */
    public const SOURCES = ['own', 'fund'];

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable, course: ?int, account: ?int, method: ?string, source?: ?string, status: string}  $f
     */
    public function report(array $f): array
    {
        $lines = $this->base($f)->get();

        $approved = $lines->where('status', CourseEnrollmentRequest::APPROVED);
        $open = $lines->filter(fn ($r) => $r->isOpen() && filled($r->trx_id));
        $paidApproved = $approved->filter(fn ($r) => filled($r->trx_id));

        $sum = fn (Collection $rows) => (int) $rows->sum(fn ($r) => (int) $r->amount);
        $group = fn (Collection $rows, callable $key, callable $label) => $rows->groupBy($key)->map(fn ($g) => [
            'label' => $label($g->first()), 'amount' => $sum($g), 'count' => $g->count(),
        ])->sortByDesc('amount')->values();

        return [
            'received' => $sum($paidApproved),
            'received_count' => $paidApproved->count(),
            'unverified' => $sum($open),
            'unverified_count' => $open->count(),
            'scholarships' => $approved->where('scholarship', true)->count(),
            'waived' => (int) $approved->where('scholarship', true)->sum(fn ($r) => max(0, (int) $r->course_fee - (int) $r->amountDue())),
            'underpaid' => $paidApproved->filter(fn ($r) => $r->isUnderpaid())->count(),
            'rejected_count' => $lines->where('status', CourseEnrollmentRequest::REJECTED)->filter(fn ($r) => filled($r->trx_id))->count(),
            'series' => $this->series($paidApproved, $f['from'], $f['to']),
            'by_course' => $group($paidApproved, fn ($r) => $r->course_id, fn ($r) => $r->course?->title ?? '—'),
            // Cash / offline goes to the ustaz in person: its own line, not "no channel".
            'by_account' => $group($paidApproved, fn ($r) => $r->isCash() ? 'cash' : ($r->payment_account_id ?? 0),
                fn ($r) => $r->isCash() ? __('registration.method_cash') : ($r->account?->label ?? __('payments.no_account'))),
            'by_method' => $group($paidApproved, fn ($r) => $r->payment_method ?? '-', fn ($r) => $r->payment_method),
        ];
    }

    /** The ledger lines for the table / CSV, newest payment first, filtered by status too. */
    public function lines(array $f): Builder
    {
        return $this->base($f)
            ->when($f['status'] === 'approved', fn ($q) => $q->where('status', CourseEnrollmentRequest::APPROVED))
            ->when($f['status'] === 'open', fn ($q) => $q->whereIn('status', [CourseEnrollmentRequest::PENDING, CourseEnrollmentRequest::WAITLISTED, CourseEnrollmentRequest::PAYMENT_DUE]))
            ->when($f['status'] === 'rejected', fn ($q) => $q->where('status', CourseEnrollmentRequest::REJECTED))
            ->orderByDesc('ledger_day')->orderByDesc('id');
    }

    /** Transaction ids that appear in more than one live (not rejected) registration — flipped for isset(). */
    public function duplicateTrx(): Collection
    {
        return CourseEnrollmentRequest::query()->whereNotNull('trx_id')->where('status', '!=', CourseEnrollmentRequest::REJECTED)
            ->select('trx_id')->groupBy('trx_id')->havingRaw('COUNT(*) > 1')->pluck('trx_id')->flip();
    }

    /** Lines with a payment or a scholarship, in the period, narrowed by course / account / app. */
    private function base(array $f): Builder
    {
        return CourseEnrollmentRequest::query()
            ->select('course_enrollment_requests.*')
            ->selectRaw('COALESCE(paid_on, DATE(created_at)) as ledger_day')
            ->where(fn ($q) => $q->whereNotNull('trx_id')->orWhere('scholarship', true))
            ->whereRaw('COALESCE(paid_on, DATE(created_at)) BETWEEN ? AND ?', [$f['from']->toDateString(), $f['to']->toDateString()])
            ->when($f['course'], fn ($q, $id) => $q->where('course_id', $id))
            ->when($f['account'], fn ($q, $id) => $q->where('payment_account_id', $id))
            ->when($f['method'], fn ($q, $m) => $q->where('payment_method', $m))
            ->when(($f['source'] ?? null) === 'fund', fn ($q) => $q->where('fund_amount', '>', 0))
            ->when(($f['source'] ?? null) === 'own', fn ($q) => $q->where(fn ($w) => $w->whereNull('fund_amount')->orWhere('fund_amount', 0)))
            ->with(['student:id,name,name_en,roll,gender', 'course:id,title,slug', 'account', 'decider:id,name,name_en']);
    }

    /**
     * Money received per day (periods up to 62 days) or per month, every bucket present (zeros included).
     *
     * @return list<array{date: CarbonImmutable, amount: int, count: int, monthly: bool}>
     */
    private function series(Collection $rows, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $monthly = $from->diffInDays($to) > 62;
        $key = fn (CarbonImmutable $d) => $monthly ? $d->format('Y-m') : $d->format('Y-m-d');
        $byKey = $rows->groupBy(fn ($r) => $key(CarbonImmutable::parse($r->ledger_day)));

        $out = [];
        for ($d = $monthly ? $from->startOfMonth() : $from; $d->lte($to); $d = $monthly ? $d->addMonth() : $d->addDay()) {
            $g = $byKey->get($key($d), collect());
            $out[] = ['date' => $d, 'amount' => (int) $g->sum(fn ($r) => (int) $r->amount), 'count' => $g->count(), 'monthly' => $monthly];
        }

        return $out;
    }
}
