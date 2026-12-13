<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner, 2026-12-12: before #594, suspending a business, reinstating one whose year had run out, or re-confirming one after its
 * expiry left its name protected, so it could still flag other businesses. From #594 on, protection follows verification; this
 * ends it for the ones left over. An identity stays protected only while its verification is verified, or verified and being
 * checked again after a change of details. Each one ended gets a line in that business's verification history (no person acted,
 * so no actor). The verification itself is not changed. Running it again finds nothing.
 */
return new class extends Migration
{
    private const STILL_PROTECTED = ['verified', 'under_review'];

    public function up(): void
    {
        $stale = DB::table('verified_identities')
            ->join('business_verifications', 'business_verifications.id', '=', 'verified_identities.business_verification_id')
            ->where('verified_identities.active', true)
            ->whereNotIn('business_verifications.status', self::STILL_PROTECTED)
            ->get(['verified_identities.id', 'business_verifications.id as verification_id', 'business_verifications.team_id', 'business_verifications.status']);

        DB::transaction(function () use ($stale) {
            foreach ($stale as $row) {
                DB::table('verified_identities')->where('id', $row->id)->update(['active' => false, 'updated_at' => now()]);
                DB::table('verification_events')->insert([
                    'business_verification_id' => $row->verification_id,
                    'team_id' => $row->team_id,
                    'actor_id' => null,
                    'event' => 'protection_ended',
                    'from_status' => $row->status,
                    'to_status' => $row->status,
                    'note' => 'Name protection ended because the business is no longer verified (owner decision 2026-12-12).',
                    'created_at' => now(),
                ]);
            }
        });
    }

    /** Protection is not handed back: a reviewer reinstating or re-confirming the business protects it again. */
    public function down(): void {}
};
