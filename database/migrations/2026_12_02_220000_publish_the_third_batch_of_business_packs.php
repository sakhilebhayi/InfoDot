<?php

use App\Models\BusinessPack;
use App\Support\Earn\PackDrafts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * R-76: the third batch of business packs (home baking and catering, spaza and informal trader, guesthouse host, import for resale, handyman,
 * WhatsApp shop, email marketing, outsourced customer service, payroll and leave admin), drafted by the library account from sources opened on
 * 2026-12-02. The owner asked on 2026-12-02 for them to be available, so they are published here, with the reason written on each pack, and the
 * business_packs feature is opened. The first ten packs stay in review. In the test suite the packs arrive as drafts and the feature stays closed,
 * like every earlier batch, so tests that count packs are unchanged.
 */
return new class extends Migration
{
    private const FILES = ['packs_batch3_a.php', 'packs_batch3_b.php', 'packs_batch3_c.php'];

    /** Loaded as a draft but not published: its scope (what an unregistered person may do with payroll returns) needs a tax practitioner's reading first. */
    private const HELD_FOR_REVIEW = ['payroll-and-leave-admin-for-small-employers'];

    public function up(): void
    {
        $slugs = [];
        foreach (self::FILES as $file) {
            $path = database_path('earn/'.$file);
            if (is_file($path)) {
                PackDrafts::load($path);
                $slugs = array_merge($slugs, array_keys((array) require $path));
            }
        }

        if (app()->environment('testing') || $slugs === []) {
            return;
        }

        DB::table('business_packs')->whereIn('slug', array_values(array_diff($slugs, self::HELD_FOR_REVIEW)))->where('status', BusinessPack::IN_REVIEW)->update([
            'status' => BusinessPack::PUBLISHED,
            'reviewed_at' => now(),
            'review_note' => 'Published on the owner\'s instruction on 2 December 2026. Every source was opened and checked on that date.',
            'published_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('platform_features')->where('platform_key', 'infodot')->where('key', 'business_packs')->where('state', 'development')
            ->update(['state' => 'available', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Published packs are content: they are withdrawn from the page by an administrator, never deleted by a rollback.
    }
};
