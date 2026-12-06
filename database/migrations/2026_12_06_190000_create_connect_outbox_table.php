<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R-81 Dot Connect: identity and business events waiting to be told to the platforms (a person joined a company,
 * a role changed, a company was renamed or closed, a person switched business). One row per event per platform,
 * written in the same transaction as the change and delivered afterwards, in the shape of `entitlement_outbox`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connect_outbox', function (Blueprint $table) {
            $table->id();
            $table->uuid('event_id');
            $table->string('platform_key', 40);
            $table->string('type', 60);
            // What later events must wait behind: the company the event is about, or the person when there is no company.
            $table->string('order_key', 36);
            $table->json('payload');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'platform_key']);
            $table->index(['sent_at', 'failed_at', 'next_attempt_at'], 'connect_outbox_due');
            $table->index(['platform_key', 'order_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('connect_outbox');
    }
};
