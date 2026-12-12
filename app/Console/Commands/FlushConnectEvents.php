<?php

namespace App\Console\Commands;

use App\Services\Brains\BrainsKnowledge;
use App\Services\Connect\EventOutbox;
use Illuminate\Console\Command;

/** Sends waiting identity and business events to the platforms (R-81). Scheduled every minute; see EventOutbox for the retry rules. */
class FlushConnectEvents extends Command
{
    protected $signature = 'connect:flush-events {--limit=50}';

    protected $description = 'Tell each platform about waiting people and company changes (retries with growing delays)';

    public function handle(EventOutbox $outbox, BrainsKnowledge $brains): int
    {
        if ((bool) config('connect.enabled')) {
            $this->info('Delivered '.$outbox->flush((int) $this->option('limit')).' event(s).');
        } else {
            $this->info('Dot Connect is switched off; nothing to send.');
        }

        // Dot.Brains knowledge changes go after the events (people and company changes come first), a few at a time, so no new
        // cron entry is needed. Nothing is sent while Brains is off.
        $knowledge = $brains->flush();
        if ($knowledge > 0) {
            $this->info('Sent '.$knowledge.' knowledge change(s) to Dot.Brains.');
        }

        return self::SUCCESS;
    }
}
