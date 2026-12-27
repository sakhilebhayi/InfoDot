<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Business workspace, W4: what the Dot platforms report about a company's work (a task due, an invoice overdue), and when each platform last
 * reported for each company, so the workspace can say when a platform has gone quiet instead of showing old items as current. A platform
 * owns its items: it sends the current set, and InfoDot keeps them until the platform replaces or removes them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_activities', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 40);
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->string('external_id', 100);
            $table->string('audience', 12);
            // users.id is an unsigned integer (increments), so the link must be one too, or MySQL refuses the foreign key.
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('what', 160);
            $table->string('url', 500);
            $table->string('priority', 12)->default('normal');
            $table->timestamp('happened_at');
            $table->timestamps();
            $table->unique(['platform', 'team_id', 'external_id']);
            $table->index(['team_id', 'happened_at']);
        });

        Schema::create('platform_activity_feeds', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 40);
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->timestamp('reported_at');
            $table->unique(['platform', 'team_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_activity_feeds');
        Schema::dropIfExists('platform_activities');
    }
};
