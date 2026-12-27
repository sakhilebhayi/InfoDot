<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Knowledge centre (owner 2026-12-15, "Add a view count"): one number per question, how many times its page has been
 * opened. No visitor details are kept; the count is the only analytics the "Most read" list rests on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->unsignedInteger('views')->default(0);
            $table->index('views');
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropIndex(['views']);
            $table->dropColumn('views');
        });
    }
};
