<?php

use App\Support\Processes\LibraryCorrections;
use Illuminate\Database\Migrations\Migration;

/**
 * The published entertainment and creative processes told people to message ten strangers a week and to chase those who did not answer.
 * POPIA section 69 asks for consent first, also from a business, and allows one request for it. The library's files now say so, and this
 * brings the new wording to the templates already loaded. A text that a reviewer has changed stays as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        LibraryCorrections::apply(database_path('processes/corrections_outreach.php'), database_path('processes/industry_creative_*.php'));
    }

    public function down(): void
    {
        // The old wording is not brought back: it told people to break the law.
    }
};
