<?php

namespace App\Services\Privacy;

use App\Models\EarnerProfile;
use App\Models\Gig;
use App\Models\GigApplication;
use App\Models\GigReport;
use App\Models\PartnerCommission;
use App\Models\User;

/**
 * Removes a person from the gig board when their account is deleted (R-76 P1, POPIA). Deletion is refused while money they are owed or that a
 * business paid for their work is still held (see whyNot), so nobody loses a payout or a refund by leaving. After that, their earner record,
 * applications and the words they wrote are removed; a gig's amounts stay with the business as its own payment record, without the person.
 */
class GigDataEraser
{
    /** Why the account cannot be deleted yet, or null. */
    public function whyNot(User $user): ?string
    {
        $active = Gig::where('earner_user_id', $user->getKey())->whereIn('status', [Gig::AWAITING_PAYMENT, Gig::IN_PROGRESS, Gig::DELIVERED, Gig::DISPUTED])->count();

        if ($active > 0) {
            return 'You are doing '.$active.' gig'.($active === 1 ? '' : 's').' that still hold a payment. Finish them or step away first, so the money reaches the right person.';
        }

        $posted = Gig::whereIn('team_id', $user->ownedTeams()->select('teams.id'))->whereIn('status', [Gig::AWAITING_PAYMENT, ...Gig::HOLDING])->count();

        if ($posted > 0) {
            return 'A business you own has '.$posted.' gig'.($posted === 1 ? '' : 's').' with a payment held or on its way. Finish or settle them first.';
        }

        if (PartnerCommission::where('partner_user_id', $user->getKey())->where('status', PartnerCommission::PAYING)->exists()) {
            return 'A partner commission payout is on its way to you. Delete your account once it has arrived.';
        }

        $unpaid = Gig::where('earner_user_id', $user->getKey())->where('status', Gig::COMPLETED)->whereNull('released_at')->where('release_cents', '>', 0)->count();

        return $unpaid > 0 ? 'A payment for a gig you completed is still on its way to you. Delete your account once it has arrived.' : null;
    }

    public function erase(User $user): void
    {
        EarnerProfile::where('user_id', $user->getKey())->delete();
        GigApplication::where('user_id', $user->getKey())->delete();
        Gig::where('earner_user_id', $user->getKey())->update(['delivery_note' => null, 'delivery_link' => null, 'change_request' => null, 'earner_user_id' => null]);
        GigReport::where('reporter_user_id', $user->getKey())->update(['reason' => '(removed)', 'reporter_user_id' => null]);
    }
}
