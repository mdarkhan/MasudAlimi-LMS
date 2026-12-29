<?php

namespace App\Services\Announcements;

use App\Mail\AccountMail;
use App\Models\Announcement;
use App\Models\AnnouncementRecipient;
use App\Models\CourseEnrollmentRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\NotificationService;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Announcements to students (owner 2026-12-08) — the only writer of announcements / announcement_recipients.
 *
 * send(): who it is for is fixed at that moment (active students; a course's enrolled students; or everyone not yet on a course), every one
 * gets a bell at once, and those with an email address who have not opted out are queued for email.
 * Emails go out in small batches — the first right away, the rest from `announcements:send-emails` on the
 * existing scheduler — so a large list never times out a page or floods the mail server. Each email is
 * attempted once; a failure is recorded, never retried in a loop.
 */
class AnnouncementService
{
    public const FIRST_BATCH = 20;
    public const BATCH = 40;

    /** Registration states that count as "already registered" for the except-course audience. */
    public const REGISTERED = [
        CourseEnrollmentRequest::PENDING, CourseEnrollmentRequest::WAITLISTED,
        CourseEnrollmentRequest::PAYMENT_DUE, CourseEnrollmentRequest::APPROVED,
    ];

    public function __construct(
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    /** Students an announcement to this audience would reach. */
    public function audienceQuery(string $audience, ?int $courseId): Builder
    {
        return User::query()->students()
            ->where('status', User::STATUS_ACTIVE)
            ->when($audience === Announcement::AUDIENCE_COURSE, fn (Builder $q) => $q
                ->whereHas('enrolledCourses', fn ($c) => $c->whereKey($courseId)))
            // Not yet on the course: neither enrolled nor holding a live registration (pending, waiting list,
            // part fee due, approved). A rejected or cancelled one counts as not registered.
            ->when($audience === Announcement::AUDIENCE_EXCEPT_COURSE, fn (Builder $q) => $q
                ->whereDoesntHave('enrolledCourses', fn ($c) => $c->whereKey($courseId))
                ->whereNotExists(fn ($r) => $r->selectRaw('1')->from('course_enrollment_requests')
                    ->whereColumn('course_enrollment_requests.user_id', 'users.id')
                    ->where('course_enrollment_requests.course_id', $courseId)
                    ->whereIn('course_enrollment_requests.status', self::REGISTERED)));
    }

    /** @param  array{title: string, body: string, tone?: ?string, link?: ?string, audience: string, course_id?: ?int, send_email?: bool}  $data */
    public function send(array $data, User $by): Announcement
    {
        $announcement = DB::transaction(function () use ($data, $by) {
            $courseId = Announcement::needsCourse($data['audience']) ? (int) $data['course_id'] : null;
            $sendEmail = (bool) ($data['send_email'] ?? false);

            $announcement = Announcement::query()->create([
                'title' => $data['title'],
                'body' => RichText::toHtml($data['body']),
                'tone' => $data['tone'] ?? 'green',
                'link' => $data['link'] ?? null,
                'audience' => $data['audience'],
                'course_id' => $courseId,
                'send_email' => $sendEmail,
                'created_by' => $by->getKey(),
            ]);

            $count = 0;
            $this->audienceQuery($data['audience'], $courseId)
                ->select(['id', 'email', 'notify_by_email'])
                ->chunkById(200, function ($students) use ($announcement, $sendEmail, &$count) {
                    $rows = [];
                    foreach ($students as $s) {
                        $wantsMail = $sendEmail && filled($s->email) && $s->notify_by_email;
                        $rows[] = [
                            'announcement_id' => $announcement->getKey(),
                            'user_id' => $s->getKey(),
                            'email_status' => $wantsMail ? AnnouncementRecipient::EMAIL_PENDING : null,
                        ];
                    }
                    AnnouncementRecipient::query()->insert($rows);
                    $count += count($rows);
                });
            $announcement->forceFill(['recipients_count' => $count])->save();

            $this->audit->log('announcement.sent', $announcement, after: [
                'audience' => $announcement->audience, 'course_id' => $courseId, 'recipients' => $count, 'send_email' => $sendEmail,
            ]);

            return $announcement;
        });

        // Bells for everyone (database only — fast), then the first email batch.
        $url = route('student.announcements.index').'#a'.$announcement->getKey();
        User::query()->whereIn('id', $announcement->recipients()->select('user_id'))->chunkById(200, function ($students) use ($announcement, $url) {
            foreach ($students as $student) {
                $this->notifications->notify($student, 'announcement', $announcement->title, RichText::toText($announcement->body), $url, 'announcement', (int) $announcement->getKey());
            }
        });
        $this->sendPendingEmails(self::FIRST_BATCH);

        return $announcement;
    }

    /** Send up to $limit waiting emails (oldest first). @return int emails attempted */
    public function sendPendingEmails(int $limit = self::BATCH): int
    {
        $pending = AnnouncementRecipient::query()
            ->with(['announcement', 'user:id,name,name_en,email'])
            ->where('email_status', AnnouncementRecipient::EMAIL_PENDING)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($pending as $row) {
            // Claim the row first so an overlapping run cannot send the same email twice.
            $claimed = AnnouncementRecipient::query()->whereKey($row->getKey())
                ->where('email_status', AnnouncementRecipient::EMAIL_PENDING)
                ->update(['email_status' => AnnouncementRecipient::EMAIL_SENT, 'emailed_at' => now()]);
            if (! $claimed || ! $row->user || blank($row->user->email)) {
                continue;
            }

            $a = $row->announcement;
            try {
                Mail::to($row->user->email)->send(new AccountMail(
                    $a->title,
                    $a->title,
                    $row->user->name,
                    [],
                    $a->link ?: route('student.announcements.index').'#a'.$a->getKey(),
                    $a->link ? 'বিস্তারিত দেখুন' : 'ঘোষণাটি সাইটে দেখুন',
                    lookKey: 'announcement',
                    tone: $a->tone,
                    bodyHtml: $a->body,
                ));
            } catch (\Throwable $e) {
                $row->forceFill(['email_status' => AnnouncementRecipient::EMAIL_FAILED])->save();
                Log::warning('Announcement email failed', ['announcement_id' => $a->getKey(), 'user_id' => $row->user_id, 'error' => $e::class]);
            }
        }

        return $pending->count();
    }

    /** @return array{pending: int, sent: int, failed: int} */
    public function emailCounts(Announcement $a): array
    {
        $c = $a->recipients()->selectRaw('email_status, count(*) n')->groupBy('email_status')->pluck('n', 'email_status');

        return ['pending' => (int) ($c['pending'] ?? 0), 'sent' => (int) ($c['sent'] ?? 0), 'failed' => (int) ($c['failed'] ?? 0)];
    }

    public static function excerpt(string $body, int $len = 160): string
    {
        return Str::limit(preg_replace('/\s+/u', ' ', RichText::toText($body)) ?? '', $len);
    }
}
