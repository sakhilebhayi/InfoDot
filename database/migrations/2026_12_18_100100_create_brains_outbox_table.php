<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dot.Brains: what a pilot company's adopted processes and verified solutions say, waiting to reach Brains' knowledge store
 * (and what to remove or erase there). One waiting row per company and reference: a newer change replaces an unsent one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brains_outbox', function (Blueprint $table) {
            $table->id();
            $table->uuid('company_uuid');
            $table->string('op', 10); // upsert, remove or erase
            $table->string('ref', 140);
            $table->json('payload')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->useCurrent();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();
            $table->index(['sent_at', 'failed_at', 'next_attempt_at']);
            $table->index(['company_uuid', 'ref']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brains_outbox');
    }
};
