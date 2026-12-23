<?php

namespace App\Console\Commands;

use App\Services\Live\LiveClassNotificationService;
use App\Support\Features;
use Illuminate\Console\Command;

class SendLiveClassNotifications extends Command
{
    protected $signature = 'live:notify';

    protected $description = 'Remind students about live classes that start soon or are open to join';

    public function handle(LiveClassNotificationService $service): int
    {
        if (! Features::on('live_classes')) {
            return self::SUCCESS;
        }
        $done = $service->run();
        $this->info("Notified {$done['notified']}, emailed {$done['emailed']}.");

        return self::SUCCESS;
    }
}
