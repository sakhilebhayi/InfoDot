<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Business Operating System R5: the one list of decisions, registered in development, so nothing shows until an administrator makes it available. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'decisions',
            'name' => 'Decisions',
            'description' => 'What waits for a person\'s decision in one list: process approvals, sign-offs, appointment requests and what the Dot platforms report.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'decisions')->delete();
    }
};
