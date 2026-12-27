<?php

namespace App\Console\Commands;

use App\Services\Processes\ProcessDocuments;
use App\Services\Processes\StepNotices;
use App\Services\Processes\StepWork;
use Illuminate\Console\Command;

/**
 * Knowledge to execution Phase 3: sends process steps still waiting to reach their Dot platform, then asks each platform
 * about the records still open, so a finished record closes its step even when the platform's own update was lost.
 * Also sends the step reminders waiting for Dot.Notify and the approved procedures waiting for Dot.Files. Scheduled every
 * minute.
 */
class SyncProcessWork extends Command
{
    protected $signature = 'processes:sync-work {--limit=50}';

    protected $description = 'Send waiting process steps, step reminders and procedure documents to their Dot platform, and check the steps still open there';

    public function handle(StepWork $work, StepNotices $reminders, ProcessDocuments $documents): int
    {
        $this->info('Step reminders sent to Dot.Notify: '.$reminders->flush((int) $this->option('limit')));
        $this->info('Procedures saved to Dot.Files: '.$documents->flush((int) $this->option('limit')));

        if (! (bool) config('connect.enabled') || (array) config('connect.work_platforms', []) === []) {
            $this->info('No platform takes process steps; nothing else to do.');

            return self::SUCCESS;
        }

        $sent = $work->sendWaiting((int) $this->option('limit'));
        $changed = $work->reconcile();

        $this->info("Sent {$sent} step(s); {$changed} step(s) changed after the check.");

        return self::SUCCESS;
    }
}
