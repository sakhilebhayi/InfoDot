<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journey_skips', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->string('stage', 24);
            $table->timestamps();

            $table->unique(['user_id', 'stage']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        // Staff changes to the journey emails. A row overrides the built-in wording or timing for one step (`step` = '*' switches a whole sequence).
        Schema::create('journey_mail_settings', function (Blueprint $table) {
            $table->id();
            $table->string('sequence', 24);
            $table->string('step', 40);
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('after_hours')->nullable();
            $table->string('subject', 120)->nullable();
            $table->string('heading', 120)->nullable();
            $table->text('body')->nullable();
            $table->unsignedInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['sequence', 'step']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journey_mail_settings');
        Schema::dropIfExists('journey_skips');
    }
};
