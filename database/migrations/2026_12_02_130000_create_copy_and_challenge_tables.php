<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * R-76 P5: Copy a business that works (a verified business's opt-in model, reviewed before publishing, and the people who start one like it)
 * and the 30-day first-income challenge. users.id is INT UNSIGNED (`increments`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('business_models')) {
            Schema::create('business_models', function (Blueprint $table) {
                $table->id();
                $table->foreignId('team_id')->unique()->constrained()->cascadeOnDelete();
                $table->unsignedInteger('submitted_by_user_id')->nullable();
                $table->foreign('submitted_by_user_id')->references('id')->on('users')->nullOnDelete();
                $table->string('headline', 160);
                $table->text('what_they_sell');
                $table->text('startup_costs');
                $table->text('where_they_buy');
                $table->text('first_month');
                $table->text('lessons')->nullable();
                $table->string('status', 16)->default('in_review')->index();   // in_review, published, withdrawn
                $table->unsignedInteger('reviewed_by_user_id')->nullable();
                $table->foreign('reviewed_by_user_id')->references('id')->on('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('business_model_copies')) {
            Schema::create('business_model_copies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('business_model_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('town', 80)->nullable();
                $table->timestamps();
                $table->unique(['business_model_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('challenge_enrolments')) {
            Schema::create('challenge_enrolments', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id')->unique();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->date('started_on');
                $table->json('done');                      // day numbers ticked
                $table->boolean('content_consent')->default(false);
                $table->timestamp('first_income_at')->nullable();
                $table->timestamps();
            });
        }

        foreach ([
            ['copy_a_business', 'Copy a business that works', 'Verified businesses publish how they started, by choice, so someone elsewhere can start the same.'],
            ['first_income_challenge', '30-day first-income challenge', 'One small task a day, from choosing an idea to a first paid job.'],
        ] as [$key, $name, $description]) {
            DB::table('platform_features')->insertOrIgnore(['platform_key' => 'infodot', 'key' => $key, 'name' => $name, 'description' => $description,
                'kind' => 'free', 'state' => 'development', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (['challenge_enrolments', 'business_model_copies', 'business_models'] as $name) {
            Schema::dropIfExists($name);
        }
        DB::table('platform_features')->where('platform_key', 'infodot')->whereIn('key', ['copy_a_business', 'first_income_challenge'])->delete();
    }
};
