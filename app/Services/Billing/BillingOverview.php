<?php

namespace App\Services\Billing;

use App\Models\LicenceBatch;
use App\Models\PlatformCatalogue;
use App\Models\PlatformEntitlement;
use App\Models\PlatformPaymentConfirmation;
use App\Models\PlatformPlan;
use App\Models\Team;
use App\Services\Commercial\CommercialMode;
use App\Services\Licensing\LicenceBatchEvents;
use App\Services\Licensing\SeatLedger;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What a company's billing page shows (commercial readiness C4), read from InfoDot's own records only: the seat ledger, the paid
 * licence batches, the platform plans the company holds and the payment confirmations Dot.Finance sent. It reads, it never charges:
 * nothing here starts a payment, and the page carries no pay button.
 */
class BillingOverview
{
    /** Entitlement sources that are a plan the company is or was billed for, or a trial of one. Free and core platforms are not listed. */
    public const PLAN_SOURCES = ['paid', 'trial', 'enterprise', 'complimentary'];

    public function __construct(private readonly SeatLedger $ledger, private readonly CommercialMode $mode) {}

    /**
     * @return array{
     *     mode: string,
     *     selling: bool,
     *     seats: array<string, mixed>,
     *     paid_licences: EloquentCollection<int, LicenceBatch>,
     *     plans: Collection<int, array{name: string, plan: ?string, status: string, source: string, renews: ?Carbon, ends: ?Carbon}>,
     *     next_renewal: ?CarbonInterface,
     *     payments: Collection<int, array{at: ?Carbon, for: string, event: string, amount_minor: ?int, currency: ?string, reference: ?string}>
     * }
     */
    public function for(Team $team): array
    {
        $seats = $this->ledger->summary($team);

        $batches = LicenceBatch::where('team_id', $team->getKey())->whereIn('status', [LicenceBatch::ACTIVE, LicenceBatch::GRACE])->orderBy('period_end')->get()->filter->covers()->values();

        $names = PlatformCatalogue::pluck('name', 'key');

        $plans = PlatformEntitlement::where('team_id', $team->getKey())->whereIn('source', self::PLAN_SOURCES)->orderBy('platform_key')->get()
            ->map(function (PlatformEntitlement $e) use ($names): array {
                $ended = in_array($e->status, [PlatformEntitlement::EXPIRED, PlatformEntitlement::CANCELLED], true) || $e->cancelled_at !== null;

                return [
                    'name' => (string) ($names[$e->platform_key] ?? $e->platform_key),
                    'plan' => $this->planName($e->plan_id),
                    'status' => (string) $e->status,
                    'source' => (string) $e->source,
                    'renews' => $ended || $e->status === PlatformEntitlement::TRIAL ? null : $e->current_period_ends_at,
                    'ends' => $e->status === PlatformEntitlement::TRIAL ? $e->trial_ends_at : ($ended ? ($e->ended_at ?? $e->current_period_ends_at) : null),
                ];
            });

        $renewals = $batches->filter(fn (LicenceBatch $b) => $b->cancelled_at === null)->pluck('period_end')
            ->merge($plans->pluck('renews'))
            ->filter(fn ($at) => $at instanceof CarbonInterface && $at->isFuture())
            ->sort();

        $payments = PlatformPaymentConfirmation::where('team_id', $team->getKey())->where('outcome', PlatformPaymentConfirmation::APPLIED)
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit(50)->get()
            ->map(fn (PlatformPaymentConfirmation $p): array => [
                'at' => $p->occurred_at,
                'for' => $p->platform_key === LicenceBatchEvents::LEDGER_KEY ? 'Licences' : (string) ($names[$p->platform_key] ?? $p->platform_key),
                'event' => (string) $p->event,
                'amount_minor' => $p->amount_minor !== null ? (int) $p->amount_minor : null,
                'currency' => $p->currency,
                'reference' => $p->reference,
            ]);

        return [
            'mode' => $this->mode->current(),
            'selling' => $this->mode->isLive(),
            'seats' => $seats,
            'paid_licences' => $batches,
            'plans' => $plans,
            'next_renewal' => $renewals->first(),
            'payments' => $payments,
        ];
    }

    private function planName(mixed $planId): ?string
    {
        $name = $planId ? PlatformPlan::whereKey($planId)->value('name') : null;

        return is_string($name) ? $name : null;
    }
}
