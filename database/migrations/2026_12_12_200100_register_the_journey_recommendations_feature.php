<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Business journey, Phase D: the switch for process recommendations, registered in development so nothing shows until an administrator
 * makes it available in the platform catalogue (and only where the journey desk is open too).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'journey_recommendations',
            'name' => 'Recommended processes',
            'description' => 'Library processes recommended to each business from what it has said about itself, each with the reason, ranked do first, can wait or later.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_recommendations')->delete();
    }
};
