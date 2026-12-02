<?php

namespace App\Console\Commands;

use App\Models\Gig;
use App\Services\Gigs\GigBoard;
use Illuminate\Console\Command;

/**
 * Pays out delivered gigs whose auto-payout window has passed, and retries payouts that could not reach Finance (R-76 P1). Not on the essential
 * cron list: the same happens whenever a gig or a gig list is opened. Add it to config/dot_cron.php `essential` to pay on time without visits.
 */
class GigsReleaseDue extends Command
{
    protected $signature = 'gigs:release-due';

    protected $description = 'Pay out delivered gigs whose auto-payout window has passed';

    public function handle(GigBoard $board): int
    {
        $count = 0;

        Gig::query()->where(fn ($q) => $q->where('status', Gig::DELIVERED)->where('auto_release_at', '<=', now()))
            ->orWhere(fn ($q) => $q->where('status', Gig::COMPLETED)->whereNotNull('release_key')->whereNull('release_sent_at')->whereNull('release_failed_at'))
            ->orderBy('id')->chunkById(100, function ($gigs) use ($board, &$count) {
                $count += $board->releaseDue($gigs);
            });

        $this->info("Paid out $count gig(s).");

        return self::SUCCESS;
    }
}
