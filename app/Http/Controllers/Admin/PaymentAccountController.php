<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PaymentAccountRequest;
use App\Models\CourseEnrollmentRequest;
use App\Models\PaymentAccount;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Payment setup (owner 2026-12-21, super admin only — routes in the role:super_admin group): the accounts a course
 * fee may be paid to — a Bangla QR merchant (name, merchant ID, terminal ID, QR image), a bKash/Nagad/Rocket number,
 * a bank account. A course shows the ones picked on its form, or all active ones. An account already used by a
 * registration is switched off, never deleted, so the ledger keeps saying where each payment went.
 */
class PaymentAccountController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        $accounts = PaymentAccount::query()->ordered()->get();
        $used = CourseEnrollmentRequest::query()->whereNotNull('payment_account_id')
            ->selectRaw('payment_account_id, COUNT(*) as n')->groupBy('payment_account_id')->pluck('n', 'payment_account_id');

        return view('admin.payment-accounts.index', compact('accounts', 'used'));
    }

    public function store(PaymentAccountRequest $request): RedirectResponse
    {
        $account = PaymentAccount::query()->create($request->accountData() + [
            'qr_path' => $request->file('qr')?->store('payments', config('filesystems.uploads_disk')),
        ]);
        $this->audit->log('payment_account.created', $account, null, $this->snapshot($account), $request->user());

        return redirect()->route('admin.payment-accounts.index')->with('success', __('payments.saved'));
    }

    public function update(PaymentAccountRequest $request, PaymentAccount $paymentAccount): RedirectResponse
    {
        $before = $this->snapshot($paymentAccount);
        $paymentAccount->fill($request->accountData());

        $old = $paymentAccount->qr_path;
        if ($request->hasFile('qr')) {
            $paymentAccount->qr_path = $request->file('qr')->store('payments', config('filesystems.uploads_disk'));
        } elseif ($request->boolean('remove_qr')) {
            $paymentAccount->qr_path = null;
        }
        $paymentAccount->save();
        if ($old && $old !== $paymentAccount->qr_path) {
            Storage::disk(config('filesystems.uploads_disk'))->delete($old);
        }

        $this->audit->log('payment_account.updated', $paymentAccount, $before, $this->snapshot($paymentAccount), $request->user());

        return redirect()->route('admin.payment-accounts.index')->with('success', __('payments.saved'));
    }

    public function destroy(Request $request, PaymentAccount $paymentAccount): RedirectResponse
    {
        if (CourseEnrollmentRequest::query()->where('payment_account_id', $paymentAccount->getKey())->exists()) {
            $paymentAccount->forceFill(['is_active' => false])->save();
            $this->audit->log('payment_account.deactivated', $paymentAccount, null, ['is_active' => false], $request->user());

            return back()->with('success', __('payments.deactivated_in_use'));
        }

        $before = $this->snapshot($paymentAccount);
        if ($paymentAccount->qr_path) {
            Storage::disk(config('filesystems.uploads_disk'))->delete($paymentAccount->qr_path);
        }
        $paymentAccount->delete();
        $this->audit->log('payment_account.deleted', $paymentAccount, $before, null, $request->user());

        return back()->with('success', __('payments.deleted'));
    }

    private function snapshot(PaymentAccount $account): array
    {
        return $account->only(['kind', 'label', 'account_name', 'number', 'merchant_id', 'terminal_id', 'qr_path', 'is_active']);
    }
}
