<?php

namespace App\Services\Students;

use App\Models\AppNotification;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Removes a STUDENT account for good, with everything that belongs to it — the owner asked for this
 * (2026-12-04) for test/demo or mistaken accounts, because suspending/archiving leaves the row behind.
 * Super-admin only and the roll must be typed back (Admin\StudentController::purge). Ordinary staff keep
 * suspend/archive, which is still the right tool for a real student who leaves.
 *
 * What goes: exam attempts (answers, adjustments and regrade entries cascade), the student's own point
 * ledger rows and reward grants, messages, amol, feedback responses, enrolments and requests, profile
 * change requests, one-time codes, sessions, and the staff bell notices that point at this student.
 * Boards need no fix-up: LeaderboardService derives every rank live from the remaining attempts. Other
 * students' ledgers are untouched (the points invariant is per user), and course-topper bonuses already
 * paid to others are not recalculated (same rule as QuizPurgeService).
 *
 * Audit entries where the student was the ACTOR keep their row with the actor emptied (the FK would
 * otherwise block the delete); one `student.purged` entry records roll, names and counts — never the
 * content of messages or answers.
 */
class StudentPurgeService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{attempts: int, official: int, transactions: int, points: int} */
    public function purge(User $student, User $by): array
    {
        if (! $student->isStudent()) {
            throw new InvalidArgumentException('Only student accounts can be purged.');
        }
        if ($student->is($by)) {
            throw new InvalidArgumentException('An account cannot purge itself.');
        }

        return DB::transaction(function () use ($student, $by) {
            $id = (int) $student->getKey();
            $student = User::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            $stats = [
                'attempts' => DB::table('quiz_attempts')->where('user_id', $id)->count(),
                'official' => DB::table('quiz_attempts')->where('user_id', $id)->where('kind', 'official')->count(),
                'transactions' => DB::table('point_transactions')->where('user_id', $id)->count(),
                'points' => (int) $student->points_balance,
            ];

            // Staff bell rows about this student (signup notice has no subject → matched by its link).
            $requestIds = fn (string $table) => DB::table($table)->where('user_id', $id)->pluck('id')->all();
            $subjects = [
                'enrollment_request' => $requestIds('course_enrollment_requests'),
                'enrollment_decision' => $requestIds('course_enrollment_requests'),
                'profile_change_request' => $requestIds('profile_change_requests'),
                'profile_change_decision' => $requestIds('profile_change_requests'),
                'conversation' => DB::table('conversations')->where('user_id', $id)->pluck('id')->all(),
            ];
            foreach ($subjects as $type => $ids) {
                if ($ids !== []) {
                    AppNotification::query()->where('subject_type', $type)->whereIn('subject_id', $ids)->delete();
                }
            }
            AppNotification::query()->where('url', route('admin.students.show', $id))->delete();

            // Attempts first: they reference the fee row in the ledger (RESTRICT).
            DB::table('quiz_attempts')->where('user_id', $id)->delete();
            DB::table('reward_grants')->where('user_id', $id)->delete();
            DB::table('point_transactions')->where('user_id', $id)->delete();

            DB::table('audit_logs')->where('user_id', $id)->update(['user_id' => null]);
            DB::table('sessions')->where('user_id', $id)->delete();
            if (filled($student->email)) {
                DB::table('password_reset_tokens')->where('email', $student->email)->delete();
            }

            $this->audit->log('student.purged', $student, actor: $by, before: [
                'roll' => $student->roll,
                'name' => $student->name,
                'name_en' => $student->name_en,
                'email' => $student->email,
                'attempts' => $stats['attempts'],
                'official_attempts' => $stats['official'],
                'ledger_rows' => $stats['transactions'],
                'points_balance' => $stats['points'],
            ]);

            $student->delete();   // everything else hangs off users with ON DELETE CASCADE

            return $stats;
        });
    }
}
