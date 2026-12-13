<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dot.Brains: the switch for "Ask about your business", registered in development so nothing shows until an administrator makes it
 * available (and then only for companies on the Brains pilot list).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'brains_ask',
            'name' => 'Ask about your business',
            'description' => 'Questions about the business answered by Dot.Brains from its own InfoDot profile, processes and platform figures, with every claim labelled and every change prepared for a person to approve.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'brains_ask')->delete();
    }
};
