<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Business journey, Phase F: the switch for process insights, registered in development so nothing shows until an
 * administrator makes it available in the platform catalogue.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'journey_insights',
            'name' => 'Process insights',
            'description' => 'How each process actually runs, from the runs, steps and holds the business recorded: time taken, steps late, held up or set aside, with suggestions that name the runs behind them.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_insights')->delete();
    }
};
