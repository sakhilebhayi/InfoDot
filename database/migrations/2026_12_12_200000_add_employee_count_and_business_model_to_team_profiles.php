<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Business journey, Phase D (part 1): two facts the process recommendations need, asked of the business and never worked out for it: how
 * many people it employs, and whether it sells to other businesses, to the public, or both. Both start empty for every business; nothing
 * existing is changed (merging the two size fields waits for the owner's approval).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_profiles', function (Blueprint $table) {
            $table->unsignedInteger('employee_count')->nullable()->after('size_band');
            $table->string('business_model', 20)->nullable()->after('employee_count');
        });
    }

    public function down(): void
    {
        Schema::table('team_profiles', function (Blueprint $table) {
            $table->dropColumn(['employee_count', 'business_model']);
        });
    }
};
