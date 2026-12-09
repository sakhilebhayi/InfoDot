<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Business journey, Phase C1: the setup check. A company says whether it employs people, and for each library process whether it is in
 * place, done informally, not yet done, or not for it. Answers belong to the company, not to the person who gave them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journey_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('employs', 20)->nullable();
            $table->unsignedTinyInteger('chosen_level')->nullable();
            // users.id is an unsigned int here.
            $table->unsignedInteger('updated_by')->nullable();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('journey_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('process_template_id')->constrained()->cascadeOnDelete();
            $table->string('answer', 20);
            $table->string('reason', 300)->nullable();
            $table->unsignedInteger('answered_by')->nullable();
            $table->foreign('answered_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['team_id', 'process_template_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journey_answers');
        Schema::dropIfExists('journey_settings');
    }
};
