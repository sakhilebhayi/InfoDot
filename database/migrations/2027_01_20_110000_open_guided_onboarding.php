<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Guided onboarding G1 to G5 and G7: the owner asked for all of it to be switched on and approved its Privacy Policy wording (2026-12-28).
 * Opening only changes the state; a row an administrator already moved is left as it is.
 */
return new class extends Migration
{
    private const KEYS = ['journey_fit', 'joining', 'continue', 'the_week', 'usual_week', 'did_it_work'];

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
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', self::KEYS)->where('state', $from)
            ->update(['state' => $to, 'updated_at' => now()]);
    }
};
