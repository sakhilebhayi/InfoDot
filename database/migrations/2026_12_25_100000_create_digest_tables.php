<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Business Growth Digest, D1 (owner brief 2026-12-15): editions and their sections. An edition is a draft until an administrator
 * approves it. It is published when it is approved and its send time has passed; a draft whose send time passes is skipped, never sent.
 * Nothing in D1 sends to anyone but the editor testing it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('digest_editions', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 160)->unique();
            $table->string('theme', 16);
            $table->string('title', 160);
            $table->text('opening')->nullable();
            $table->string('audience', 160)->nullable();
            $table->timestamp('send_at')->index();
            $table->string('status', 12)->default('draft');
            $table->unsignedInteger('created_by')->nullable();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->unsignedInteger('approved_by')->nullable();
            $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('digest_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('digest_edition_id')->constrained('digest_editions')->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('heading', 160)->nullable();
            $table->text('body')->nullable();
            $table->string('link_url', 500)->nullable();
            $table->string('link_label', 120)->nullable();
            $table->string('source_name', 160)->nullable();
            $table->string('source_url', 500)->nullable();
            $table->timestamps();
            $table->unique(['digest_edition_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('digest_sections');
        Schema::dropIfExists('digest_editions');
    }
};
