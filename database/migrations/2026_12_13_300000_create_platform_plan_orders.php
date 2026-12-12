<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Commercial readiness C8: one row per paid platform plan an owner starts buying. Its uuid is the reference Dot.Finance's checkout is
 * idempotent on (as a licence batch's is), so asking again gives the same checkout. It holds what InfoDot priced; nothing here makes a
 * plan paid, only Finance's signed confirmation does.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('platform_plan_orders')) {
            return;
        }

        Schema::create('platform_plan_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->string('platform_key', 40);
            $table->foreignId('plan_id')->constrained('platform_plans');
            $table->string('interval', 10);
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('status', 20); // pending | paid | ended
            // users.id is an unsigned int (increments), so the column must match it for MySQL to accept the key.
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'platform_key', 'status']);
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_plan_orders');
    }
};
