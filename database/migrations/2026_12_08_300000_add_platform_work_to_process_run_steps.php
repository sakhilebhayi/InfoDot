<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Knowledge to execution, Phase 3: a run step can be done on a Dot platform. The step keeps a uuid the platform knows it
 * by (the work's source is `infodot:process-step:<uuid>`, so sending it twice makes one record), the address of the
 * record on the platform, a plain note when the platform refused or could not be reached, and when it last heard.
 * The `platform`, `platform_ref` and `platform_status` columns already exist from Phase 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('process_run_steps', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->unique()->after('id');
            $table->string('platform_url', 500)->nullable()->after('platform_status');
            $table->string('platform_note', 255)->nullable()->after('platform_url');
            $table->unsignedSmallInteger('platform_tries')->default(0)->after('platform_note');
            $table->timestamp('platform_synced_at')->nullable()->after('platform_tries');
            $table->index(['platform', 'platform_status']);
        });
    }

    public function down(): void
    {
        Schema::table('process_run_steps', function (Blueprint $table) {
            $table->dropIndex(['platform', 'platform_status']);
            $table->dropUnique(['uuid']);
            $table->dropColumn(['uuid', 'platform_url', 'platform_note', 'platform_tries', 'platform_synced_at']);
        });
    }
};
