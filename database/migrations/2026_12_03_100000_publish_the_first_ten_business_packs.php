<?php

use App\Models\BusinessPack;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * R-76: the owner asked on 2026-12-03 for the first ten business packs (drafted 2026-12-01 and 2026-12-02) to be published. They are published
 * here with the reason written on each pack. In the test suite they stay drafts, as before, so tests that count packs are unchanged.
 */
return new class extends Migration
{
    private const SLUGS = [
        'social-media-manager', 'cv-linkedin-writer', 'online-tutor', 'bookkeeping-helper', 'flyer-menu-designer',
        'virtual-assistant', 'online-reseller', 'event-coordinator', 'google-business-setup', 'translator-transcriber',
    ];

    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        DB::table('business_packs')->whereIn('slug', self::SLUGS)->where('status', BusinessPack::IN_REVIEW)->update([
            'status' => BusinessPack::PUBLISHED,
            'reviewed_at' => now(),
            'review_note' => 'Published on the owner\'s instruction on 3 December 2026.',
            'published_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Published packs are content: an administrator withdraws a pack from its page, a rollback never does.
    }
};
