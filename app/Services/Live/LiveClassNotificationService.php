<?php

namespace App\Services\Live;

use App\Mail\ExamNotification;
use App\Models\LiveClass;
use App\Models\LiveClassDelivery;
use App\Models\LiveClassEmail;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use App\Support\MailTemplates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Live class reminders (`live:notify`, every minute on the existing scheduler, no queue worker):
 *
 *   soon   within the last half hour before the class                  → bell + push, the only one (owner 2027-01-02)
 *   live   for whoever had no "soon" (begun early, made late, a link added late): once it can be joined → bell + push
 *   email  at the times set by staff (LiveReminderSchedule), a small batch per run
 *   staff  no link half an hour before the start                       → one bell to those who manage classes
 *
 * live_class_deliveries (one row per student and class) and live_class_emails (one per student, class and time) make
 * each of them once-only.
 */
class LiveClassNotificationService
{
    public const SOON_MINUTES = 30;

    public const STAFF_ALERT_MINUTES = 30;

    public const EMAIL_BATCH = 40;

    public function __construct(
        private readonly NotificationService $notifications,
        private readonly LiveReminderSchedule $schedule,
    ) {}

    /** @return array{notified: int, emailed: int} */
    public function run(int $limit = 300): array
    {
        $now = CarbonImmutable::now();
        $notified = 0;

        $classes = LiveClass::query()->with(['course', 'lesson:id,is_published'])
            ->whereNull('cancelled_at')->whereNull('ended_at')
            ->where('starts_at', '<=', $now->addMinutes(max([self::SOON_MINUTES, ...$this->schedule->before()])))->tap(fn ($q) => $this->notOver($q, $now))
            ->orderBy('starts_at')->get();

        foreach ($classes as $class) {
            $this->alertStaff($class, $now);
            $soon = $class->starts_at->lte($now->addMinutes(self::SOON_MINUTES));
            $ready = $class->isOpen($now) && $class->canJoin($now);
            // Without a link there is nothing to call students to yet: staff are told, students once it is there.
            $kind = $ready ? 'live' : ($soon && $class->starts_at->gt($now) && ($class->isAudio() || $class->url) ? 'soon' : null);
            if ($kind !== null && $notified < $limit) {
                $notified += $this->remind($class, $kind, $now, $limit - $notified);
            }
        }

        return ['notified' => $notified, 'emailed' => $this->sendEmails($classes, $now)];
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
                ->whereColumn('d.user_id', 'users.id')->where('d.live_class_id', $class->getKey())
                ->where(fn ($w) => $w->whereNotNull('d.soon_at')->orWhereNotNull('d.live_at')))
            ->orderBy('id')->limit($budget)->get();

        [$title, $body] = $kind === 'live'
            ? ['লাইভ ক্লাস শুরু হচ্ছে', "\"{$class->title}\" — যোগ দিতে এখানে চাপুন।"]
            : ['কিছুক্ষণ পর লাইভ ক্লাস', "\"{$class->title}\" শুরু হবে ".dt_label($class->starts_at).'।'];

        $sent = 0;
        foreach ($students as $student) {
            LiveClassDelivery::query()->insertOrIgnore([
                'live_class_id' => $class->getKey(), 'user_id' => $student->getKey(),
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

    /** The emails due now, the soonest class first, a small batch per run. */
    private function sendEmails(Collection $classes, CarbonImmutable $now): int
    {
        $tried = $sent = 0;
        foreach ($classes as $class) {
            $minutes = $class->send_email ? $this->dueEmail($class, $now) : null;
            if ($minutes === null || $tried >= self::EMAIL_BATCH) {
                continue;
            }
            // Who had this one, or one nearer to the class, needs it no more.
            $students = $class->audienceQuery()->where('notify_by_email', true)->whereNotNull('email')->where('email', '!=', '')
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('live_class_emails as e')
                    ->whereColumn('e.user_id', 'users.id')->where('e.live_class_id', $class->getKey())->where('e.minutes_before', '<=', $minutes))
                ->orderBy('id')->limit(self::EMAIL_BATCH - $tried)->get();
            foreach ($students as $student) {
                $tried++;
                $sent += $this->sendEmail($class, $student, $minutes, $now) ? 1 : 0;
            }
        }

        return $sent;
    }

    /**
     * Which email a class is due now: minutes before it, 0 = it has begun, null = none. When several times have passed
     * (a class made late), only the nearest counts.
     */
    private function dueEmail(LiveClass $class, CarbonImmutable $now): ?int
    {
        if ($this->schedule->atStart() && $class->isOpen($now) && $class->canJoin($now)) {
            return 0;
        }
        $left = ($class->starts_at->getTimestamp() - $now->getTimestamp()) / 60;
        $before = $this->schedule->before();
        $passed = array_filter($before, fn (int $m) => $m >= $left);
        if ($left <= 0 || $passed === []) {
            return null;
        }
        $due = min($passed);
        $late = $due - $left;
        $next = max([0, ...array_filter($before, fn (int $m) => $m < $left)]);

        // A class made after its time: days ahead, wait for the next one (many classes made together would send many
        // emails at once); and never two within half an hour.
        return ($late > 60 && $left > 1440) || ($late > 10 && $next > 0 && $left - $next < 30) ? null : $due;
    }

    private function sendEmail(LiveClass $class, User $student, int $minutes, CarbonImmutable $now): bool
    {
        $key = ['live_class_id' => $class->getKey(), 'user_id' => $student->getKey(), 'minutes_before' => $minutes];
        // Claim it first: an overlapping run can never send the same email twice.
        if (! LiveClassEmail::query()->insertOrIgnore($key + ['status' => LiveClassEmail::SENT, 'created_at' => $now, 'updated_at' => $now])) {
            return false;
        }
        try {
            $left = max(5, (int) (round(($class->starts_at->getTimestamp() - $now->getTimestamp()) / 300) * 5));
            $t = MailTemplates::compose($minutes === 0 ? 'live.started' : 'live.reminder', [
                'name' => $student->name, 'class' => $class->title, 'start' => (string) dt_label($class->starts_at),
                'time_left' => LiveReminderSchedule::span($left),
                'course_note' => $class->course ? 'কোর্স: '.$class->course->title.'।' : '',
            ]);
            Mail::to($student->email)->send(new ExamNotification($t['subject'], $t['headline'], implode("\n\n", $t['lines']),
                route('student.live.show', $class), $t['button'], $student->name, $t['footnote'], 'live'));

            return true;
        } catch (\Throwable $e) {
            LiveClassEmail::query()->where($key)->update(['status' => LiveClassEmail::FAILED]);
            Log::warning('Live class email failed', ['live_class_id' => $class->getKey(), 'user_id' => $student->getKey(), 'error' => $e::class]);

            return false;
        }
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
