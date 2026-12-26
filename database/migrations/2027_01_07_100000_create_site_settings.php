<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Site-wide choices the official InfoDot account makes, one row per choice.
 * First: which homepage visitors see. The owner chose the 26-27 November story page on 2026-12-26.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->string('value', 255);
            $table->unsignedInteger('updated_by')->nullable();
            $table->timestamps();
        });

        DB::table('site_settings')->insert(['key' => 'homepage', 'value' => 'story', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('site_settings');
    }
};
