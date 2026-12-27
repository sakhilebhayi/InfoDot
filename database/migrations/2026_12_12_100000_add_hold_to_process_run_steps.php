<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Actionable workflows W5: an unfinished step can be waiting for information or blocked, with the reason, who said so and when. It stays
 * unfinished, so it never counts as done, and it is cleared when the step is done, set aside, or taken off hold.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('process_run_steps', function (Blueprint $table) {
            $table->string('hold', 20)->nullable()->after('sign_off_asked_at');
            $table->string('hold_reason', 500)->nullable()->after('hold');
            // users.id is an unsigned int here, as done_by and assignee_id are.
            $table->unsignedInteger('held_by')->nullable()->after('hold_reason');
            $table->foreign('held_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('held_at')->nullable()->after('held_by');
        });
    }

    public function down(): void
    {
        Schema::table('process_run_steps', function (Blueprint $table) {
            $table->dropForeign(['held_by']);
            $table->dropColumn(['hold', 'hold_reason', 'held_by', 'held_at']);
        });
    }
};
