<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Business journey, Phase A: the full process shape. Every column is added empty, so an existing process and its runs read exactly as
 * before; a version without a level is Essential, and a step without a level is Essential, so nothing already approved hides a step.
 * Templates get a lifecycle stage mapped from their maturity.
 */
return new class extends Migration
{
    /** The sections a version and a template share. */
    private const TEXTS = ['prerequisites', 'required_information', 'approvers', 'duration', 'common_mistakes', 'completion_criteria'];

    public function up(): void
    {
        Schema::table('business_process_versions', function (Blueprint $table) {
            $table->string('level', 16)->default('essential')->after('status');
            foreach (self::TEXTS as $column) {
                $table->text($column)->nullable();
            }
            $table->text('resources')->nullable();
            $table->text('involved')->nullable();
            $table->text('documents')->nullable();
            $table->json('platforms')->nullable();
            $table->json('indicators')->nullable();
        });

        Schema::table('process_templates', function (Blueprint $table) {
            $table->string('stage', 16)->nullable()->after('maturity');
            foreach (self::TEXTS as $column) {
                $table->text($column)->nullable();
            }
            $table->json('platforms')->nullable();
            $table->json('indicators')->nullable();
            $table->index(['status', 'stage']);
        });

        foreach (['getting_started' => 'start', 'growing' => 'manage', 'established' => 'grow'] as $maturity => $stage) {
            DB::table('process_templates')->where('maturity', $maturity)->whereNull('stage')->update(['stage' => $stage]);
        }
    }

    public function down(): void
    {
        Schema::table('process_templates', function (Blueprint $table) {
            $table->dropIndex(['status', 'stage']);
            $table->dropColumn(['stage', ...self::TEXTS, 'platforms', 'indicators']);
        });

        Schema::table('business_process_versions', function (Blueprint $table) {
            $table->dropColumn(['level', ...self::TEXTS, 'resources', 'involved', 'documents', 'platforms', 'indicators']);
        });
    }
};
