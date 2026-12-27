<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Knowledge to execution, Phase 1: a business's own processes, their versions, the runs that follow them, and a history of
 * every change. Additive; nothing existing is changed.
 *
 *  - business_processes: one per process a business keeps. Points at the version in use once one is approved.
 *  - business_process_versions: a full copy of the process each time it changes. A draft can be edited; an approved
 *    version never changes again, so a later edit becomes the next version.
 *  - process_runs: one time the process is followed, pinned to the version it was started from.
 *  - process_run_steps: that run's steps, copied from the version, with who has each one and when it is due and done.
 *    The platform columns are empty in Phase 1; later phases record the record a Dot platform made for the step.
 *  - business_process_events: who did what and when.
 *
 * users.id is a 32-bit key here, so user columns match it rather than using foreignId.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_processes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('category', 60)->nullable();
            $table->unsignedInteger('owner_id')->nullable();
            $table->foreign('owner_id')->references('id')->on('users')->nullOnDelete();
            $table->string('status', 12)->default('draft');
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->unsignedTinyInteger('review_months')->nullable();
            $table->date('next_review_on')->nullable();
            $table->string('source', 12)->default('scratch');
            $table->unsignedInteger('source_solution_id')->nullable();
            $table->foreign('source_solution_id')->references('id')->on('solutions')->nullOnDelete();
            $table->unsignedInteger('created_by')->nullable();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'status']);
            $table->index(['status', 'next_review_on']);
        });

        Schema::create('business_process_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('process_id')->constrained('business_processes')->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('status', 12)->default('draft');
            $table->string('name', 120);
            $table->string('purpose', 1000)->nullable();
            $table->string('trigger', 255)->nullable();
            $table->string('expected_outcome', 1000)->nullable();
            $table->string('measures', 1000)->nullable();
            $table->json('steps');
            $table->string('change_summary', 500)->nullable();
            $table->unsignedInteger('drafted_by')->nullable();
            $table->foreign('drafted_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedInteger('approved_by')->nullable();
            $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['process_id', 'number']);
        });

        Schema::create('process_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('process_id')->constrained('business_processes')->cascadeOnDelete();
            $table->foreignId('version_id')->constrained('business_process_versions')->cascadeOnDelete();
            $table->string('label', 120)->nullable();
            $table->string('status', 12)->default('open');
            $table->unsignedInteger('started_by')->nullable();
            $table->foreign('started_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'status']);
            $table->index(['process_id', 'status']);
        });

        Schema::create('process_run_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('process_runs')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('title', 160);
            $table->string('instructions', 2000)->nullable();
            $table->string('needs', 500)->nullable();
            $table->string('responsible_role', 12)->nullable();
            $table->boolean('needs_approval')->default(false);
            $table->unsignedInteger('assignee_id')->nullable();
            $table->foreign('assignee_id')->references('id')->on('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->unsignedInteger('done_by')->nullable();
            $table->foreign('done_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('done_at')->nullable();
            $table->string('note', 500)->nullable();
            // Later phases: the Dot platform that holds this step's work, its record and the status it last reported.
            $table->string('platform', 40)->nullable();
            $table->string('platform_ref', 64)->nullable();
            $table->string('platform_status', 24)->nullable();
            $table->timestamps();

            $table->unique(['run_id', 'position']);
            $table->index(['assignee_id', 'done_at']);
        });

        Schema::create('business_process_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('process_id')->constrained('business_processes')->cascadeOnDelete();
            $table->unsignedBigInteger('run_id')->nullable();
            $table->foreign('run_id')->references('id')->on('process_runs')->nullOnDelete();
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('action', 40);
            $table->json('detail')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['process_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_process_events');
        Schema::dropIfExists('process_run_steps');
        Schema::dropIfExists('process_runs');
        Schema::dropIfExists('business_process_versions');
        Schema::dropIfExists('business_processes');
    }
};
