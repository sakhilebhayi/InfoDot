<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R-80: what the homepage does for its visitors, as daily counts. One row per day and event; nothing about a visitor is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('homepage_events', function (Blueprint $table): void {
            $table->id();
            $table->date('day');
            $table->string('event', 40);
            $table->unsignedInteger('count')->default(0);
            $table->unique(['day', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('homepage_events');
    }
};
