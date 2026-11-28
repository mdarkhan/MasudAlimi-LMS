<?php

namespace App\Console\Commands;

use App\Services\Feedback\FeedbackFormService;
use Illuminate\Console\Command;

/**
 * "Last chance" bell reminder for feedback forms that close within 24 hours, sent once per
 * deadline to the students who have not answered. Idempotent, run by the scheduler.
 */
class SendFeedbackReminders extends Command
{
    protected $signature = 'feedback:send-reminders';

    protected $description = 'Remind students who have not answered a feedback form that closes within 24 hours';

    public function handle(FeedbackFormService $forms): int
    {
        $this->info('Reminded '.$forms->sendClosingReminders().' student(s).');

        return self::SUCCESS;
    }
}
