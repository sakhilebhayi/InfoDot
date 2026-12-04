<?php

namespace App\Console\Commands;

use App\Services\Journey\JourneyMailer;
use Illuminate\Console\Command;

/** R-78 phase 2: sends the journey emails that are due. Off unless JOURNEY_MAIL_ENABLED=true; --dry-run shows what would go without sending. */
class JourneyMailRun extends Command
{
    protected $signature = 'journey:mail {--dry-run : List who would be emailed, send nothing}';

    protected $description = 'Send the journey emails that are due (verification, profile, platforms, team, stalled, gone quiet)';

    public function handle(JourneyMailer $mailer): int
    {
        $dry = (bool) $this->option('dry-run');

        if (! $dry && ! config('journey_mail.enabled')) {
            $this->warn('Journey emails are switched off (JOURNEY_MAIL_ENABLED). Use --dry-run to see what would go.');

            return self::SUCCESS;
        }

        $rows = $mailer->run($dry);
        $this->table(['User id', 'Sequence', 'Step'], array_map(fn ($r) => [$r['user'], $r['sequence'], $r['step']], $rows));
        $this->info(($dry ? 'Would send ' : 'Sent ').count($rows).' email(s).');

        return self::SUCCESS;
    }
}
