<?php

namespace App\Services\Live;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\SettingService;

/** When reminder emails of live classes go out (owner 2026-12-24): any number of times up to MAX, each so long before the class, and as it begins. */
class LiveReminderSchedule
{
    public const MAX = 5;

    public const MIN_MINUTES = 10;

    public const MAX_MINUTES = 10080;   // 7 days

    /** What one unit of the form is in minutes. */
    public const UNITS = ['minute' => 1, 'hour' => 60, 'day' => 1440];

    public function __construct(private readonly SettingService $settings, private readonly AuditLogger $audit) {}

    /** Minutes before the class, the earliest first. @return list<int> */
    public function before(): array
    {
        return $this->clean(explode(',', (string) $this->settings->get('live_mail_before')));
    }

    public function atStart(): bool
    {
        return (bool) $this->settings->get('live_mail_start');
    }

    /** @param  list<int>  $before */
    public function save(array $before, bool $atStart, User $by): void
    {
        $old = $this->facts();
        $this->settings->set(['live_mail_before' => implode(',', $this->clean($before)), 'live_mail_start' => $atStart], $by);
        $this->audit->log('settings.live_reminders_updated', null, $old, $this->facts(), $by);
    }

    /** The saved times as the form shows them. @return list<array{value: int, unit: string}> */
    public function rows(): array
    {
        return array_map(function (int $minutes) {
            $unit = $minutes % 1440 === 0 ? 'day' : ($minutes % 60 === 0 ? 'hour' : 'minute');

            return ['value' => intdiv($minutes, self::UNITS[$unit]), 'unit' => $unit];
        }, $this->before());
    }

    /** One line for the class forms: "১ দিন আগে, ১ ঘণ্টা আগে, ক্লাস শুরু হলে"; null = no email at all. */
    public function summary(): ?string
    {
        $parts = array_map(fn (int $m) => __('live.mail_before', ['time' => self::span($m)]), $this->before());
        if ($this->atStart()) {
            $parts[] = __('live.mail_at_start');
        }

        return $parts === [] ? null : implode(', ', $parts);
    }

    /** "১ দিন ২ ঘণ্টা", "১ ঘণ্টা ৩০ মিনিট". */
    public static function span(int $minutes): string
    {
        $parts = [];
        foreach (array_reverse(self::UNITS) as $unit => $size) {
            if ($n = intdiv($minutes, $size)) {
                $parts[] = trans_choice('live.span_'.$unit, $n, ['n' => bn($n)]);
                $minutes -= $n * $size;
            }
        }

        return implode(' ', $parts);
    }

    /** @return list<int> */
    private function clean(array $minutes): array
    {
        $minutes = array_unique(array_filter(array_map('intval', $minutes), fn (int $m) => $m >= self::MIN_MINUTES && $m <= self::MAX_MINUTES));
        rsort($minutes);

        return array_slice($minutes, 0, self::MAX);
    }

    private function facts(): array
    {
        return ['minutes_before' => implode(', ', $this->before()), 'at_start' => $this->atStart()];
    }
}
