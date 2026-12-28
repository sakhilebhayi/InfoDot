<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Customer acquisition C7 (owner brief 2026-12-27): the switch for the page that compares what each way of finding customers brought in. Off. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot', 'key' => 'customer_results', 'name' => 'What each way brought you',
            'description' => 'A business compares what each way of finding customers brought in, one question at a time.',
            'kind' => 'free', 'state' => 'development', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'customer_results')->delete();
    }
};
