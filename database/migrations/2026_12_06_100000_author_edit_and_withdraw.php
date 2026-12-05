<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R-79 INF-FUN-001: authors can edit and withdraw their own questions, answers and solutions. `edited_at` marks that the text was changed;
 * `withdrawn_at` takes it off public view the way a moderator's hide does (the author and moderators still see it). Every change is also
 * written to the append-only `content_changes` table, with the text as it was, so a moderator can always see what an edit replaced.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['questions', 'solutions', 'answers'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($table) {
                if (! Schema::hasColumn($table, 'edited_at')) {
                    $t->timestamp('edited_at')->nullable();
                }
                if (! Schema::hasColumn($table, 'withdrawn_at')) {
                    $t->timestamp('withdrawn_at')->nullable();
                }
            });
        }

        if (! Schema::hasTable('content_changes')) {
            Schema::create('content_changes', function (Blueprint $t) {
                $t->id();
                $t->string('subject_type', 120);
                $t->unsignedBigInteger('subject_id');
                $t->unsignedInteger('user_id')->nullable()->index();
                $t->string('action', 20); // edited | withdrawn | reinstated
                $t->longText('before')->nullable(); // JSON: the fields as they were before an edit
                $t->timestamp('created_at')->useCurrent();
                $t->index(['subject_type', 'subject_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_changes');
        foreach (['questions', 'solutions', 'answers'] as $table) {
            if (Schema::hasTable($table)) {
                Schema::table($table, function (Blueprint $t) use ($table) {
                    foreach (['edited_at', 'withdrawn_at'] as $c) {
                        if (Schema::hasColumn($table, $c)) {
                            $t->dropColumn($c);
                        }
                    }
                });
            }
        }
    }
};
