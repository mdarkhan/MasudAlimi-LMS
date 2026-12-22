<?php

namespace App\Services\Zakat;

use App\Mail\ZakatDayReminder;
use App\Models\User;
use App\Models\ZakatDay;
use App\Services\Calendar\CalendarService;
use App\Services\Import\BengaliText;
use App\Services\Notifications\NotificationService;
use App\Support\Features;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * The Zakat day (owner 2026-12-10). A person picks the calendar date their Zakat year began; its HIJRI
 * day/month is their Zakat day, which comes back every Hijri year. This service is the only writer of
 * `zakat_days` / `zakat_day_sends`.
 *
 *   describe()  the picked date in Hijri, the next Zakat day and how many days are left, the last one and how
 *               long ago it was. Used by the calculator card (guests too) and the student page. Nothing is stored.
 *               While the first Hijri year since the picked date has not passed (`first_year`, owner 2026-12-21),
 *               no Zakat is due yet — the card says so and that advance Zakat is allowed. The picked date can never be
 *               in the future (the start of the Zakat year is today or earlier).
 *   save()      a signed-in user keeps their Zakat day and reminder choices (no amount is ever stored).
 *   run()       the hourly sweep: bell (+ push, via NotificationService) and email reminders N days before and
 *               on the day, once each per year (the zakat_day_sends unique key), never before 08:00 Dhaka.
 */
class ZakatDayService
{
    /** Reminder choices, in days before the Zakat day (0 = on the day). */
    public const REMIND_OPTIONS = [30, 7, 3, 1, 0];

    public const DEFAULT_REMIND = [7, 0];

    /** Reminders go out from this hour (Dhaka) onward, so nobody is woken at night. */
    public const SEND_FROM_HOUR = 8;

    public function __construct(
        private readonly CalendarService $calendar,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @return array{
     *     picked: string, hijri: string, hijri_day: int, hijri_month: int,
     *     next: string, next_hijri: string, days_until: int,
     *     previous: ?string, days_since: ?int, is_today: bool, first_year: bool
     * }
     */
    public function describe(CarbonImmutable $picked, ?CarbonImmutable $now = null): array
    {
        $picked = $picked->startOfDay();
        $today = ($now ?? CarbonImmutable::now())->startOfDay();
        $h = $this->calendar->hijriOfDate($picked);

        $next = $this->nextZakatDay($h['month'], $h['day'], $picked, $today);

        // The last Zakat day on or before today — never the picked date itself, which starts the Zakat year
        // (none while the first year is running). A Hijri year is 354/355 days, so the walk takes at most two steps.
        $previous = null;
        if ($picked <= $today) {
            $from = $today->subDays(356);
            $candidate = $this->calendar->nextHijriDate($h['month'], $h['day'], $from > $picked ? $from : $picked->addDay());
            while ($candidate <= $today) {
                $previous = $candidate;
                $candidate = $this->calendar->nextHijriDate($h['month'], $h['day'], $candidate->addDay());
            }
        }

        return [
            'picked' => $this->dateLabel($picked),
            'hijri' => $this->hijriLabel($h),
            'hijri_day' => $h['day'],
            'hijri_month' => $h['month'],
            // The recurring Zakat day itself, e.g. "১০ রমজান" (owner 2026-12-20: show Hijri dates, not English ones).
            'day_label' => $this->hijriDayMonth($h),
            'next' => $this->dateLabel($next),
            'next_hijri' => $this->hijriLabel($this->calendar->hijriOfDate($next)),
            'days_until' => (int) $today->diffInDays($next),
            'previous' => $previous ? $this->dateLabel($previous) : null,
            'previous_hijri' => $previous ? $this->hijriLabel($this->calendar->hijriOfDate($previous)) : null,
            'days_since' => $previous ? (int) $previous->diffInDays($today) : null,
            'is_today' => $next->equalTo($today),
            // The first full Hijri year since the picked date is still running: no Zakat is due yet.
            'first_year' => $previous === null && $next > $today,
        ];
    }

    /**
     * The next Zakat day on or after today. Always AFTER the picked date: the day the Zakat year begins is not itself
     * a Zakat day — the first one is a full Hijri year later.
     */
    public function nextZakatDay(int $month, int $day, CarbonImmutable $picked, CarbonImmutable $today): CarbonImmutable
    {
        $from = $picked->startOfDay()->addDay();

        return $this->calendar->nextHijriDate($month, $day, $from > $today ? $from : $today);
    }

    /** @param list<int|string> $remindDays */
    public function save(User $user, CarbonImmutable $picked, array $remindDays, bool $email): ZakatDay
    {
        $h = $this->calendar->hijriOfDate($picked);
        $days = array_values(array_intersect(self::REMIND_OPTIONS, array_map('intval', $remindDays)));
        rsort($days);

        return ZakatDay::query()->updateOrCreate(['user_id' => $user->getKey()], [
            'picked_date' => $picked->toDateString(),
            'hijri_day' => $h['day'],
            'hijri_month' => $h['month'],
            'remind_days' => $days,
            'email' => $email,
        ]);
    }

    public function remove(User $user): void
    {
        ZakatDay::query()->where('user_id', $user->getKey())->delete();
    }

    /** @return array{notified: int, emailed: int} */
    public function run(?CarbonImmutable $now = null, int $limit = 300): array
    {
        $now ??= CarbonImmutable::now();
        $stats = ['notified' => 0, 'emailed' => 0];
        if (! Features::on('zakat_reminders') || (int) $now->format('G') < self::SEND_FROM_HOUR) {
            return $stats;
        }
        $today = $now->startOfDay();

        $rows = ZakatDay::query()->with('user')
            ->whereHas('user', fn ($q) => $q->where('status', User::STATUS_ACTIVE))
            ->orderBy('id')->get();

        foreach ($rows as $row) {
            if ($stats['notified'] >= $limit) {
                break;
            }
            $next = $this->nextZakatDay($row->hijri_month, $row->hijri_day, $row->picked_date, $today);
            $daysLeft = (int) $today->diffInDays($next);
            if (! in_array($daysLeft, array_map('intval', $row->remind_days ?? []), true)) {
                continue;
            }

            try {
                $sendId = DB::table('zakat_day_sends')->insertGetId([
                    'zakat_day_id' => $row->getKey(), 'due_on' => $next->toDateString(),
                    'days_before' => $daysLeft, 'created_at' => $now,
                ]);
            } catch (QueryException) {
                continue;   // already sent for this year and this choice
            }

            [$title, $line] = $this->copy($next, $daysLeft);
            $url = route('zakat.index');
            $this->notifications->notify($row->user, 'zakat_day', $title, $line, $url, 'zakat_day', (int) $row->getKey());
            $stats['notified']++;

            if (! $row->email || blank($row->user->email)) {
                continue;
            }
            try {
                $t = \App\Support\MailTemplates::compose('zakat.reminder', [
                    'name' => $row->user->name, 'title' => $title, 'when_line' => $this->whenLine($next, $daysLeft),
                ]);
                Mail::to($row->user->email)->send(new ZakatDayReminder($t['headline'], implode("\n\n", $t['lines']), $url, $row->user->name,
                    $t['subject'], $t['button'], $t['footnote']));
                DB::table('zakat_day_sends')->where('id', $sendId)->update(['emailed' => true]);
                $stats['emailed']++;
            } catch (\Throwable $e) {
                // The bell copy exists; a failing mailbox must not stall the sweep or retry forever.
                Log::warning('Zakat day email failed', ['user_id' => $row->user_id, 'error' => $e::class]);
            }
        }

        return $stats;
    }

    /** @return array{0: string, 1: string} [title, line] — Bengali, like every notification on this site. */
    /** "আজ, ১০ রমজান ১৪৪৮, আপনার যাকাত দিবস।" — the {when_line} of the mail template. */
    private function whenLine(CarbonImmutable $next, int $daysLeft): string
    {
        $when = $this->hijriLabel($this->calendar->hijriOfDate($next), 'bn');

        return $daysLeft === 0 ? 'আজ, '.$when.', আপনার যাকাত দিবস।' : $when.' আপনার যাকাত দিবস।';
    }

    private function copy(CarbonImmutable $next, int $daysLeft): array
    {
        $when = $this->hijriLabel($this->calendar->hijriOfDate($next), 'bn');
        $title = $daysLeft === 0 ? 'আজ আপনার যাকাত দিবস' : 'আপনার যাকাত দিবস '.BengaliText::toBengaliDigits((string) $daysLeft).' দিন পর';
        $line = ($daysLeft === 0 ? 'আজ, '.$when.', আপনার যাকাত দিবস।' : $when.' আপনার যাকাত দিবস।')
            .' সেদিন আপনার মালিকানায় থাকা সম্পদ ও দেনার ভিত্তিতে যাকাতের হিসাব হবে। অনুগ্রহ করে সেদিনের হিসাব লিখে যাকাত ক্যালকুলেটরে যাকাতের পরিমাণ নির্ণয় করে নিন।';

        return [$title, $line];
    }

    /** "৫ মার্চ ২০২৭" (Bengali UI) / "5 March 2027". */
    public function dateLabel(CarbonImmutable $date, ?string $locale = null): string
    {
        if (($locale ?? app()->getLocale()) === 'en') {
            return $date->format('j F Y');
        }

        return BengaliText::toBengaliDigits($date->format('j')).' '.CalendarService::GREGORIAN_MONTHS_BN[(int) $date->format('n')]
            .' '.BengaliText::toBengaliDigits($date->format('Y'));
    }

    /** "১০ রমজান" / "10 Ramadan" — the Hijri day and month without the year. */
    public function hijriDayMonth(array $h, ?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'en'
            ? $h['day'].' '.$h['month_name_en']
            : BengaliText::toBengaliDigits((string) $h['day']).' '.$h['month_name'];
    }

    /** @param array{day: int, month: int, year: int, month_name: string, month_name_en: string} $h */
    public function hijriLabel(array $h, ?string $locale = null): string
    {
        if (($locale ?? app()->getLocale()) === 'en') {
            return $h['day'].' '.$h['month_name_en'].' '.$h['year'].' AH';
        }

        return BengaliText::toBengaliDigits((string) $h['day']).' '.$h['month_name'].' '.BengaliText::toBengaliDigits((string) $h['year']).' হিজরি';
    }
}
