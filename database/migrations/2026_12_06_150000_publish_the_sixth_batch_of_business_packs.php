<?php

use App\Models\BusinessPack;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * R-76: the owner asked on 2026-12-06 for the sixth batch to be published when it was done ("merge and publish all when they're done"). Each pack
 * passed the batch's checks, every cited address answered on that date, and where a trade needs a licence, registration or qualification the
 * early steps are getting it and the reader is told not to trade before then. Points that could not be confirmed are said in the pack, with the
 * authority to ask. Only packs still in review are touched, so a pack a reviewer has withdrawn stays withdrawn. Not loaded or published in tests.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        $slugs = [];
        foreach ((array) glob(database_path('earn/packs_batch6_*.php')) as $path) {
            $slugs = array_merge($slugs, array_keys((array) require $path));
        }

        DB::table('business_packs')->whereIn('slug', $slugs)->where('status', BusinessPack::IN_REVIEW)->update([
            'status' => BusinessPack::PUBLISHED,
            'reviewed_at' => now(),
            'review_note' => 'Published on the owner\'s instruction on 6 December 2026 after the batch checks: followable steps, licence and registration steps first where a trade needs them, cited sources that answered, prices as examples, no income promise.',
            'published_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Published packs are content: an administrator withdraws a pack from its page, a rollback never does.
    }
};
