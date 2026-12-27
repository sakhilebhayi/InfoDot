<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Knowledge to execution, Phase 3 (Dot.Forms): a process can be started by a form. The process keeps which form, its
 * title when it was linked, and who linked it (the run is started in that person's name). A run started this way keeps
 * where it came from, and the source is unique, so a copy reported twice starts one run.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_processes', function (Blueprint $table) {
            $table->string('start_form_id', 40)->nullable();
            $table->string('start_form_title', 200)->nullable();
            // users.id is a 32-bit key here, so the column matches it rather than using foreignId.
            $table->unsignedInteger('start_form_linked_by')->nullable();
            $table->foreign('start_form_linked_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['team_id', 'start_form_id']);
        });

        Schema::table('process_runs', function (Blueprint $table) {
            $table->string('source', 120)->nullable()->unique();
            $table->string('source_label', 200)->nullable();
            $table->string('source_url', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('process_runs', function (Blueprint $table) {
            $table->dropUnique(['source']);
            $table->dropColumn(['source', 'source_label', 'source_url']);
        });

        Schema::table('business_processes', function (Blueprint $table) {
            $table->dropIndex(['team_id', 'start_form_id']);
            $table->dropForeign(['start_form_linked_by']);
            $table->dropColumn(['start_form_id', 'start_form_title', 'start_form_linked_by']);
        });
    }
};
