<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R-81 Phase 3: what one company's platforms share with each other. One row per company and pair of platforms, written
 * the first time that pair works for the company: when it was last used, and whether the company has stopped it.
 * Additive; nothing existing is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connect_company_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('caller', 40);
            $table->string('receiver', 40);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            // users.id is a 32-bit key here, so the column matches it rather than using foreignId.
            $table->unsignedInteger('stopped_by')->nullable();
            $table->foreign('stopped_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['team_id', 'caller', 'receiver']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('connect_company_links');
    }
};
