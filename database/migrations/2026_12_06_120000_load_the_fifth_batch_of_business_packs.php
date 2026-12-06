<?php

use App\Support\Earn\PackDrafts;
use Illuminate\Database\Migrations\Migration;

/**
 * R-76: the fifth batch of business packs, asked for by the owner on 2026-12-06 ("as many ideas as you can get, all real, and followable using
 * InfoDot and the ecosystem"). Each pack was drafted from sources opened on that date and tells the reader, in its steps, what to do with InfoDot
 * and the live Dot platforms. They arrive in the review queue and are not published here: a reviewer reads each one first, as the packs page says.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Earlier tests count the packs of the first four batches; this batch has its own test, which loads the files itself.
        if (app()->environment('testing')) {
            return;
        }

        foreach ((array) glob(database_path('earn/packs_batch5_*.php')) as $path) {
            PackDrafts::load((string) $path);
        }
    }

    public function down(): void
    {
        // Drafts in the review queue are content: a reviewer withdraws them, a rollback never deletes them.
    }
};
