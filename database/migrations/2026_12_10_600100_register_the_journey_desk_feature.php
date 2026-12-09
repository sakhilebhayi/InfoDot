<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Business journey, Phase C: the switch for the journey on the business desk, registered in development so nothing shows until an
 * administrator makes it available in the platform catalogue.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'journey_desk',
            'name' => 'Business journey on the desk',
            'description' => 'The six-level business journey on the signed-in desk: processes to start, steps to complete, links to the Dot platforms and help from other businesses.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_desk')->delete();
    }
};
