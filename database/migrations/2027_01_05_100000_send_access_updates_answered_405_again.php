<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Access updates a platform answered with 405 were parked as refused. That answer means the platform has no receiver yet, like a 404
 * (App\Services\Platforms\EntitlementOutbox), so they go back in the queue and are recorded that way.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('entitlement_outbox')->whereNull('sent_at')->whereNotNull('failed_at')->where('last_error', 'HTTP 405')
            ->update(['failed_at' => null, 'attempts' => 0, 'next_attempt_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Nothing to undo: the updates are waiting or already recorded.
    }
};
