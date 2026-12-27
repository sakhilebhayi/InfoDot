<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Guided onboarding G2: the switch for joining in five short screens. Registered in development, so nothing changes for anybody until an
 * administrator makes it available in the platform catalogue.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'joining',
            'name' => 'Joining in five short screens',
            'description' => 'A new person says what brings them here, what kind of business it is, what it is called and where it is now, and ends on the first step of their business journey. Needs the journey that fits the kind of business.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'joining')->delete();
    }
};
