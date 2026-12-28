<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Business Operating System: the owner asked for departments, decisions, joined departments, customer support requests and the sales pipeline
 * to be switched on (2026-12-28). Opening only changes the state; a row an administrator already moved is left as it is.
 */
return new class extends Migration
{
    private const KEYS = ['departments', 'decisions', 'joined_departments', 'customer_support', 'sales_pipeline'];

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
