<?php

namespace App\Console\Commands;

use App\Models\SupportAttachment;
use App\Models\SupportEnquiry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Removes enquiries (with their messages and files) a set number of days after they were closed. Personal information is not kept for ever. */
class SupportPrune extends Command
{
    protected $signature = 'support:prune';

    protected $description = 'Remove support enquiries that were closed longer ago than the retention period';

    public function handle(): int
    {
        $days = (int) config('support.retention_days', 730);
        $removed = 0;

        SupportEnquiry::query()->whereNotNull('closed_at')->where('closed_at', '<', now()->subDays($days))->orderBy('id')->chunkById(100, function ($rows) use (&$removed) {
            foreach ($rows as $enquiry) {
                SupportAttachment::where('support_enquiry_id', $enquiry->id)->get()->each(fn (SupportAttachment $a) => Storage::disk('local')->delete($a->path()));
                $enquiry->delete();
                $removed++;
            }
        });

        $this->info("Removed {$removed} closed enquiries.");

        return self::SUCCESS;
    }
}
