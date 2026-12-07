<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data capture: what a person typed, beside the standard form the application stored in its place. A row is written
 * only when the two differ, so the original entry can be shown if the stored value is ever questioned.
 * Additive; nothing existing is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('capture_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->nullable()->constrained()->cascadeOnDelete();
            // users.id is a 32-bit key here, so the column matches it rather than using foreignId.
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('form', 60);
            $table->string('field', 80);
            $table->string('typed', 500);
            $table->string('stored', 500);
            $table->timestamp('created_at')->nullable();

            $table->index(['team_id', 'field']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('capture_records');
    }
};
