<?php

use App\Support\Processes\LibraryCorrections;
use Illuminate\Database\Migrations\Migration;

/**
 * The trade processes wait for their professional readers and told people to contact forty names, five a day. They now say to visit or ask
 * for an introduction, and to message or phone only people who agreed, so that a reader sees the corrected wording. A text that a reviewer
 * has changed stays as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        LibraryCorrections::apply(database_path('processes/corrections_outreach_trades.php'), database_path('processes/industry_trade_*.php'));
    }

    public function down(): void
    {
        // The old wording is not brought back: it told people to break the law.
    }
};
