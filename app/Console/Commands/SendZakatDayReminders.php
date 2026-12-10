<?php

namespace App\Console\Commands;

use App\Services\Zakat\ZakatDayService;
use Illuminate\Console\Command;

class SendZakatDayReminders extends Command
{
    protected $signature = 'zakat:send-day-reminders';

    protected $description = 'Bell + email reminders before and on each user\'s Zakat day (Hijri anniversary)';

    public function handle(ZakatDayService $zakatDays): int
    {
        $stats = $zakatDays->run();
        $this->info("Zakat day reminders: {$stats['notified']} notified, {$stats['emailed']} emailed");

        return self::SUCCESS;
    }
}
