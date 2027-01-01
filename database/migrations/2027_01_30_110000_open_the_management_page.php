<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The owner asked for the management page to be switched on for the official InfoDot account only (2027-01-01). The switch opens it; the page
 * itself refuses everybody else. A row an administrator already moved is left as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'manage_infodot')->where('state', 'development')
            ->update(['state' => 'available', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'manage_infodot')->where('state', 'available')
            ->update(['state' => 'development', 'updated_at' => now()]);
    }
};
