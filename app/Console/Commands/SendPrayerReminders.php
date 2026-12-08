<?php

namespace App\Console\Commands;

use App\Services\Push\PrayerReminderService;
use Illuminate\Console\Command;

class SendPrayerReminders extends Command
{
    protected $signature = 'prayers:remind';

    protected $description = 'Queue prayer-time reminders for students who switched them on';

    public function handle(PrayerReminderService $reminders): int
    {
        $this->info('Prayer reminders queued: '.$reminders->run());

        return self::SUCCESS;
    }
}
