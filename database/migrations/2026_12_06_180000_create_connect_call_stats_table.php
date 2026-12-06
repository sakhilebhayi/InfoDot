<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R-81 Dot Connect: one row per calling platform, receiving platform, kind of token and day, counting the tokens
 * InfoDot issued and refused. It is what the Connections view reads ("who calls whom, when it last worked, what was
 * refused"). Counts only: no person, no company, no token.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connect_call_stats', function (Blueprint $table) {
            $table->id();
            $table->string('caller', 40);
            $table->string('receiver', 40);
            $table->string('kind', 20); // service | on_behalf
            $table->date('day');
            $table->unsignedInteger('issued')->default(0);
            $table->unsignedInteger('refused')->default(0);
            $table->timestamp('last_issued_at')->nullable();
            $table->timestamp('last_refused_at')->nullable();
            $table->string('last_refusal', 60)->nullable();
            $table->timestamps();

            $table->unique(['caller', 'receiver', 'kind', 'day']);
            $table->index('day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('connect_call_stats');
    }
};
