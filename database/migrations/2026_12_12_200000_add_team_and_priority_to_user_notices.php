<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Business workspace, W3: a notice can say which company it is about (only when the person belongs to it) and how much attention it needs,
 * so the workspace can show a company's activity and rank it. Existing notices keep a null company and the normal priority; nothing is
 * rewritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_notices', function (Blueprint $table) {
            $table->foreignId('team_id')->nullable()->after('user_id')->constrained('teams')->nullOnDelete();
            $table->string('priority', 12)->default('normal')->after('kind');
            $table->index(['team_id', 'user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('user_notices', function (Blueprint $table) {
            $table->dropIndex(['team_id', 'user_id', 'created_at']);
            $table->dropConstrainedForeignId('team_id');
            $table->dropColumn('priority');
        });
    }
};
