<?php

namespace App\Services\Commercial;

use App\Models\LicenceBatch;
use App\Models\PlatformEntitlement;
use App\Models\PlatformPlan;
use App\Models\Team;
use App\Services\Licensing\FinancePayments;
use App\Services\Licensing\SeatLedger;

/**
 * Commercial readiness C4: what a business's billing page shows, read-only. Its users (included free, paid for, in use), the paid licence
 * purchases still counting and when each renews or ends, its platform plans other than the free core, and its payments with their
 * invoices as Dot.Finance holds them. In preparation or ready mode the page also says paid plans are not available yet; it never offers
 * a way to pay.
 */
class BillingOverview
{
    public function __construct(private SeatLedger $ledger, private CommercialMode $mode, private FinancePayments $payments) {}

    /** @return array<string, mixed> */
    public function for(Team $team): array
    {
        $plans = PlatformEntitlement::where('team_id', $team->id)->where('source', '!=', 'core')
            ->whereIn('status', [PlatformEntitlement::ACTIVE, PlatformEntitlement::TRIAL, PlatformEntitlement::PAYMENT_REQUIRED, PlatformEntitlement::PENDING])
            ->orderBy('platform_key')->get();
        $planNames = PlatformPlan::whereIn('id', $plans->pluck('plan_id')->filter())->pluck('name', 'id');

        return [
            'mode' => $this->mode->current(),
            'live' => $this->mode->isLive(),
            'seats' => $this->ledger->summary($team),
            'purchases' => LicenceBatch::where('team_id', $team->id)->whereIn('status', [LicenceBatch::ACTIVE, LicenceBatch::GRACE])->orderBy('period_end')->get()
                ->filter(fn (LicenceBatch $b) => $b->covers())->values(),
            'plans' => $plans->map(fn (PlatformEntitlement $e) => [
                'platform' => (string) (config("ecosystem.platforms.{$e->platform_key}.name") ?? $e->platform_key),
                'plan' => $e->plan_id !== null ? ($planNames[$e->plan_id] ?? null) : null,
                'status' => $e->status,
                'source' => $e->source,
                'trial_ends' => $e->trial_ends_at,
                'period_ends' => $e->current_period_ends_at,
            ])->all(),
            'finance' => $this->payments->for($team),
        ];
    }
}
