<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Business journey, Phase C1: a finished step says how it was finished (done by a person, verified on a Dot platform, or not needed for this
 * business), and a step that needs the owner's sign-off can be put to them by the person who did the work. Steps finished before this have
 * no outcome and read as before: done, or verified when their platform reported them done.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('process_run_steps', function (Blueprint $table) {
            $table->string('outcome', 20)->nullable()->after('done_at');
            // users.id is an unsigned int here, as done_by and assignee_id are.
            $table->unsignedInteger('sign_off_asked_by')->nullable()->after('outcome');
            $table->foreign('sign_off_asked_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('sign_off_asked_at')->nullable()->after('sign_off_asked_by');
        });
    }

    public function down(): void
    {
        Schema::table('process_run_steps', function (Blueprint $table) {
            $table->dropForeign(['sign_off_asked_by']);
            $table->dropColumn(['outcome', 'sign_off_asked_by', 'sign_off_asked_at']);
        });
    }
};
