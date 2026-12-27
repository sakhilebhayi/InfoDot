<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Guided onboarding G6: the homepage that changes with the business. Four settings of the business beside the ones its journey already has,
 * and the switch, registered in development so the page stays as it is until it is opened.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journey_settings', function (Blueprint $table) {
            $table->string('works', 20)->nullable();
            $table->string('home_stage', 20)->nullable();
            $table->string('home_told', 20)->nullable();
            $table->string('home_view', 20)->nullable();
        });

        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'home_stages',
            'name' => 'A homepage that changes with the business',
            'description' => 'The signed-in home of a business follows where it is: starting from a skill, registered or trading, or with more people. Needs the workspace, the journey desk and the one list of work.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'home_stages')->delete();
        Schema::table('journey_settings', fn (Blueprint $table) => $table->dropColumn(['works', 'home_stage', 'home_told', 'home_view']));
    }
};
