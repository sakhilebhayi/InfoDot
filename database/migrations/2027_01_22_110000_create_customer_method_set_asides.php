<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Customer acquisition C2: the ways of finding customers a business does not want suggested. Used only on the page behind find_customers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_method_set_asides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            // The slug of a library process named in database/processes/customer_methods.php.
            $table->string('slug', 120);
            // users.id is an unsigned int here.
            $table->unsignedInteger('set_aside_by')->nullable();
            $table->foreign('set_aside_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['team_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_method_set_asides');
    }
};
