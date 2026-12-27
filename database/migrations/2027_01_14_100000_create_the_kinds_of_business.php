<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Guided onboarding G1: what kind of business a company says it is, and the switch for the journey that follows from it. The switch is
 * registered in development, so nothing changes for anybody until an administrator makes it available in the platform catalogue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_kinds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            // A key of database/journey/kinds.php; null when the kind was not in the list, with what the person typed in words.
            $table->string('kind', 60)->nullable();
            $table->boolean('main')->default(false);
            $table->string('words', 120)->nullable();
            // users.id is an unsigned int here.
            $table->unsignedInteger('chosen_by')->nullable();
            $table->foreign('chosen_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['team_id', 'kind']);
        });

        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'journey_fit',
            'name' => 'A journey that fits the kind of business',
            'description' => 'The business journey leaves out what does not apply to the kind of business, starts at the level the business is at, and says what must, should or may be done and why.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'journey_fit')->delete();
        Schema::dropIfExists('business_kinds');
    }
};
