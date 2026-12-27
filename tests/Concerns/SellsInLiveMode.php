<?php

namespace Tests\Concerns;

use App\Models\PlatformCatalogueEvent;
use App\Services\Commercial\CommercialMode;

/**
 * For suites that buy something (licences, seminar tickets, gigs): puts InfoDot in live commercial mode the way an administrator's
 * change does, as an audit row, so those suites keep testing the purchase itself. Preparation mode has its own suite.
 */
trait SellsInLiveMode
{
    protected function goLive(): void
    {
        PlatformCatalogueEvent::create([
            'actor_id' => null, 'subject_type' => CommercialMode::SUBJECT, 'subject_key' => 'mode', 'type' => 'mode_changed',
            'before' => ['mode' => CommercialMode::READY], 'after' => ['mode' => CommercialMode::LIVE], 'reason' => 'Test suite sells in live mode.', 'created_at' => now(),
        ]);
    }
}
