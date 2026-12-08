<?php

namespace App\Services\Push;

use App\Models\User;
use App\Services\Calendar\PrayerTimeService;
use App\Support\Features;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Prayer-time reminders (owner 2026-12-08): when a prayer's time begins (computed offline by PrayerTimeService for
 * the site's location), every student who switched reminders on (amol page) and allowed push gets one push linking
 * to the amol page. Run every minute; each prayer fires once a day (cache guard), and only within its first
 * 10 minutes, so a missed minute never sends a stale reminder hours later.
 */
class PrayerReminderService
{
    public const PRAYERS = ['fajr', 'zuhr', 'asr', 'maghrib', 'isha'];

    public function __construct(private readonly PrayerTimeService $times, private readonly PushService $push) {}

    /** @return int students queued */
    public function run(?CarbonImmutable $now = null): int
    {
        if (! Features::on('prayer_reminders') || ! Features::on('push')) {
            return 0;
        }
        $now ??= CarbonImmutable::now();
        $count = 0;

        foreach ($this->times->timesFor($now) as $prayer => $at) {
            if (! in_array($prayer, self::PRAYERS, true) || $now->lt($at) || $now->gte($at->addMinutes(10))) {
                continue;
            }
            if (! Cache::add('prayer-reminder:'.$at->format('Y-m-d').':'.$prayer, true, now()->addDay())) {
                continue;
            }
            $title = __('amol.reminder_title', ['prayer' => __('amol.group_'.$prayer)]);
            $body = __('amol.reminder_body');
            User::query()->students()->where('status', User::STATUS_ACTIVE)->where('prayer_reminders', true)
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('push_subscriptions')->whereColumn('push_subscriptions.user_id', 'users.id'))
                ->select('users.id')->chunkById(500, function ($students) use ($title, $body, $prayer, &$count) {
                    foreach ($students as $s) {
                        $this->push->queue((int) $s->id, $title, $body, route('student.amol.index'), 'prayer:'.$prayer);
                        $count++;
                    }
                });
        }

        return $count;
    }
}
