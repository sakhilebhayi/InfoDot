<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Digital office, O1: an item may say what kind of work it is (overdue, an approval, a reply owed) and when it is due, so the office can
 * order work across platforms by deadline; and each platform's latest report may carry a few summary figures for its card ("Active
 * projects 4"), each with who may see it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_activities', function (Blueprint $table) {
            $table->string('kind', 20)->nullable()->after('priority');
            $table->date('due_on')->nullable()->after('kind');
        });

        Schema::table('platform_activity_feeds', function (Blueprint $table) {
            $table->json('summary')->nullable()->after('reported_at');
        });
    }

    public function down(): void
    {
        Schema::table('platform_activity_feeds', function (Blueprint $table) {
            $table->dropColumn('summary');
        });

        Schema::table('platform_activities', function (Blueprint $table) {
            $table->dropColumn(['kind', 'due_on']);
        });
    }
};
