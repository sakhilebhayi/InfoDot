<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Business Operating System R7, part 2: a sales pipeline in the enquiry inbox. Where a possible sale stands, what it may be worth and when, and
 * people who asked in another way (a call, a visit) added by hand. Registered in development, so nothing changes until it is made available.
 */
return new class extends Migration
{
    private const COLUMNS = ['sale_stage', 'sale_value', 'sale_month', 'sale_lost_reason', 'sale_settled_at', 'lead_source', 'lead_name', 'lead_phone', 'lead_email', 'lead_cleared_at'];

    public function up(): void
    {
        Schema::table('enquiries', function (Blueprint $table) {
            // new | contacted | quoted | won | lost, or null when it is not a possible sale. The customer never sees any of this.
            $table->string('sale_stage', 10)->nullable();
            // Whole rand, as the business typed it.
            $table->unsignedBigInteger('sale_value')->nullable();
            $table->date('sale_month')->nullable();
            $table->string('sale_lost_reason', 12)->nullable();
            $table->dateTime('sale_settled_at')->nullable();
            // Set only on a lead the business added itself, and kept for good: it is what tells such a lead from an enquiry somebody sent.
            $table->string('lead_source', 12)->nullable();
            $table->string('lead_name', 120)->nullable();
            // Encrypted by the model.
            $table->text('lead_phone')->nullable();
            $table->text('lead_email')->nullable();
            $table->dateTime('lead_cleared_at')->nullable();
            $table->index(['team_id', 'sale_stage', 'updated_at']);
        });

        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'sales_pipeline',
            'name' => 'Sales pipeline',
            'description' => 'Possible sales in a business inbox have a stage, an expected value and month, and people who asked by phone or in person can be added by hand.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'sales_pipeline')->delete();
        Schema::table('enquiries', fn (Blueprint $table) => $table->dropIndex(['team_id', 'sale_stage', 'updated_at']));
        Schema::table('enquiries', fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }
};
