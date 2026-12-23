<?php

namespace App\Services\Live;

use App\Mail\ExamNotification;
use App\Models\LiveClass;
use App\Models\LiveClassDelivery;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use App\Support\MailTemplates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Live class reminders (`live:notify`, every minute on the existing scheduler, no queue worker):
 *
 *   soon   within the last hour before the class                       → bell + push
 *   live   once joining is open AND there is a link / the ustaz is on air → bell + push (the same bell row, refreshed)
 *   email  one per student and class, with whichever of the two is first, a small batch per run
 *   staff  no link half an hour before the start                       → one bell to those who manage classes
 *
 * live_class_deliveries (one row per student and class) makes each of them once-only.
 */
class LiveClassNotificationService
{
    public const SOON_MINUTES = 60;

    public const STAFF_ALERT_MINUTES = 30;

    public const EMAIL_BATCH = 40;

    public function __construct(private readonly NotificationService $notifications) {}

    /** @return array{notified: int, emailed: int} */
    public function run(int $limit = 300): array
    {
        $now = CarbonImmutable::now();
        $notified = 0;

        $classes = LiveClass::query()->with(['course', 'lesson:id,is_published'])
            ->whereNull('cancelled_at')->whereNull('ended_at')
            ->where('starts_at', '<=', $now->addMinutes(self::SOON_MINUTES))->tap(fn ($q) => $this->notOver($q, $now))
            ->orderBy('starts_at')->get();

        foreach ($classes as $class) {
            $this->alertStaff($class, $now);
            $kind = $class->isOpen($now) ? ($class->canJoin($now) ? 'live' : null) : 'soon';
            if ($kind !== null && $notified < $limit) {
                $notified += $this->remind($class, $kind, $now, $limit - $notified);
            }
        }

        return ['notified' => $notified, 'emailed' => $this->sendEmails($now)];
    }

    /** Nobody is called to a class whose time is up; one without a fixed length counts until it closes. */
    private function notOver(Builder $query, CarbonImmutable $now): Builder
    {
        return $query->where('closes_at', '>', $now)->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now));
    }

    private function remind(LiveClass $class, string $kind, CarbonImmutable $now, int $budget): int
    {
        $column = $kind.'_at';
        $students = $class->audienceQuery()
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('live_class_deliveries as d')
                ->whereColumn('d.user_id', 'users.id')->where('d.live_class_id', $class->getKey())->whereNotNull('d.'.$column))
            ->orderBy('id')->limit($budget)->get();

        [$title, $body] = $kind === 'live'
            ? ['লাইভ ক্লাস শুরু হচ্ছে', "\"{$class->title}\" — যোগ দিতে এখানে চাপুন।"]
            : ['শীঘ্রই লাইভ ক্লাস', "\"{$class->title}\" শুরু হবে ".dt_label($class->starts_at).'।'];

        $sent = 0;
        foreach ($students as $student) {
            $wantsMail = $class->send_email && filled($student->email) && $student->notify_by_email;
            LiveClassDelivery::query()->insertOrIgnore([
                'live_class_id' => $class->getKey(), 'user_id' => $student->getKey(),
                'email_status' => $wantsMail ? LiveClassDelivery::EMAIL_PENDING : null,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            // Claim it first: an overlapping run can never send the same reminder twice.
            $claimed = LiveClassDelivery::query()->where('live_class_id', $class->getKey())->where('user_id', $student->getKey())
                ->whereNull($column)->update([$column => $now]);
            if ($claimed) {
                $this->notifications->notify($student, LiveClassService::SUBJECT, $title, $body, route('student.live.show', $class), LiveClassService::SUBJECT, (int) $class->getKey());
                $sent++;
            }
        }

        return $sent;
    }

    private function sendEmails(CarbonImmutable $now): int
    {
        $pending = LiveClassDelivery::query()->with(['liveClass.course:id,title', 'user'])
            ->where('email_status', LiveClassDelivery::EMAIL_PENDING)
            ->whereHas('liveClass', fn ($q) => $this->notOver($q->whereNull('cancelled_at')->whereNull('ended_at'), $now))
            ->orderBy('id')->limit(self::EMAIL_BATCH)->get();

        $sent = 0;
        foreach ($pending as $row) {
            $claimed = LiveClassDelivery::query()->whereKey($row->getKey())->where('email_status', LiveClassDelivery::EMAIL_PENDING)
                ->update(['email_status' => LiveClassDelivery::EMAIL_SENT]);
            if (! $claimed || blank($row->user?->email)) {
                continue;
            }
            $class = $row->liveClass;
            try {
                $t = MailTemplates::compose('live.reminder', [
                    'name' => $row->user->name, 'class' => $class->title, 'start' => (string) dt_label($class->starts_at),
                    'course_note' => $class->course ? 'কোর্স: '.$class->course->title.'।' : '',
                ]);
                Mail::to($row->user->email)->send(new ExamNotification($t['subject'], $t['headline'], implode("\n\n", $t['lines']),
                    route('student.live.show', $class), $t['button'], $row->user->name, $t['footnote']));
                $sent++;
            } catch (\Throwable $e) {
                $row->forceFill(['email_status' => LiveClassDelivery::EMAIL_FAILED])->save();
                Log::warning('Live class email failed', ['live_class_id' => $class->getKey(), 'user_id' => $row->user_id, 'error' => $e::class]);
            }
        }

        return $sent;
    }

    private function alertStaff(LiveClass $class, CarbonImmutable $now): void
    {
        if ($class->isAudio() || $class->url || $class->starts_at->gt($now->addMinutes(self::STAFF_ALERT_MINUTES))
            || ! LiveClass::query()->whereKey($class->getKey())->whereNull('staff_alerted_at')->update(['staff_alerted_at' => $now])) {
            return;
        }
        User::query()->staff()->where('status', User::STATUS_ACTIVE)->get()
            ->filter(fn (User $u) => $u->isAdmin() && $u->hasPermission('lessons.manage'))
            ->each(fn (User $u) => $this->notifications->notify($u, LiveClassService::SUBJECT, 'লাইভ ক্লাসের লিংক দেওয়া হয়নি',
                "\"{$class->title}\" শুরু ".dt_label($class->starts_at).'। লিংক যোগ করলেই শিক্ষার্থীরা যোগ দিতে পারবেন।',
                $class->lesson_id ? route('admin.lessons.edit', $class->lesson_id) : route('admin.live-classes.edit', $class), LiveClassService::SUBJECT, (int) $class->getKey()));
    }
}
