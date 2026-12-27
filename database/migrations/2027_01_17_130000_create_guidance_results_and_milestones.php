<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Guided onboarding G5: whether something worked, and what a business has reached. A result is either about one finished run of a process,
 * which is the business's, or about a solution, which is one person's and goes with their account. A milestone says how it is known. Kept
 * for 24 months (results), or as long as the business (milestones). Registered switched off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guidance_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->nullable()->constrained()->cascadeOnDelete();
            // One answer for a run, whoever gives it; one for a person about a solution.
            $table->unsignedBigInteger('run_id')->nullable()->unique();
            $table->foreign('run_id')->references('id')->on('process_runs')->cascadeOnDelete();
            $table->unsignedBigInteger('step_id')->nullable();
            $table->foreign('step_id')->references('id')->on('process_run_steps')->nullOnDelete();
            $table->unsignedInteger('solution_id')->nullable();
            $table->foreign('solution_id')->references('id')->on('solutions')->cascadeOnDelete();
            // Set only for a person's own answer, which goes with their account. An answer about a run stays, without the name.
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('said_by')->nullable();
            $table->foreign('said_by')->references('id')->on('users')->nullOnDelete();
            $table->string('result', 20);
            $table->string('problem', 500)->nullable();
            // What was offered at once: the kind, name and address of each, so it can be told later what helped.
            $table->json('offered')->nullable();
            $table->timestamps();
            $table->unique(['solution_id', 'user_id']);
            $table->index('updated_at');
        });

        Schema::create('business_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('ref', 40);
            $table->string('title', 255);
            $table->string('known', 20);
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('reached_at');
            $table->unique(['team_id', 'kind', 'ref']);
        });

        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot', 'key' => 'did_it_work', 'name' => 'Did it work, milestones and full history',
            'description' => 'Asks whether a finished process or a saved solution worked, offers help at once when it did not, and keeps the business’s milestones and its whole history.',
            'kind' => 'free', 'state' => 'development', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'did_it_work')->delete();
        Schema::dropIfExists('business_milestones');
        Schema::dropIfExists('guidance_results');
    }
};
