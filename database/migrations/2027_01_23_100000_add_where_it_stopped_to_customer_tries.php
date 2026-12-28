<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Customer acquisition C4: what the business says held a try back, and what it changes when it tries again. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_tries', function (Blueprint $table): void {
            $table->string('stopped_at', 20)->nullable();   // a key of database/processes/customer_stops.php, null while the business did not say
            $table->string('changing', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customer_tries', function (Blueprint $table): void {
            $table->dropColumn(['stopped_at', 'changing']);
        });
    }
};
