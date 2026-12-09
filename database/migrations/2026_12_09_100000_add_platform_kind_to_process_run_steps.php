<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Knowledge to execution, Phase 3 in Dot.HR: a run step sent to a platform that makes more than one sort of record says
 * which (onboarding or offboarding), copied from the version when the run starts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('process_run_steps', function (Blueprint $table) {
            $table->string('platform_kind', 32)->nullable()->after('platform');
        });
    }

    public function down(): void
    {
        Schema::table('process_run_steps', function (Blueprint $table) {
            $table->dropColumn('platform_kind');
        });
    }
};
