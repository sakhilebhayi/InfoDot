<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Knowledge to execution, Phase 3 (Dot.Files): an approved process version is saved as the business's procedure
 * document in its Dot.Files library. The process keeps the document's uuid and where it opens (never its content); each
 * approved version keeps whether it reached Dot.Files, for whom it was filed, a plain note when it did not, and which
 * Dot.Files version it became.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_processes', function (Blueprint $table) {
            $table->string('files_document_uuid', 64)->nullable()->after('retired_at');
            $table->string('files_document_url', 500)->nullable()->after('files_document_uuid');
        });

        Schema::table('business_process_versions', function (Blueprint $table) {
            $table->string('files_status', 20)->nullable()->after('approved_at');
            $table->unsignedInteger('files_person_id')->nullable()->after('files_status');
            $table->string('files_note', 255)->nullable()->after('files_person_id');
            $table->unsignedSmallInteger('files_tries')->default(0)->after('files_note');
            $table->unsignedInteger('files_version')->nullable()->after('files_tries');
            $table->timestamp('files_next_try_at')->nullable()->after('files_version');
            $table->foreign('files_person_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['files_status', 'files_next_try_at']);
        });
    }

    public function down(): void
    {
        Schema::table('business_process_versions', function (Blueprint $table) {
            $table->dropIndex(['files_status', 'files_next_try_at']);
            $table->dropForeign(['files_person_id']);
            $table->dropColumn(['files_status', 'files_person_id', 'files_note', 'files_tries', 'files_version', 'files_next_try_at']);
        });

        Schema::table('business_processes', function (Blueprint $table) {
            $table->dropColumn(['files_document_uuid', 'files_document_url']);
        });
    }
};
