<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Business journey, Phase E: goals at the head of the chain. A goal has a target in a unit, a starting figure, a date and an owner; its
 * progress is a figure the owner or a manager enters, and every figure is kept (entries are never edited or deleted). A goal is linked to
 * the library processes that support it, chosen by the business.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_goals', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            // The starter goal it was made from, if any (config/goals.php).
            $table->string('starter', 40)->nullable();
            $table->string('unit', 40);
            $table->decimal('start_value', 14, 2);
            $table->decimal('target_value', 14, 2);
            $table->date('due_on');
            // users.id is an unsigned int here.
            $table->unsignedInteger('owner_id')->nullable();
            $table->foreign('owner_id')->references('id')->on('users')->nullOnDelete();
            $table->string('status', 20)->default('open');
            $table->timestamp('closed_at')->nullable();
            $table->unsignedInteger('closed_by')->nullable();
            $table->foreign('closed_by')->references('id')->on('users')->nullOnDelete();
            $table->string('closed_note', 500)->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['team_id', 'status']);
        });

        Schema::create('business_goal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goal_id')->constrained('business_goals')->cascadeOnDelete();
            $table->decimal('value', 14, 2);
            $table->date('recorded_on');
            $table->string('note', 500)->nullable();
            $table->unsignedInteger('entered_by')->nullable();
            $table->foreign('entered_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['goal_id', 'recorded_on']);
        });

        Schema::create('business_goal_processes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goal_id')->constrained('business_goals')->cascadeOnDelete();
            $table->foreignId('process_template_id')->constrained('process_templates')->cascadeOnDelete();
            $table->unsignedInteger('linked_by')->nullable();
            $table->foreign('linked_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['goal_id', 'process_template_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_goal_processes');
        Schema::dropIfExists('business_goal_entries');
        Schema::dropIfExists('business_goals');
    }
};
