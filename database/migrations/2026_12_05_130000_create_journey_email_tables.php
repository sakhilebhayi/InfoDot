<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_active_at')->nullable();
            $table->timestamp('journey_emails_off_at')->nullable();
        });

        // Everyone already here counts as active now, so the "gone quiet" emails start a full period after this goes live and nobody is swept up at once.
        DB::table('users')->update(['last_active_at' => now()]);

        Schema::create('journey_emails', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->string('sequence', 24);
            $table->string('step', 40);
            $table->string('status', 8); // sent | failed
            $table->unsignedTinyInteger('attempts')->default(1);
            $table->string('failure', 120)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'sequence', 'step'], 'journey_emails_once');
            $table->index(['sequence', 'step', 'status']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('email_suppressions', function (Blueprint $table) {
            $table->id();
            $table->string('email', 190)->unique();
            $table->string('reason', 20); // bounce | complaint | manual
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_suppressions');
        Schema::dropIfExists('journey_emails');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['last_active_at', 'journey_emails_off_at']);
        });
    }
};
