<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Business Guide G2: the switch for the guide on every signed-in page, registered in development so nothing shows until an
 * administrator makes it available in the platform catalogue.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'business_guide',
            'name' => 'Business Guide',
            'description' => 'A guide on every signed-in page that answers "where do I…" questions from InfoDot\'s own pages, help articles, platforms and processes, and only offers what the person can open.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'business_guide')->delete();
    }
};
