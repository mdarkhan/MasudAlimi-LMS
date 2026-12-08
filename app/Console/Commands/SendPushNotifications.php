<?php

namespace App\Console\Commands;

use App\Services\Push\PushService;
use Illuminate\Console\Command;

class SendPushNotifications extends Command
{
    protected $signature = 'push:send';

    protected $description = 'Deliver waiting push notifications to phones and computers';

    public function handle(PushService $push): int
    {
        $this->info('Push notifications attempted: '.$push->sendPending());

        return self::SUCCESS;
    }
}
