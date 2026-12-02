<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R-76: a pack can carry a numbered path from nothing to a first paying customer (`steps`) and the sources behind its legal, tax and money
 * statements (`sources`). Both are optional so the first ten packs read exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_packs', function (Blueprint $table) {
            if (! Schema::hasColumn('business_packs', 'steps')) {
                $table->text('steps')->nullable()->after('offer');
            }
            if (! Schema::hasColumn('business_packs', 'sources')) {
                $table->text('sources')->nullable()->after('first_1000');
            }
        });
    }

    public function down(): void
    {
        Schema::table('business_packs', function (Blueprint $table) {
            $table->dropColumn(['steps', 'sources']);
        });
    }
};
