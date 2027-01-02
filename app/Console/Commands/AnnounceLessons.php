<?php

namespace App\Console\Commands;

use App\Services\Courses\LessonNoticeService;
use App\Support\Features;
use Illuminate\Console\Command;

class AnnounceLessons extends Command
{
    protected $signature = 'lessons:announce';

    protected $description = 'Tell a course’s students about newly published classes';

    public function handle(LessonNoticeService $service): int
    {
        $this->info('Notified '.(Features::on('lesson_notices') ? $service->run() : 0).'.');

        return self::SUCCESS;
    }
}
