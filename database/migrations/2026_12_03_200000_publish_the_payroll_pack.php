<?php

use App\Models\BusinessPack;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * R-76: the payroll and leave admin pack was held back on 2026-12-02 because its scope depends on SARS's tax practitioner rule. The owner asked on
 * 2026-12-03 for it to be checked and published. It was read in full: it covers leave and working-hours records, worksheets with no tax figures and
 * date reminders; it says in the steps, the agreement outline and the legal notes that the reader does not prepare, complete, submit or advise on
 * tax returns and never uses the employer's SARS login; SARS's tax practitioner page confirms registration is needed for tax-related services.
 * In the test suite it stays a draft, as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        DB::table('business_packs')->where('slug', 'payroll-and-leave-admin-for-small-employers')->where('status', BusinessPack::IN_REVIEW)->update([
            'status' => BusinessPack::PUBLISHED,
            'reviewed_at' => now(),
            'review_note' => 'Read in full and published on the owner\'s instruction on 3 December 2026. Scope: records, reminders and worksheets only; no tax returns or tax advice.',
            'published_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Published packs are content: an administrator withdraws a pack from its page, a rollback never does.
    }
};
