<?php

use App\Support\Processes\LibraryCorrections;
use Illuminate\Database\Migrations\Migration;

/**
 * "Registering the business" did not say that a company may be registered without a name, or that one application takes up to four.
 * The library's file now does, and this brings the wording to the template already loaded. A text that a reviewer has changed stays as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        LibraryCorrections::apply(database_path('processes/corrections_no_name.php'), database_path('processes/templates_batch1_*.php'));
    }

    public function down(): void
    {
        // The old wording is not brought back: it left out a choice the law allows.
    }
};
