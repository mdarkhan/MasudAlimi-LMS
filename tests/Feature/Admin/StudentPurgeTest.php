<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\PointTransaction;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Messaging\MessageService;
use App\Services\Points\PointService;
use App\Services\Quiz\QuizAttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\QuizBuilder;
use Tests\TestCase;

/** Super admin deletes a (test/demo) student account for good, roll typed back. */
class StudentPurgeTest extends TestCase
{
    use RefreshDatabase;

    /** A student with an exam attempt, a ledger, a message thread and an audit trail of their own. */
    private function busyStudent(string $roll = '101'): User
    {
        $student = $this->makeStudent(['roll' => $roll]);
        app(PointService::class)->credit($student, 5, PointTransaction::TYPE_ADJUSTMENT, 'seed');

        $quiz = Quiz::factory()->create(['point_cost' => 1]);
        $q = QuizBuilder::for($quiz)->question(['ক', 'খ'], correctPositions: [1]);
        $svc = app(QuizAttemptService::class);
        $attempt = $svc->startOfficial($quiz->fresh(), $student->fresh());
        $svc->saveAnswer($attempt, (int) $q->id, [$q->options[0]->id]);
        $svc->submit($attempt);

        $this->makeAdmin();   // someone on the ustaz side gets a bell for the message
        $messages = app(MessageService::class);
        $messages->send($messages->threadFor($student->fresh()), $student->fresh(), 'আসসালামু আলাইকুম');
        AuditLog::query()->create(['user_id' => $student->id, 'action' => 'test.by_student']);

        return $student->fresh();
    }

    public function test_a_super_admin_deletes_a_student_with_everything_and_the_rest_is_untouched(): void
    {
        $other = $this->makeStudent();
        app(PointService::class)->credit($other, 7, PointTransaction::TYPE_ADJUSTMENT, 'seed');
        $student = $this->busyStudent();
        $this->assertSame(1, DB::table('app_notifications')->where('subject_type', 'conversation')->count());
        $super = $this->makeSuperAdmin();

        $this->actingAs($super)->get(route('admin.students.show', $student))->assertOk()->assertSee(__('students.purge_heading'));

        $this->actingAs($super)
            ->delete(route('admin.students.purge', $student), ['confirm_roll' => '১০১'])   // Bengali digits are fine
            ->assertRedirect(route('admin.students.index'))->assertSessionHas('success');

        $this->assertNull(User::query()->find($student->id));
        $this->assertSame(0, QuizAttempt::query()->where('user_id', $student->id)->count());
        $this->assertSame(0, PointTransaction::query()->where('user_id', $student->id)->count());
        $this->assertSame(0, DB::table('conversations')->where('user_id', $student->id)->count());
        $this->assertSame(0, DB::table('app_notifications')->where('subject_type', 'conversation')->count());
        $this->assertSame(0, DB::table('messages')->count());
        // the student's own audit rows survive, without the deleted actor
        $this->assertTrue(AuditLog::query()->where('action', 'test.by_student')->whereNull('user_id')->exists());
        $this->assertTrue(AuditLog::query()->where('action', 'student.purged')->where('user_id', $super->id)->exists());

        // the other student is untouched and the ledger invariant still holds
        $this->assertSame(7, (int) $other->fresh()->points_balance);
        $this->assertSame(7, (int) PointTransaction::query()->where('user_id', $other->id)->sum('amount'));
    }

    public function test_a_wrong_roll_deletes_nothing(): void
    {
        $student = $this->busyStudent();

        $this->actingAs($this->makeSuperAdmin())
            ->delete(route('admin.students.purge', $student), ['confirm_roll' => '102'])
            ->assertSessionHasErrors('confirm_roll');

        $this->assertNotNull(User::query()->find($student->id));
        $this->assertSame(1, QuizAttempt::query()->where('user_id', $student->id)->count());
    }

    public function test_an_ordinary_admin_can_neither_see_nor_use_it(): void
    {
        $student = $this->makeStudent(['roll' => '101']);
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.students.show', $student))->assertOk()->assertDontSee(__('students.purge_heading'));
        $this->actingAs($admin)->delete(route('admin.students.purge', $student), ['confirm_roll' => '101'])->assertForbidden();
        $this->assertNotNull(User::query()->find($student->id));
    }

    public function test_staff_accounts_cannot_be_deleted_this_way(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($this->makeSuperAdmin())
            ->delete(route('admin.students.purge', $admin), ['confirm_roll' => (string) $admin->roll])
            ->assertNotFound();
        $this->assertNotNull(User::query()->find($admin->id));
    }
}
