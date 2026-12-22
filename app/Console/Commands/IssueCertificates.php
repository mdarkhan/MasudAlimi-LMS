<?php

namespace App\Console\Commands;

use App\Services\Certificates\CertificateService;
use Illuminate\Console\Command;

class IssueCertificates extends Command
{
    protected $signature = 'certificates:issue-completed';

    protected $description = 'Issue the certificates free courses owe to students who finished, and send waiting certificate mails';

    public function handle(CertificateService $service): int
    {
        $this->info('Issued '.$service->issueOwed().', mailed '.$service->sendPendingMails().'.');

        return self::SUCCESS;
    }
}
