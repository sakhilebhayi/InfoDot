<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The management page of InfoDot itself, stage M1 (owner brief, 2027-01-01). Two small records: what the official account decided about
 * following somebody up (one row per decision, so it is its own history, gone with the member's account), and the day an account was closed
 * (a date and nothing else). The switch is registered in development; the next migration opens it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_follow_ups', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');   // users.id is an unsigned INT
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('stage', 20);
            $table->string('status', 20);
            $table->unsignedInteger('set_by')->nullable();
            $table->foreign('set_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'id']);
        });

        Schema::create('account_closures', function (Blueprint $table) {
            $table->id();
            $table->date('closed_on')->index();
        });

        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'manage_infodot',
            'name' => 'Managing InfoDot',
            'description' => 'The page that tells the official InfoDot account how InfoDot is doing, what needs attention and who to follow up. Only the official account can open it, whatever the state of this switch.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'manage_infodot')->delete();
        Schema::dropIfExists('account_closures');
        Schema::dropIfExists('member_follow_ups');
    }
};
