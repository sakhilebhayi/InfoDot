<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Guided onboarding G6: the owner asked for the homepage by stage to be switched on once it was done (2026-12-27).
 * Opening it only changes its state; a row an administrator already moved is left as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'home_stages')->where('state', 'development')
            ->update(['state' => 'available', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'home_stages')->where('state', 'available')
            ->update(['state' => 'development', 'updated_at' => now()]);
    }
};
