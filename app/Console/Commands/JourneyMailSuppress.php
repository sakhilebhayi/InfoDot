<?php

namespace App\Console\Commands;

use App\Models\EmailSuppression;
use Illuminate\Console\Command;

/** Stops the journey emails to one address (a bounce or complaint noted by hand, until bounces arrive automatically). */
class JourneyMailSuppress extends Command
{
    protected $signature = 'journey:suppress {email} {reason=manual : bounce, complaint or manual}';

    protected $description = 'Never send journey emails to this address';

    public function handle(): int
    {
        $reason = in_array($this->argument('reason'), ['bounce', 'complaint', 'manual'], true) ? $this->argument('reason') : 'manual';
        EmailSuppression::updateOrCreate(['email' => mb_strtolower(trim((string) $this->argument('email')))], ['reason' => $reason]);
        $this->info('Added.');

        return self::SUCCESS;
    }
}
