<?php

namespace App\Console\Commands;

use App\Services\Security\AdvisoryCheckService;
use Illuminate\Console\Command;

class CheckSecurityAdvisories extends Command
{
    protected $signature = 'security:check-advisories';

    protected $description = 'Check installed PHP packages against public security advisories and alert super admins about new ones';

    public function handle(AdvisoryCheckService $service): int
    {
        $result = $service->run();
        if ($result === null) {
            $this->warn('Advisory list could not be fetched; will retry on the next run.');

            return self::SUCCESS;
        }

        $this->info("Checked {$result['checked']} packages: {$result['affecting']} affected, {$result['new']} newly reported.");

        return self::SUCCESS;
    }
}
