<?php

namespace App\Console\Commands;

use App\Services\Media\UploadMirror;
use Illuminate\Console\Command;

class SyncUploads extends Command
{
    protected $signature = 'uploads:sync';

    protected $description = 'Keep a lasting copy (R2) of every uploaded picture that does not have one yet';

    public function handle(UploadMirror $mirror): int
    {
        if (! $mirror->active()) {
            $this->warn('No lasting copy: not in production, or the audio storage (R2) is not set up.');

            return self::SUCCESS;
        }
        $this->info('Copied: '.$mirror->sync((string) config('filesystems.disks.public.root')));

        return self::SUCCESS;
    }
}
