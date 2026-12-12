<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner, 2026-12-11: Dot.Mines, Dot.Emall, Dot.Ehail and Dot.Auction take payments through Paystack accounts of their own, which are
 * not set up yet. Until they are, each is shown as "Getting ready" and is not opened from InfoDot. An administrator opens one again by
 * setting it to operational on the platform catalogue page. Only a platform that is working now is held; one already under maintenance or
 * not launched is left as it is.
 *
 * Sell what you know became Sell what you do as a service, so its feature row is renamed to match.
 */
return new class extends Migration
{
    private const HELD = ['mines', 'emall', 'ehail', 'auction'];

    public function up(): void
    {
        DB::table('platform_catalogue')->whereIn('key', self::HELD)->whereIn('operational_status', ['operational', 'degraded'])
            ->update(['operational_status' => 'development', 'updated_at' => now()]);

        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'sell_what_you_know')
            ->update(['name' => 'Sell what you do as a service', 'description' => 'A path from a skill to customers who find you in the Business Network and book you online.', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('platform_catalogue')->whereIn('key', self::HELD)->where('operational_status', 'development')
            ->update(['operational_status' => 'operational', 'updated_at' => now()]);

        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'sell_what_you_know')
            ->update(['name' => 'Sell what you know', 'description' => 'A path from helpful answers to paid seminars and Dot.Tutor, with the level needed to charge.', 'updated_at' => now()]);
    }
};
