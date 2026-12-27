<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Guided onboarding G4: how often a process comes round and when it does next, and which week's review a person last closed. One row a person
 * and business, so no history of visits builds up. Registered switched off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_processes', function (Blueprint $table) {
            $table->string('repeats', 20)->nullable();
            // The day first chosen, from which every later date is counted.
            $table->date('repeats_from')->nullable();
            $table->date('repeats_next_on')->nullable();
            // Whether it starts by itself, and who said so: it starts in their name, for as long as they may start it.
            $table->boolean('repeats_start')->default(false);
            $table->unsignedInteger('repeats_by')->nullable();
            $table->foreign('repeats_by')->references('id')->on('users')->nullOnDelete();
            $table->index('repeats_next_on');
        });

        Schema::create('week_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->date('week_of');
            $table->unique(['team_id', 'user_id']);
        });

        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot', 'key' => 'the_week', 'name' => 'Repeating work and the weekly review',
            'description' => 'A process can come round every day, week, month or year, and the first visit of a new week opens with a short review. Needs the one list of work.',
            'kind' => 'free', 'state' => 'development', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'the_week')->delete();
        Schema::dropIfExists('week_reviews');
        Schema::table('business_processes', function (Blueprint $table) {
            $table->dropForeign(['repeats_by']);
            $table->dropIndex(['repeats_next_on']);
            $table->dropColumn(['repeats', 'repeats_from', 'repeats_next_on', 'repeats_start', 'repeats_by']);
        });
    }
};
