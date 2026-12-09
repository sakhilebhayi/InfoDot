<?php

use App\Support\Processes\ProcessShape;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Business journey, Phase C1: each library template belongs to one of six journey levels. The levels file sets them on templates that have
 * no level yet, so running it again, or a moderator's later choice, is never overwritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('process_templates', function (Blueprint $table) {
            $table->unsignedTinyInteger('journey_level')->nullable()->after('stage')->index();
        });

        foreach (ProcessShape::journeyLevelsBySlug() as $slug => $level) {
            DB::table('process_templates')->where('slug', $slug)->whereNull('journey_level')->update(['journey_level' => ProcessShape::journeyLevel($level)]);
        }
    }

    public function down(): void
    {
        Schema::table('process_templates', function (Blueprint $table) {
            $table->dropIndex(['journey_level']);
            $table->dropColumn('journey_level');
        });
    }
};
