<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Guided onboarding G7: which list of the usual week a process was made from, and the switch, registered in development. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_processes', function (Blueprint $table) {
            $table->string('usual', 60)->nullable();
            $table->index(['team_id', 'usual']);
        });

        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot', 'key' => 'usual_week', 'name' => 'The usual week of each kind of business',
            'description' => 'Short lists of the work that comes round every day and week in each kind of business. A business takes up the ones it wants and ticks them off. Needs repeating work and the weekly review.',
            'kind' => 'free', 'state' => 'development', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'usual_week')->delete();
        Schema::table('business_processes', function (Blueprint $table) {
            $table->dropIndex(['team_id', 'usual']);
            $table->dropColumn('usual');
        });
    }
};
