<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The journey's knowledge categories as topics. Existing topics with the same slug are left exactly as they are.
        $order = 200;
        foreach (config('journey.knowledge') as $slug => $meta) {
            if (! DB::table('topics')->where('slug', $slug)->exists()) {
                DB::table('topics')->insert(['slug' => $slug, 'name' => $meta['name'], 'description' => mb_substr($meta['about'], 0, 255), 'active' => true, 'sort_order' => $order, 'created_at' => now(), 'updated_at' => now()]);
            }
            $order++;
        }

        Schema::create('saved_solutions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('solution_id');
            $table->string('status', 8)->default('saved'); // saved | done
            $table->timestamp('done_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'solution_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('solution_id')->references('id')->on('solutions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_solutions');
        DB::table('topics')->whereIn('slug', array_keys(config('journey.knowledge')))->delete();
    }
};
