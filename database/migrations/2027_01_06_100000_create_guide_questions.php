<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Business Guide (owner decisions 2026-12-23 and 2026-12-26): each question asked of the guide, with the page it was asked on, so
 * InfoDot can see where people get stuck. As the Privacy Policy says, the link to the person (`user_id`) is kept for 30 days and
 * then removed; deleting the account removes it at once. Only the path of the page is kept, never a query string.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guide_questions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('question', 200);
            $table->string('page', 255)->nullable();
            $table->boolean('found')->default(false);
            $table->timestamp('created_at')->nullable();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guide_questions');
    }
};
