<?php

namespace App\Console\Commands;

use App\Services\Announcements\AnnouncementService;
use Illuminate\Console\Command;

class SendAnnouncementEmails extends Command
{
    protected $signature = 'announcements:send-emails';

    protected $description = 'Send the next small batch of waiting announcement emails';

    public function handle(AnnouncementService $service): int
    {
        $this->info('Attempted '.$service->sendPendingEmails().' announcement email(s).');

        return self::SUCCESS;
    }
}
