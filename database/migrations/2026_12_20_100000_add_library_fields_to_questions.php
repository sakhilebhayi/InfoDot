<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The public questions library (owner brief 2026-12-13): a question published from database/knowledge-questions/ carries
 * its entry key, so a second run updates it in place, and the entry's library details (who it is for, the level, where
 * it applies, whether a specialist should review it, and the processes, platforms, solutions and questions it leads to).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->string('seed_key', 120)->nullable()->unique();
            $table->json('library')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropUnique(['seed_key']);
            $table->dropColumn(['seed_key', 'library']);
        });
    }
};
