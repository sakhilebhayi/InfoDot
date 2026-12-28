<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terms_notices', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id'); // users.id is an unsigned int
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('version', 20);
            $table->timestamp('emailed_at')->nullable();
            $table->date('applies_on');
            $table->timestamp('closed_at')->nullable();
            $table->unique(['user_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terms_notices');
    }
};
