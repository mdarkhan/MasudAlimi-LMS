<?php

namespace App\Services\Certificates;

use App\Mail\AccountMail;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\NotificationService;
use App\Support\Features;
use App\Support\MailTemplates;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Course certificates (owner 2026-12-08) — the only writer of `certificates`.
 *
 * A free course the ustaz switched it on for issues its own after the chosen classes (issueForCompletion, owner
 * 2026-12-22). For the rest staff decide who receives one (Admin → course → সার্টিফিকেট). The list shows each student's lessons done and the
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
        $needed = $this->lessonsNeeded($course, $lessonTotal);
        $examTotal = $quizIds->count();

        return User::query()->students()->whereIn('users.id', $ids)->orderByRaw('CAST(roll AS UNSIGNED)')->orderBy('roll')
            ->get(['users.id', 'roll', 'name', 'name_en', 'status'])
            ->map(function (User $u) use ($done, $exams, $issued, $lessonTotal, $needed, $examTotal) {
                $e = $exams->get($u->id);
                $lessonsDone = (int) ($done[$u->id] ?? 0);
                $examsTaken = (int) ($e->n ?? 0);

                return (object) [
                    'user' => $u,
                    'lessons_done' => $lessonsDone, 'lessons_total' => $lessonTotal,
                    'exams_taken' => $examsTaken, 'exams_total' => $examTotal,
                    'percent' => $e && $e->total > 0 ? (int) round($e->got / $e->total * 100) : null,
                    'eligible' => ($needed > 0 && $lessonsDone >= $needed)
                        || ($examTotal > 0 && $examsTaken >= ceil($examTotal * self::ELIGIBLE_EXAM_SHARE)),
                    'certificate' => $issued->get($u->id),
                ];
            });
    }

    /**
     * The certificate of a free course whose ustaz switched it on (courses.auto_certificate), once per student and course,
     * after `certificate_lessons` classes (empty = every class published now). Called when a class is marked done and by
     * the scheduled sweep. A certificate staff revoked stays revoked. Returns the certificate only when it was issued now.
     */
    public function issueForCompletion(User $student, Course $course): ?Certificate
    {
        if (! $course->is_free || ! $course->auto_certificate || ! Features::on('certificates')
            || Certificate::query()->where('user_id', $student->id)->where('course_id', $course->id)->exists()
            || ! $this->finished($student, $course)) {
            return null;
        }

        try {
            $cert = $this->issue($student, $course, null);
        } catch (UniqueConstraintViolationException) {
            return null;   // the same click twice: the other request issued it
        }
        $this->mail($cert);

        return $cert;
    }

    /** How many finished classes earn the course's certificate; 0 = none can be earned yet. */
    private function lessonsNeeded(Course $course, int $published): int
    {
        return $published === 0 ? 0 : ($course->certificate_lessons ?: $published);
    }

    private function finished(User $student, Course $course): bool
    {
        $lessonIds = Lesson::query()->where('course_id', $course->id)->where('is_published', true)->pluck('id');
        $needed = $this->lessonsNeeded($course, $lessonIds->count());

        return $needed > 0 && DB::table('lesson_views')->where('user_id', $student->id)->whereIn('lesson_id', $lessonIds)
            ->whereNotNull('completed_at')->count() >= $needed;
    }

    /**
     * Certificates owed to students who had already finished when the ustaz switched the option on or lowered the class
     * count. A small batch per run (the mail goes out with each). Returns how many were issued.
     */
    public function issueOwed(int $limit = 20): int
    {
        if (! Features::on('certificates')) {
            return 0;
        }
        $issued = 0;
        foreach (Course::query()->where('is_published', true)->where('is_free', true)->where('auto_certificate', true)->get() as $course) {
            $lessonIds = Lesson::query()->where('course_id', $course->id)->where('is_published', true)->pluck('id');
            $needed = $this->lessonsNeeded($course, $lessonIds->count());
            if ($needed === 0 || $issued >= $limit) {
                continue;
            }
            $students = User::query()->students()->where('status', User::STATUS_ACTIVE)
                ->whereIn('users.id', DB::table('lesson_views')->whereIn('lesson_id', $lessonIds)->whereNotNull('completed_at')
                    ->groupBy('user_id')->havingRaw('COUNT(DISTINCT lesson_id) >= ?', [$needed])->select('user_id'))
                ->whereNotIn('users.id', Certificate::query()->where('course_id', $course->id)->select('user_id'))
                ->limit($limit - $issued)->get();
            foreach ($students as $student) {
                $issued += $this->issueForCompletion($student, $course) ? 1 : 0;
            }
        }

        return $issued;
    }

    /** Mails of certificates staff issued by hand (a whole class at once must not hold the page up). */
    public function sendPendingMails(int $limit = 20): int
    {
        if (! Features::on('certificates')) {
            return 0;
        }
        $rows = Certificate::query()->with('user')->whereNull('mailed_at')->whereNull('revoked_at')->oldest('id')->limit($limit)->get();
        $rows->each(fn (Certificate $cert) => $this->mail($cert));

        return $rows->count();
    }

    /**
     * Congratulations by email, once, with a link that opens the certificate itself (no login). The row is claimed
     * first, so two runs never send it twice; a failed send is logged and never blocks the certificate.
     */
    private function mail(Certificate $cert): void
    {
        $student = $cert->user;
        if (! Certificate::query()->whereKey($cert->getKey())->whereNull('mailed_at')->update(['mailed_at' => now()]) || blank($student?->email)) {
            return;
        }
        try {
            $t = MailTemplates::compose('certificate.issued', ['name' => $student->name, 'course' => $cert->course_title]);
            Mail::to($student->email)->send(new AccountMail(
                mailSubject: $t['subject'], headline: $t['headline'], recipientName: $student->name, lines: $t['lines'],
                buttonUrl: $cert->mailUrl(), buttonLabel: $t['button'],
                facts: ['কোর্স' => $cert->course_title, 'প্রদানের তারিখ' => $cert->issued_at->format('d-m-Y'), 'ক্রমিক নং' => $cert->serial, 'যাচাই কোড' => $cert->code],
                footnote: $t['footnote'], lookKey: 'certificate',
            ));
        } catch (\Throwable $e) {
            Log::warning('Certificate mail could not be sent', ['certificate_id' => $cert->id, 'error' => $e::class]);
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
