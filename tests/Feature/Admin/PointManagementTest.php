<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PointManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_points_csv_export_lists_the_current_balance(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent(['name' => 'পয়েন্ট শিক্ষার্থী']);
        $student->forceFill(['points_balance' => 42])->save();

        $csv = $this->actingAs($admin)->get(route('admin.points.export'))
            ->assertOk()->streamedContent();

        $this->assertStringContainsString('পয়েন্ট শিক্ষার্থী', $csv);
        $this->assertStringContainsString('42', $csv);
    }

    public function test_admin_credits_points_with_a_reason(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();

        $this->actingAs($admin)->post(route('admin.points.store', $student), [
            'direction' => 'credit', 'amount' => 5, 'reason' => 'কুইজ হাদিয়া',
        ])->assertRedirect();

        $this->assertSame(5, $student->fresh()->points_balance);
        $this->assertDatabaseHas('point_transactions', [
            'user_id' => $student->id, 'amount' => 5, 'performed_by' => $admin->id, 'reason' => 'কুইজ হাদিয়া',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'points.credit', 'auditable_id' => $student->id]);
    }

    public function test_admin_deducts_points(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();
        $this->actingAs($admin)->post(route('admin.points.store', $student), ['direction' => 'credit', 'amount' => 5, 'reason' => 'seed']);

        $this->actingAs($admin)->post(route('admin.points.store', $student), [
            'direction' => 'deduct', 'amount' => 2, 'reason' => 'সমন্বয়',
        ]);

        $this->assertSame(3, $student->fresh()->points_balance);
    }

    public function test_deducting_more_than_the_balance_is_refused(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();

        $this->actingAs($admin)->from(route('admin.points.show', $student))->post(route('admin.points.store', $student), [
            'direction' => 'deduct', 'amount' => 10, 'reason' => 'অতিরিক্ত',
        ])->assertSessionHasErrors('amount');

        $this->assertSame(0, $student->fresh()->points_balance);
    }

    public function test_reason_is_required(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();

        $this->actingAs($admin)->from(route('admin.points.show', $student))->post(route('admin.points.store', $student), [
            'direction' => 'credit', 'amount' => 5,
        ])->assertSessionHasErrors('reason');
    }

    public function test_bulk_credit_applies_to_all_selected_students(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeStudent();
        $b = $this->makeStudent();

        $this->actingAs($admin)->post(route('admin.points.bulk.store'), [
            'student_ids' => [$a->id, $b->id],
            'direction' => 'credit', 'amount' => 3, 'reason' => 'সবাইকে',
        ])->assertRedirect(route('admin.points.index'));

        $this->assertSame(3, $a->fresh()->points_balance);
        $this->assertSame(3, $b->fresh()->points_balance);
    }

    public function test_bulk_points_pages_local_student_filter_has_no_icon(): void
    {
        $html = $this->actingAs($this->makeAdmin())
            ->get(route('admin.points.bulk.form'))
            ->assertOk()
            ->assertSee('whitespace-nowrap', false)
            ->getContent();

        // Exactly one search icon on the page — the global admin-search icon in the
        // header (every admin page has one). The compact local student-filter box
        // here deliberately has none of its own.
        $this->assertSame(1, substr_count($html, 'm21 21-4.6-4.6'));
    }

    public function test_bulk_deduct_is_all_or_nothing_when_one_lacks_balance(): void
    {
        $admin = $this->makeAdmin();
        $rich = $this->makeStudent();
        $poor = $this->makeStudent();
        $this->actingAs($admin)->post(route('admin.points.store', $rich), ['direction' => 'credit', 'amount' => 10, 'reason' => 'seed']);

        // poor has 0; the whole batch must be rejected and rich must be untouched.
        $this->actingAs($admin)->from(route('admin.points.bulk.form'))->post(route('admin.points.bulk.store'), [
            'student_ids' => [$rich->id, $poor->id],
            'direction' => 'deduct', 'amount' => 5, 'reason' => 'ব্যাচ',
        ])->assertSessionHasErrors('amount');

        $this->assertSame(10, $rich->fresh()->points_balance, 'no partial application');
        $this->assertSame(0, $poor->fresh()->points_balance);
    }

    public function test_a_concurrent_debit_after_the_precheck_rolls_the_whole_batch_back(): void
    {
        // Simulate the race the pre-check cannot catch: two students pass the balance
        // pre-check, the first debit succeeds, then a concurrent debit has drained a
        // balance so the second debit throws. The admin must get a clean validation
        // message and NO partial movement may survive.
        $admin = $this->makeAdmin();
        $a = $this->makeStudent();
        $b = $this->makeStudent();
        $this->actingAs($admin)->post(route('admin.points.store', $a), ['direction' => 'credit', 'amount' => 10, 'reason' => 'seed']);
        $this->actingAs($admin)->post(route('admin.points.store', $b), ['direction' => 'credit', 'amount' => 10, 'reason' => 'seed']);

        // A PointService whose second debit throws, as if raced concurrently.
        $racing = new class extends \App\Services\Points\PointService
        {
            private int $debits = 0;

            public function debit(User $user, int $amount, string $type = \App\Models\PointTransaction::TYPE_DEDUCTION, ?string $reason = null, ?User $performedBy = null, ?object $reference = null): \App\Models\PointTransaction
            {
                if (++$this->debits === 2) {
                    throw new \App\Services\Points\InsufficientPointsException(required: $amount, available: 0);
                }

                return parent::debit($user, $amount, $type, $reason, $performedBy, $reference);
            }
        };
        $this->app->instance(\App\Services\Points\PointService::class, $racing);

        $this->actingAs($admin)->from(route('admin.points.bulk.form'))->post(route('admin.points.bulk.store'), [
            'student_ids' => [$a->id, $b->id],
            'direction' => 'deduct', 'amount' => 5, 'reason' => 'ব্যাচ',
        ])->assertSessionHasErrors('amount');

        // Both balances unchanged — the first debit was rolled back with the batch.
        $this->assertSame(10, $a->fresh()->points_balance);
        $this->assertSame(10, $b->fresh()->points_balance);
        $this->assertSame(0, \App\Models\PointTransaction::query()->where('type', 'deduction')->count(), 'no deduction survived');
    }

    public function test_the_ledger_invariant_holds_after_admin_operations(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();

        $this->actingAs($admin)->post(route('admin.points.store', $student), ['direction' => 'credit', 'amount' => 7, 'reason' => 'a']);
        $this->actingAs($admin)->post(route('admin.points.store', $student), ['direction' => 'deduct', 'amount' => 3, 'reason' => 'b']);

        $ledger = (int) $student->pointTransactions()->sum('amount');
        $this->assertSame($ledger, $student->fresh()->points_balance);
    }

    public function test_a_student_without_the_permission_cannot_grant_points(): void
    {
        $this->actingAs($this->makeStudent())->post(route('admin.points.store', $this->makeStudent()), [
            'direction' => 'credit', 'amount' => 5, 'reason' => 'x',
        ])->assertForbidden();
    }
}
