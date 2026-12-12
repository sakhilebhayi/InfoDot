<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Business workspace, W1: the switch for the workspace on the signed-in home, registered in development so nothing shows until an
 * administrator makes it available in the platform catalogue.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'workspace',
            'name' => 'Business workspace on the home page',
            'description' => "The signed-in home as the business workspace: where the business stands, its next steps, today's work, customers waiting, processes in progress and its Dot platforms by purpose.",
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'workspace')->delete();
    }
};
