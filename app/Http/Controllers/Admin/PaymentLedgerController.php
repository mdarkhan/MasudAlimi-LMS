<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\PaymentAccount;
use App\Services\Courses\PaymentLedgerService;
use App\Support\DateRange;
use App\Support\PerPage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Payment ledger (owner 2026-12-21, perm:courses.manage): course-fee payments by period, course, account and app —
 * totals, a chart, breakdowns, every line with its transaction id, and a CSV. Read-only (PaymentLedgerService).
 */
class PaymentLedgerController extends Controller
{
    public function __construct(private readonly PaymentLedgerService $ledger) {}

    public function index(Request $request): View
    {
        $f = $this->filters($request);

        return view('admin.payments.index', [
            'f' => $f,
            'report' => $this->ledger->report($f),
            'rows' => $this->ledger->lines($f)->paginate(PerPage::resolve($request))->withQueryString(),
            'dupTrx' => $this->ledger->duplicateTrx(),
            'courses' => Course::query()->whereIn('id', CourseEnrollmentRequest::query()->select('course_id'))->orderBy('sort_order')->get(['id', 'title']),
            'accounts' => PaymentAccount::query()->ordered()->get(['id', 'label', 'kind']),
            'today' => CarbonImmutable::now()->startOfDay(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $f = $this->filters($request);
        $rows = $this->ledger->lines($f)->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['receipt_no', 'paid_on', 'submitted_at', 'roll', 'name', 'course', 'account', 'method', 'payment_via', 'payer_number',
                'trx_id', 'amount', 'fund_amount', 'own_amount', 'due', 'course_fee', 'scholarship_percent', 'status', 'verified_by', 'verified_at']);
            foreach ($rows as $r) {
                fputcsv($out, array_map('csv_safe', [
                    $r->receiptNo(), $r->ledger_day, $r->created_at?->format('Y-m-d H:i'), $r->student?->roll, $r->student?->name,
                    $r->course?->title, $r->account?->label, $r->payment_method, $r->payment_via, $r->payer_number, $r->trx_id, $r->amount,
                    $r->fund_amount, $r->ownAmount(), $r->amountDue(), $r->course_fee, $r->scholarship ? ($r->scholarship_percent ?? 100) : '', $r->status,
                    $r->decider?->name, $r->decided_at?->format('Y-m-d H:i'),
                ]));
            }
            fclose($out);
        }, 'payments-'.$f['from']->format('Ymd').'-'.$f['to']->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{from: CarbonImmutable, to: CarbonImmutable, preset: ?string, course: ?int, account: ?int, method: ?string, source: ?string, status: string} */
    private function filters(Request $request): array
    {
        $first = CourseEnrollmentRequest::query()->min('created_at');
        [$from, $to, $preset] = DateRange::fromRequest($request, $first ? CarbonImmutable::parse($first) : null, 'all');

        return [
            'from' => $from,
            'to' => $to,
            'preset' => $preset,
            'course' => $request->integer('course') ?: null,
            'account' => $request->integer('account') ?: null,
            'method' => in_array($request->query('method'), CourseEnrollmentRequest::PAYMENT_METHODS, true) ? $request->query('method') : null,
            'source' => in_array($request->query('source'), PaymentLedgerService::SOURCES, true) ? $request->query('source') : null,
            'status' => in_array($request->query('status'), PaymentLedgerService::STATUSES, true) ? $request->query('status') : 'approved',
        ];
    }
}
