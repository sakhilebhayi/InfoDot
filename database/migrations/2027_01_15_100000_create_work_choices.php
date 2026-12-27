<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Business navigation N4: what a person decided about a line of the one list of work (moved to a date, put first, not for us), with the facts
 * behind the line at that moment, so it can return when they change. `audience` is "team" for a choice that holds for the whole business and
 * "u" with the person's id for a choice of their own. The list is registered switched off: the Privacy wording is approved first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_choices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('audience', 24);
            $table->string('item', 191);
            $table->string('choice', 20);
            $table->date('until')->nullable();
            $table->string('reason', 300)->nullable();
            $table->string('title', 255);
            $table->json('facts');
            // users.id is an unsigned int here. A person's own choices go with their account; one made for the business stays, without the name.
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('chosen_by')->nullable();
            $table->foreign('chosen_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['team_id', 'audience', 'item']);
            $table->index('updated_at');
        });

        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot', 'key' => 'work_list', 'name' => 'One list of work',
            'description' => 'Everything a person can do next in one order, with the reason for each line, and the choice to move it, put it first or set it aside.',
            'kind' => 'free', 'state' => 'development', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'work_list')->delete();
        Schema::dropIfExists('work_choices');
    }
};
