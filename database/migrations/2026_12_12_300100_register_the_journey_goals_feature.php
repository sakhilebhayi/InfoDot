<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Business journey, Phase E: the switch for business goals, registered in development so nothing shows until an administrator
 * makes it available in the platform catalogue (and only where the journey desk is open too).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'journey_goals',
            'name' => 'Business goals',
            'description' => 'Goals with a target, a date and an owner, linked to the processes that support them, with progress entered by hand and kept.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_goals')->delete();
    }
};
