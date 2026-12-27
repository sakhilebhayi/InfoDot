<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Business journey, Phase C4: a question asked from a process step ("I'm stuck") remembers the step it came from. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->foreignId('process_run_step_id')->nullable()->after('team_id')->constrained('process_run_steps')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('process_run_step_id');
        });
    }
};
