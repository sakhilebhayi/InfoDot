<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Business journey, Phase C3: the Dot platform page a run step opens, copied from the version's step when the run starts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('process_run_steps', function (Blueprint $table) {
            $table->string('platform_action', 60)->nullable()->after('platform_kind');
        });
    }

    public function down(): void
    {
        Schema::table('process_run_steps', function (Blueprint $table) {
            $table->dropColumn('platform_action');
        });
    }
};
