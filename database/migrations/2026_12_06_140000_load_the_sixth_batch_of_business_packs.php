<?php

use App\Support\Earn\PackDrafts;
use Illuminate\Database\Migrations\Migration;

/**
 * R-76: the sixth batch of business packs. The owner asked on 2026-12-06 for the ideas not yet covered to be built, as packs or solutions, in a
 * way that lets a reader "follow the steps without being misguided". Where a trade needs a licence, registration or qualification, the pack's
 * early steps are getting it and the reader is told not to trade before then. They arrive in the review queue and are not published here.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Earlier tests count the packs of the first four batches; this batch has its own test, which loads the files itself.
        if (app()->environment('testing')) {
            return;
        }

        foreach ((array) glob(database_path('earn/packs_batch6_*.php')) as $path) {
            PackDrafts::load((string) $path);
        }
    }

    public function down(): void
    {
        // Drafts in the review queue are content: a reviewer withdraws them, a rollback never deletes them.
    }
};
