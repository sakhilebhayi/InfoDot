<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Business Guide: the owner switched the guide on (2026-12-26), after question storage and its Privacy Policy section went live.
 * Opening it only changes its state; a row an administrator already moved is left as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'business_guide')->where('state', 'development')
            ->update(['state' => 'available', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'business_guide')->where('state', 'available')
            ->update(['state' => 'development', 'updated_at' => now()]);
    }
};
