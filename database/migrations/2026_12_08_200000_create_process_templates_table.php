<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Knowledge to execution, Phase 2: the process template library. A template is reviewed and published the way a business pack is (R-76): it
 * arrives in the review queue, a moderator corrects and publishes it, and nobody sees it before then. A business that uses one gets its own
 * copy as a draft process; the process remembers which template and version it came from, and the two never change each other.
 *
 * users.id is INT UNSIGNED here, so user columns match it rather than using foreignId.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('process_templates', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('title', 120);
            $table->string('function', 40);
            $table->string('maturity', 20);
            $table->string('summary', 400);
            $table->text('purpose')->nullable();
            $table->string('trigger', 255)->nullable();
            $table->text('involved')->nullable();
            $table->text('resources')->nullable();
            $table->text('documents')->nullable();
            $table->text('dot_tools')->nullable();
            $table->text('expected_outcome')->nullable();
            $table->text('measures')->nullable();
            $table->unsignedSmallInteger('review_months')->default(12);
            $table->json('steps');
            $table->text('sources');
            $table->string('based_on', 255)->nullable();
            $table->string('status', 12)->default('in_review');
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('drafted_by_user_id')->nullable();
            $table->foreign('drafted_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedInteger('reviewed_by_user_id')->nullable();
            $table->foreign('reviewed_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 1000)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'function']);
        });

        Schema::table('business_processes', function (Blueprint $table) {
            $table->foreignId('source_template_id')->nullable()->after('source_solution_id')->constrained('process_templates')->nullOnDelete();
            $table->unsignedInteger('source_template_version')->nullable()->after('source_template_id');
        });
    }

    public function down(): void
    {
        Schema::table('business_processes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_template_id');
            $table->dropColumn('source_template_version');
        });

        Schema::dropIfExists('process_templates');
    }
};
