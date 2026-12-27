<?php

use App\Support\Departments;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Business Operating System R1: a business's departments, who is in each, and the department a process or goal belongs to. A process copied
 * from a library template takes that template's department; every other one stays empty ("Not placed yet") for the owner to place. The
 * feature is registered in development, so nothing shows until an administrator makes it available.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            // The key in config/departments.php.
            $table->string('key', 30);
            // What the business calls it, when that differs from the list.
            $table->string('name', 60)->nullable();
            $table->boolean('enabled')->default(true);
            // The key of the department it is run inside of, if any.
            $table->string('joined_to', 30)->nullable();
            $table->boolean('private')->default(false);
            $table->timestamps();

            $table->unique(['team_id', 'key']);
        });

        Schema::create('business_department_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained('business_departments')->cascadeOnDelete();
            // users.id is an unsigned int here.
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->boolean('is_head')->default(false);
            $table->timestamps();

            $table->unique(['department_id', 'user_id']);
        });

        Schema::table('business_processes', function (Blueprint $table) {
            $table->string('department', 30)->nullable()->index();
        });
        Schema::table('business_goals', function (Blueprint $table) {
            $table->string('department', 30)->nullable()->index();
        });

        foreach (Departments::all() as $key => $department) {
            $templates = DB::table('process_templates')->whereIn('slug', $department['processes'])->pluck('id');
            DB::table('business_processes')->whereIn('source_template_id', $templates)->update(['department' => $key]);
        }

        DB::table('platform_features')->insertOrIgnore([
            'platform_key' => 'infodot',
            'key' => 'departments',
            'name' => 'Departments',
            'description' => 'A business switches on the departments it has, says who works in each and who heads it, and keeps a department private when it needs to.',
            'kind' => 'free',
            'state' => 'development',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'departments')->delete();

        foreach (['business_processes', 'business_goals'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['department']);
                $table->dropColumn('department');
            });
        }

        Schema::dropIfExists('business_department_people');
        Schema::dropIfExists('business_departments');
    }
};
