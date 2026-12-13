<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Services\Brains\Brains;
use App\Services\Brains\BrainsKnowledge;
use Illuminate\Console\Command;

/**
 * Queues everything the Dot.Brains pilot companies have adopted and verified, for connect:flush-events to send. Run once at
 * switch-on, when a company joins the pilot, or to retry what was parked. Safe to run again.
 */
class SyncBrainsKnowledge extends Command
{
    protected $signature = 'brains:sync-knowledge {--company= : one company by uuid}';

    protected $description = 'Queue the adopted procedures and verified solutions of the Dot.Brains pilot companies';

    public function handle(BrainsKnowledge $knowledge): int
    {
        if (! Brains::enabled()) {
            $this->warn('Dot.Brains is switched off (BRAINS_ENABLED and BRAINS_URL); nothing queued.');

            return self::SUCCESS;
        }

        $uuids = $this->option('company') ? [(string) $this->option('company')] : (array) config('connect.companions.brain.pilot_companies', []);
        $total = 0;

        foreach (Team::whereIn('uuid', $uuids)->where('personal_team', false)->get() as $team) {
            $queued = $knowledge->backfill($team);
            $total += $queued;
            $this->line($team->name.': '.$queued.' queued');
        }

        $this->info($total.' change(s) queued; connect:flush-events sends them a few at a time.');

        return self::SUCCESS;
    }
}
