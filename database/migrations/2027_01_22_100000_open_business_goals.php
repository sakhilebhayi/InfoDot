<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Guided onboarding G7: the owner asked for business goals to be switched on (2026-12-28), with their Privacy Policy wording. Opening only
 * changes the state; a row an administrator already moved is left as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->move('development', 'available');
    }

    public function down(): void
    {
        $this->move('available', 'development');
    }

    private function move(string $from, string $to): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_goals')->where('state', $from)
            ->update(['state' => $to, 'updated_at' => now()]);
    }
};
