<?php

namespace App\Services\Certificates;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\NotificationService;
use App\Support\Features;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Course certificates (owner 2026-12-08) — the only writer of `certificates`.
 *
 * A free course issues its own when a student finishes every class (issueForCompletion, owner 2026-12-22). For the
 * rest staff decide who receives one (Admin → course → সার্টিফিকেট). The list shows each student's lessons done and the
 * course exams they sat; "eligible" (all lessons done, or at least 80 % of the course's exams taken) is a hint,
 * never automatic. Issuing snapshots the name/course, makes a serial (MA-YYYY-00001) and a random verification code,
 * and tells the student (bell + push). Revoking keeps the row — /verify shows it as cancelled.
 */
class CertificateService
{
    public const ELIGIBLE_EXAM_SHARE = 0.8;
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly NotificationService $notifications, private readonly AuditLogger $audit) {}

    /**
     * Students to consider for a course: enrolled, or anyone with an official result / a lesson done in it.
     *
     * @return Collection<int, object>
     */
    public function candidates(Course $course): Collection
    {
        $lessonIds = Lesson::query()->where('course_id', $course->id)->where('is_published', true)->pluck('id');
        $quizIds = Quiz::query()->where('course_id', $course->id)->where('status', '!=', Quiz::STATUS_DRAFT)->pluck('id');

        $done = DB::table('lesson_views')->whereIn('lesson_id', $lessonIds)->whereNotNull('completed_at')
            ->selectRaw('user_id, COUNT(*) n')->groupBy('user_id')->pluck('n', 'user_id');
        $exams = DB::table('quiz_attempts')->whereIn('quiz_id', $quizIds)->where('kind', QuizAttempt::KIND_OFFICIAL)
            ->whereIn('status', QuizAttempt::RANKABLE_STATUSES)
            ->selectRaw('user_id, COUNT(DISTINCT quiz_id) n, SUM(final_score) got, SUM(total_marks_snapshot) total')->groupBy('user_id')->get()->keyBy('user_id');
        $enrolled = DB::table('course_user')->where('course_id', $course->id)->pluck('user_id');
        $issued = Certificate::query()->where('course_id', $course->id)->get()->keyBy('user_id');

        $ids = $enrolled->merge($done->keys())->merge($exams->keys())->unique();
        $lessonTotal = $lessonIds->count();
        $examTotal = $quizIds->count();

        return User::query()->students()->whereIn('users.id', $ids)->orderByRaw('CAST(roll AS UNSIGNED)')->orderBy('roll')
            ->get(['users.id', 'roll', 'name', 'name_en', 'status'])
            ->map(function (User $u) use ($done, $exams, $issued, $lessonTotal, $examTotal) {
                $e = $exams->get($u->id);
                $lessonsDone = (int) ($done[$u->id] ?? 0);
                $examsTaken = (int) ($e->n ?? 0);

                return (object) [
                    'user' => $u,
                    'lessons_done' => $lessonsDone, 'lessons_total' => $lessonTotal,
                    'exams_taken' => $examsTaken, 'exams_total' => $examTotal,
                    'percent' => $e && $e->total > 0 ? (int) round($e->got / $e->total * 100) : null,
                    'eligible' => ($lessonTotal > 0 && $lessonsDone >= $lessonTotal)
                        || ($examTotal > 0 && $examsTaken >= ceil($examTotal * self::ELIGIBLE_EXAM_SHARE)),
                    'certificate' => $issued->get($u->id),
                ];
            });
    }

    /**
     * The automatic certificate of a free course, once per student and course. Called when the last class is marked
     * done. A certificate staff revoked stays revoked. Returns the certificate only when it was issued now.
     */
    public function issueForCompletion(User $student, Course $course): ?Certificate
    {
        if (! $course->is_free || ! $course->auto_certificate || ! Features::on('certificates')
            || Certificate::query()->where('user_id', $student->id)->where('course_id', $course->id)->exists()) {
            return null;
        }

        try {
            return $this->issue($student, $course, null);
        } catch (UniqueConstraintViolationException) {
            return null;   // the same click twice: the other request issued it
        }
    }

    public function issue(User $student, Course $course, ?User $by): Certificate
    {
        $existing = Certificate::query()->where('user_id', $student->id)->where('course_id', $course->id)->first();
        if ($existing) {
            if ($existing->revoked_at) {
                $existing->forceFill(['revoked_at' => null, 'issued_by' => $by?->id])->save();
                $this->audit->log('certificate.restored', $existing);
            }

            return $existing;
        }

        $cert = DB::transaction(function () use ($student, $course, $by) {
            $cert = Certificate::query()->create([
                'user_id' => $student->id,
                'course_id' => $course->id,
                'serial' => 'TMP-'.bin2hex(random_bytes(6)),
                'code' => $this->newCode(),
                'student_name' => $student->name,
                'student_name_en' => $student->name_en,
                'course_title' => $course->title,
                'issued_at' => now(),
                'issued_by' => $by?->id,
            ]);
            $cert->forceFill(['serial' => 'MA-'.now()->format('Y').'-'.str_pad((string) $cert->id, 5, '0', STR_PAD_LEFT)])->save();

            return $cert;
        });

        $this->audit->log('certificate.issued', $cert, after: ['user_id' => $student->id, 'course_id' => $course->id, 'serial' => $cert->serial]);
        $this->notifications->notify($student, 'certificate', __('certificates.notify_title'), $course->title, route('student.certificates.show', $cert->code), 'certificate', (int) $cert->id);

        return $cert;
    }

    public function revoke(Certificate $cert): void
    {
        $cert->forceFill(['revoked_at' => now()])->save();
        $this->audit->log('certificate.revoked', $cert, after: ['serial' => $cert->serial]);
    }

    private function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 10; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (Certificate::query()->where('code', $code)->exists());

        return $code;
    }
}
