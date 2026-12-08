<?php

namespace App\Console\Commands;

use App\Services\Processes\ProcessService;
use App\Services\Processes\StepNotices;
use Illuminate\Console\Command;

/**
 * Knowledge to execution, Phase 1: on the morning a process comes up for review, its owner gets one notice.
 * Phase 3: the same morning run queues the Dot.Notify reminders for steps due tomorrow and steps overdue (sent by
 * processes:sync-work).
 */
class SendProcessReviewReminders extends Command
{
    protected $signature = 'business:process-reviews';

    protected $description = 'Tell process owners that a process has come up for review';

    public function handle(ProcessService $processes, StepNotices $reminders): int
    {
        $this->info('Process review reminders sent: '.$processes->sendReviewReminders());
        $this->info('Step reminders queued for Dot.Notify: '.$reminders->queueDue());

        return self::SUCCESS;
    }
}
