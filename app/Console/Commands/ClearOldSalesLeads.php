<?php

namespace App\Console\Commands;

use App\Services\Enquiries\SalesPipeline;
use Illuminate\Console\Command;

/** Removes the personal details from leads added by hand that have not changed for the period the page promises (config enquiries.lead_months). */
class ClearOldSalesLeads extends Command
{
    protected $signature = 'enquiries:clear-old-leads';

    protected $description = 'Remove the personal details from sales leads that have not changed for a long time (POPIA)';

    public function handle(SalesPipeline $sales): int
    {
        $this->info('Cleared: '.$sales->clearOld());

        return self::SUCCESS;
    }
}
