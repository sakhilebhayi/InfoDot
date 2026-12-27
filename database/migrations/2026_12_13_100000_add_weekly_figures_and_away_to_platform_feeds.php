<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Digital office, B28 data: each summary figure's last value in each week, so a card can say what it was last week; and who a platform
 * says is away (Dot.HR: on leave until a date), so the People panel can say so.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_figure_weeks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 40);
            $table->string('label', 60);
            $table->date('week_of');
            $table->unsignedBigInteger('count');
            $table->timestamps();
            $table->unique(['team_id', 'platform', 'label', 'week_of']);
        });

        Schema::table('platform_activity_feeds', function (Blueprint $table) {
            $table->json('away')->nullable()->after('summary');
        });
    }

    public function down(): void
    {
        Schema::table('platform_activity_feeds', function (Blueprint $table) {
            $table->dropColumn('away');
        });

        Schema::dropIfExists('platform_figure_weeks');
    }
};
