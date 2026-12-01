<?php

namespace App\Services\Earn;

use App\Models\Gig;
use App\Models\LicenceBatch;
use App\Models\PartnerBusiness;
use App\Models\PartnerCommission;
use App\Models\PartnerProfile;
use App\Models\PlatformPaymentConfirmation;
use App\Models\Team;
use App\Models\User;
use App\Services\Gigs\GigPayments;
use App\Services\Gigs\GigRefused;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Become a Dot partner (R-76 P4). A partner helps local businesses get set up on InfoDot and earns a share of those businesses' real, paid
 * licence payments (owner decision: 20% for 12 months from the first paid payment, after the 30-day hold).
 *
 * Binding rules from the brief: nobody pays to become a partner; commission is earned only on a business's paid licences, never on sign-ups and
 * never on other partners (a partner cannot earn from recruiting partners: a business is linked to one partner, and a partner's own businesses
 * or a business they belong to earn them nothing). A refund before payout reverses the commission. Payouts go through Dot.Finance.
 */
class PartnerProgramme
{
    public function __construct(private readonly GigPayments $payments) {}

    public function profile(User $user): ?PartnerProfile
    {
        return PartnerProfile::where('user_id', $user->getKey())->first();
    }

    public function join(User $user): PartnerProfile
    {
        if ($existing = $this->profile($user)) {
            $existing->forceFill(['terms_version' => (string) config('earn.partners.terms_version'), 'terms_accepted_at' => now()])->save();

            return $existing;
        }

        do {
            $code = 'P'.Str::upper(Str::random(7));
        } while (PartnerProfile::where('code', $code)->exists());

        return PartnerProfile::create(['user_id' => $user->getKey(), 'code' => $code, 'adult_confirmed_at' => now(),
            'terms_version' => (string) config('earn.partners.terms_version'), 'terms_accepted_at' => now()]);
    }

    public function byCode(?string $code): ?PartnerProfile
    {
        $code = Str::upper(trim((string) $code));

        return $code === '' ? null : PartnerProfile::where('code', $code)->whereNull('suspended_at')->first();
    }

    /**
     * Links a business to the partner whose link the owner followed, or whom the owner named. One partner per business, never changed by a later
     * link, and never the partner's own business or one they belong to.
     */
    public function link(Team $team, PartnerProfile $partner, string $how): ?PartnerBusiness
    {
        $partnerUser = User::find($partner->user_id);

        if ($team->personal_team || $partnerUser === null || $partnerUser->ownsTeam($team) || $partnerUser->belongsToTeam($team)
            || PartnerBusiness::where('team_id', $team->getKey())->exists()) {
            return null;
        }

        return PartnerBusiness::create(['partner_user_id' => $partner->user_id, 'team_id' => $team->getKey(), 'how' => $how]);
    }

    /** Called when a business is created: links it to the partner whose link its owner followed in the last 30 days. */
    public function attributeNewBusiness(Team $team): void
    {
        if (! app(EarnFeatures::class)->available('partners')) {
            return;
        }

        $cookie = request()?->cookie((string) config('earn.partners.cookie'));

        if (is_string($cookie) && ($partner = $this->byCode($cookie))) {
            $this->link($team, $partner, 'link');
        }
    }

    /** Why the owner cannot name a partner for this business, or null. */
    public function whyNotClaim(User $owner, Team $team): ?string
    {
        if ($team->personal_team || ! $owner->ownsTeam($team)) {
            return 'Only the owner of a business can name its partner.';
        }

        if (PartnerBusiness::where('team_id', $team->getKey())->exists()) {
            return 'This business already has a partner.';
        }

        if ($team->created_at !== null && $team->created_at->lt(now()->subDays((int) config('earn.partners.claim_days')))) {
            return 'A partner can be named only in the first '.config('earn.partners.claim_days').' days after a business is created.';
        }

        return null;
    }

    // ------------------------------------------------------------------------------------------------------------------------------- money

    /**
     * A signed licence payment from Dot.Finance was applied (LicenceBatchEvents). A paid or renewed payment of a partner's business inside its
     * commission period earns the partner a held commission; a refund reverses any commission on that batch that has not been paid out.
     */
    public function onLicenceEvent(string $type, Team $team, LicenceBatch $batch, int $amountMinor, string $eventId): void
    {
        $link = PartnerBusiness::where('team_id', $team->getKey())->first();

        if ($link === null) {
            return;
        }

        if ($type === PlatformPaymentConfirmation::REFUNDED) {
            PartnerCommission::where('licence_batch_id', $batch->getKey())->where('status', PartnerCommission::HELD)
                ->update(['status' => PartnerCommission::REVERSED, 'updated_at' => now()]);

            return;
        }

        if (! in_array($type, [PlatformPaymentConfirmation::PAID, PlatformPaymentConfirmation::RENEWED], true) || $amountMinor <= 0) {
            return;
        }

        if ($link->first_paid_at === null) {
            $link->forceFill(['first_paid_at' => now(), 'ends_at' => now()->addMonths((int) config('earn.partners.months'))])->save();
        }

        if ($link->ends_at !== null && $link->ends_at->isPast()) {
            return;
        }

        $partner = PartnerProfile::where('user_id', $link->partner_user_id)->first();

        if ($partner === null || $partner->suspended_at !== null) {
            return;
        }

        PartnerCommission::query()->insertOrIgnore([
            'uuid' => (string) Str::uuid(), 'partner_user_id' => $link->partner_user_id, 'team_id' => $team->getKey(), 'licence_batch_id' => $batch->getKey(),
            'event_id' => mb_substr($eventId, 0, 64), 'payment_minor' => $amountMinor,
            'commission_minor' => (int) floor($amountMinor * (int) config('earn.partners.commission_percent') / 100),
            'status' => PartnerCommission::HELD, 'hold_until' => now()->addDays((int) config('earn.partners.hold_days')),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array{held: int, payable: int, paying: int, paid: int} cents */
    public function totals(User $user): array
    {
        $rows = PartnerCommission::where('partner_user_id', $user->getKey())->get();

        return [
            'held' => (int) $rows->filter(fn ($c) => $c->status === PartnerCommission::HELD && ! $c->isPayable())->sum('commission_minor'),
            'payable' => (int) $rows->filter(fn ($c) => $c->isPayable())->sum('commission_minor'),
            'paying' => (int) $rows->where('status', PartnerCommission::PAYING)->sum('commission_minor'),
            'paid' => (int) $rows->where('status', PartnerCommission::PAID)->sum('commission_minor'),
        ];
    }

    public function savePayoutAccount(User $user, string $name, string $bankCode, string $accountNumber): void
    {
        $profile = $this->profile($user) ?? throw new GigRefused('Join the partner programme first.');
        $saved = $this->payments->createRecipient((string) $user->uuid, $name, $bankCode, $accountNumber);
        $profile->forceFill(['payout_recipient_id' => $saved['recipient_id'], 'payout_last4' => $saved['last4']])->save();
    }

    /** Pays out everything that has passed its hold, as one transfer through Dot.Finance. No scheduled job: the partner asks for it. */
    public function requestPayout(User $user): int
    {
        $profile = $this->profile($user);

        if ($profile === null || $profile->payout_recipient_id === null) {
            throw new GigRefused('Add the bank account you are paid into first.');
        }

        $ref = (string) Str::uuid();
        $total = DB::transaction(function () use ($user, $ref) {
            $payable = PartnerCommission::where('partner_user_id', $user->getKey())->where('status', PartnerCommission::HELD)
                ->where('hold_until', '<=', now())->lockForUpdate()->get();
            $sum = (int) $payable->sum('commission_minor');

            if ($sum < (int) config('earn.partners.min_payout_cents')) {
                return 0;
            }

            PartnerCommission::whereIn('id', $payable->pluck('id'))->update(['status' => PartnerCommission::PAYING, 'payout_ref' => $ref, 'updated_at' => now()]);

            return $sum;
        });

        if ($total === 0) {
            throw new GigRefused('You can ask for a payout once at least '.Gig::money((int) config('earn.partners.min_payout_cents')).' has passed its hold.');
        }

        try {
            $this->payments->payout($ref, (int) $profile->payout_recipient_id, $total, 'partner_commission', 'InfoDot partner commission');
        } catch (GigRefused $refused) {
            PartnerCommission::where('payout_ref', $ref)->update(['status' => PartnerCommission::HELD, 'payout_ref' => null, 'updated_at' => now()]);

            throw $refused;
        }

        return $total;
    }

    /** Finance's answer about a payout. */
    public function payoutEvent(string $type, string $payoutRef): string
    {
        $rows = PartnerCommission::where('payout_ref', $payoutRef)->where('status', PartnerCommission::PAYING);

        if (! (clone $rows)->exists()) {
            return 'unknown_payout';
        }

        if ($type === 'payout.succeeded') {
            $rows->update(['status' => PartnerCommission::PAID, 'paid_at' => now(), 'updated_at' => now()]);

            return 'paid';
        }

        Log::warning('partners.payout_failed', ['payout' => $payoutRef]);
        $rows->update(['status' => PartnerCommission::HELD, 'payout_ref' => null, 'updated_at' => now()]);

        return 'payout_failed';
    }
}
