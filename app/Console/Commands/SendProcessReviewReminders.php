<?php

namespace App\Console\Commands;

use App\Services\Processes\ProcessService;
use Illuminate\Console\Command;

/**
 * Knowledge to execution, Phase 1: on the morning a process comes up for review, its owner gets one notice.
 */
class SendProcessReviewReminders extends Command
{
    protected $signature = 'business:process-reviews';

    protected $description = 'Tell process owners that a process has come up for review';

    public function handle(ProcessService $processes): int
    {
        $this->info('Process review reminders sent: '.$processes->sendReviewReminders());

        return self::SUCCESS;
    }
}
