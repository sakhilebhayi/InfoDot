<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * R-76: the owner chose (2026-12-02) to open the Earn parts that hold no money and need no review queue: the idea finder, starter kits, the
 * 30-day challenge, copy a business, and sell what you know. Business packs stay in development until the ten packs are reviewed and published,
 * and the gig board and partner programme stay closed until held payments and their terms are ready. Opening a part only changes its state;
 * a row an administrator already moved is left as it is.
 */
return new class extends Migration
{
    private const OPEN = ['idea_finder', 'starter_kits', 'first_income_challenge', 'copy_a_business', 'sell_what_you_know'];

    public function up(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', self::OPEN)->where('state', 'development')
            ->update(['state' => 'available', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', self::OPEN)->where('state', 'available')
            ->update(['state' => 'development', 'updated_at' => now()]);
    }
};
