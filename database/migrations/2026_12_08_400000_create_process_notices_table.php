<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Knowledge to execution Phase 3 (Dot.Notify): the reminders InfoDot asks Dot.Notify to email for process steps, one row
 * per reminder. The key is unique (and is Dot.Notify's idempotency key), so a reminder is asked for once however often
 * the scan runs; a row that could not be delivered is tried again with growing delays, never dropped silently.
 *
 * users.id is a 32-bit key here, so user columns match it rather than using foreignId.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('process_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('step_id')->constrained('process_run_steps')->cascadeOnDelete();
            $table->string('event', 40);
            $table->unsignedInteger('recipient_id')->nullable();
            $table->foreign('recipient_id')->references('id')->on('users')->nullOnDelete();
            $table->string('idempotency_key', 120)->unique();
            $table->json('data');
            $table->string('status', 12)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();

            $table->index(['status', 'next_attempt_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('process_notices');
    }
};
