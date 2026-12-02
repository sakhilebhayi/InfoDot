<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R-76 P2: ready-made business packs (reviewed before anyone sees them), people's ratings and suggestions for them, and idea-finder results a
 * person chose to save. users.id is INT UNSIGNED (`increments`), so user references are too.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('business_packs')) {
            Schema::create('business_packs', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 80)->unique();
                $table->string('title', 120);
                $table->string('offer', 400);
                $table->text('who_buys');
                $table->text('price_note');
                $table->text('needs');
                $table->text('first_customer');
                $table->text('templates');
                $table->text('legal_tax');
                $table->text('first_1000');
                $table->string('starts_with', 16);          // phone, laptop, skill
                $table->unsignedInteger('budget_cents')->default(0);
                $table->unsignedTinyInteger('hours_per_week')->default(3);
                $table->string('place', 16);                // online, local, both
                $table->json('skills');
                $table->json('enjoys');
                $table->json('tools');
                $table->string('status', 16)->default('in_review')->index();   // in_review, published, withdrawn
                $table->unsignedInteger('drafted_by_user_id')->nullable();
                $table->foreign('drafted_by_user_id')->references('id')->on('users')->nullOnDelete();
                $table->unsignedInteger('reviewed_by_user_id')->nullable();
                $table->foreign('reviewed_by_user_id')->references('id')->on('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_note')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->unsignedInteger('version')->default(1);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('business_pack_ratings')) {
            Schema::create('business_pack_ratings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('business_pack_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->unsignedTinyInteger('score');
                $table->timestamps();
                $table->unique(['business_pack_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('business_pack_suggestions')) {
            Schema::create('business_pack_suggestions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('business_pack_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('user_id')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
                $table->text('suggestion');
                $table->string('status', 16)->default('open');   // open, used, dismissed
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('idea_finder_results')) {
            Schema::create('idea_finder_results', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->json('answers');
                $table->json('pack_slugs');
                $table->timestamp('created_at');
            });
        }
    }

    public function down(): void
    {
        foreach (['idea_finder_results', 'business_pack_suggestions', 'business_pack_ratings', 'business_packs'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
