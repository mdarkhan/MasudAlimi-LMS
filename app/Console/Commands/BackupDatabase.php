<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use App\Support\Features;
use Illuminate\Console\Command;

class BackupDatabase extends Command
{
    protected $signature = 'backup:run {--force : run even if the backups feature is switched off}';

    protected $description = 'Back up the whole database (encrypted) to the R2 bucket and drop copies older than 30 days';

    public function handle(BackupService $backups): int
    {
        if (! Features::on('backups') && ! $this->option('force')) {
            $this->warn('Backups are switched off (Admin → Features).');

            return self::SUCCESS;
        }
        $result = $backups->run($error);
        if ($result === null) {
            $this->error('Backup failed: '.$error);

            return self::FAILURE;
        }
        $this->info("Backed up to {$result['key']} ({$result['size']} bytes).");

        return self::SUCCESS;
    }
}
