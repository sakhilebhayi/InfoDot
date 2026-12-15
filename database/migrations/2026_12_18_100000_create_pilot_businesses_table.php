<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The businesses in the first pilot (market brief, owner 2026-12-15): ten owners walked through one process each, so InfoDot can see
 * where they get stuck. `template_slug` is the process chosen for the business; empty means the one suggested by its stage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pilot_businesses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('team_id')->unique();
            $table->foreign('team_id')->references('id')->on('teams')->cascadeOnDelete();
            $table->string('template_slug', 120)->nullable();
            $table->string('note', 500)->nullable();
            $table->unsignedInteger('added_by')->nullable();
            $table->foreign('added_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pilot_businesses');
    }
};
