<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer acquisition C3: one time a business tries a way of finding customers. It belongs to a run of the process that says how, and holds
 * what the business meant to do and what came of it. A possible sale can say which try brought it. Used only behind find_customers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_tries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('run_id')->unique();
            $table->foreign('run_id')->references('id')->on('process_runs')->cascadeOnDelete();
            // The slug of a library process named in database/processes/customer_methods.php.
            $table->string('slug', 120);
            // The plan: a kind of customer (never a person's name), how many people to reach, by when, and whole rand to spend.
            $table->string('who', 160)->nullable();
            $table->unsignedInteger('target')->nullable();
            $table->date('until')->nullable();
            $table->unsignedInteger('budget')->nullable();
            // What came of it. Null is not counted, which is not the same as none.
            $table->unsignedInteger('reached')->nullable();
            $table->unsignedInteger('answered')->nullable();
            $table->unsignedInteger('interested')->nullable();
            $table->unsignedInteger('customers')->nullable();
            $table->decimal('hours', 7, 1)->nullable();
            $table->unsignedInteger('spent')->nullable();
            // Only the owner and administrators give and see it.
            $table->unsignedBigInteger('revenue')->nullable();
            // users.id is an unsigned int here.
            $table->unsignedInteger('counted_by')->nullable();
            $table->foreign('counted_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('counted_at')->nullable();
            $table->timestamps();
            $table->index(['team_id', 'slug']);
        });

        Schema::table('enquiries', function (Blueprint $table) {
            // The run of a way of finding customers that brought this possible sale.
            $table->unsignedBigInteger('brought_by_run_id')->nullable()->index();
            $table->foreign('brought_by_run_id')->references('id')->on('process_runs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('enquiries', function (Blueprint $table) {
            $table->dropForeign(['brought_by_run_id']);
            $table->dropIndex(['brought_by_run_id']);
            $table->dropColumn('brought_by_run_id');
        });
        Schema::dropIfExists('customer_tries');
    }
};
