<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * R-76 P1: the gig board is a feature of InfoDot in the central feature-control system (R-61), listed as `development` so nothing opens until an
 * administrator moves it to `available` in the platform catalogue. Free to take part in: nobody pays to start.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'gigs',
            'name' => 'Gig board',
            'description' => 'Verified businesses post small paid tasks; people aged 18 or over apply, deliver and are paid through a held payment.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'gigs')->delete();
    }
};
