<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Guided onboarding G3: the switch for "Continue where you stopped". Registered in development, so the one list of work stays as it is for
 * everybody until an administrator makes this available in the platform catalogue.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'continue',
            'name' => 'Continue where you stopped',
            'description' => 'The business desk opens on the step a person was last busy with, and the quiet-week email and the progress page name the same next thing as the list of work. Needs the one list of work.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'continue')->delete();
    }
};
