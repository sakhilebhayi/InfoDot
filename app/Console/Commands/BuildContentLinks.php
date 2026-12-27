<?php

namespace App\Console\Commands;

use App\Services\Knowledge\LinkRecord;
use Illuminate\Console\Command;

/** Business navigation N2: rebuilds the record of links from the library. Safe to run again at any time; every deploy runs it. */
class BuildContentLinks extends Command
{
    protected $signature = 'knowledge:links';

    protected $description = 'Rebuild the record of links between questions, guides, processes and platforms from the library';

    public function handle(LinkRecord $record): int
    {
        $counts = $record->rebuild();
        foreach ($counts as $relation => $count) {
            $this->line(sprintf('%-12s %d', $relation, $count));
        }
        $this->info(array_sum($counts).' links stated by the library.');

        return self::SUCCESS;
    }
}
