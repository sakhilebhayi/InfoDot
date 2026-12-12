<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Commercial readiness C4: the switch for the business billing page, registered in development so nothing shows until an
 * administrator makes it available in the platform catalogue.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'billing_page',
            'name' => 'Billing page',
            'description' => 'A read-only billing page for each business: its plan, users included and in use, renewal dates, platform plans, and payments with their invoices from Dot.Finance. No pay buttons.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'billing_page')->delete();
    }
};
