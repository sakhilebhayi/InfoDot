<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Business navigation N4: the owner switched the one list of work on (2026-12-27), together with its Privacy Policy section.
 * Opening it only changes its state; a row an administrator already moved is left as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'work_list')->where('state', 'development')
            ->update(['state' => 'available', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'work_list')->where('state', 'available')
            ->update(['state' => 'development', 'updated_at' => now()]);
    }
};
