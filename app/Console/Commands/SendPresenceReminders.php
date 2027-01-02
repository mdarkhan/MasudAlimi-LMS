<?php

namespace App\Console\Commands;

use App\Services\Attendance\PresenceReminderService;
use App\Support\Features;
use Illuminate\Console\Command;

class SendPresenceReminders extends Command
{
    protected $signature = 'presence:remind';

    protected $description = 'Remind online students before a class’s attendance closes';

    public function handle(PresenceReminderService $service): int
    {
        $this->info('Notified '.(Features::on('presence') ? $service->run() : 0).'.');

        return self::SUCCESS;
    }
}
