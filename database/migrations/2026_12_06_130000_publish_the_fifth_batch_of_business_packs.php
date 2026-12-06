<?php

use App\Models\BusinessPack;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * R-76: the owner asked on 2026-12-06 for the fifth batch of business packs to be published ("Merge and publish all"). Each pack passed the
 * batch's checks (steps a reader can follow, InfoDot and the live Dot platforms named in the steps, cited sources that all answered on that
 * date, prices as examples, no income promise). Where a legal point could not be confirmed the pack tells the reader to ask the authority or
 * keeps them out of the uncertain activity. Only packs still in review are touched, so a pack a reviewer has withdrawn stays withdrawn.
 * In the test suite the batch is not loaded, so nothing is published there.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        $slugs = [];
        foreach ((array) glob(database_path('earn/packs_batch5_*.php')) as $path) {
            $slugs = array_merge($slugs, array_keys((array) require $path));
        }

        DB::table('business_packs')->whereIn('slug', $slugs)->where('status', BusinessPack::IN_REVIEW)->update([
            'status' => BusinessPack::PUBLISHED,
            'reviewed_at' => now(),
            'review_note' => 'Published on the owner\'s instruction on 6 December 2026 after the batch checks: followable steps, cited sources that answered, prices as examples, no income promise.',
            'published_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Published packs are content: an administrator withdraws a pack from its page, a rollback never does.
    }
};
