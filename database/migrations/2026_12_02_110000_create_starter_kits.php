<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * R-76 P3: starter kits. One row per person and pack: the company the kit set up and which checklist steps the person has ticked. The feature
 * row is `development` until the owner opens it. users.id is INT UNSIGNED (`increments`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('starter_kits')) {
            Schema::create('starter_kits', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
                $table->string('pack_slug', 80);
                $table->json('ticked');
                $table->timestamps();
                $table->unique(['user_id', 'pack_slug']);
            });
        }

        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot', 'key' => 'starter_kits', 'name' => 'Starter kits',
            'description' => 'From a business pack to a business page, a price, enquiries and links into the Dot tools that take a first payment, in one step.',
            'kind' => 'free', 'state' => 'development', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('starter_kits');
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'starter_kits')->delete();
    }
};
