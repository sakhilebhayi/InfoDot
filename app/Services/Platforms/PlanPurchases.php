<?php

namespace App\Services\Platforms;

use App\Models\PlatformEntitlement;
use App\Models\PlatformPlan;
use App\Models\PlatformPlanOrder;
use App\Models\Team;
use App\Models\User;
use App\Services\Commercial\CommercialMode;
use App\Services\Licensing\FinanceCheckout;
use App\Services\Licensing\LicenceRefused;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

/**
 * Buying and stopping a paid platform plan (commercial readiness C8), through the same signed Dot.Finance checkout as user licences.
 *
 * Buying: only the owner, only in live mode with Finance connected, only an approved priced plan of that platform, and only when the
 * company is not already paying for the platform (changing a paid plan is a separate step, not built yet). The price and interval are
 * the plan's own, never the browser's. A repeat within a day reuses the same pending order, so Finance answers the same checkout. Nothing
 * opens until Finance's signed `paid` confirmation (PaymentConfirmations) arrives.
 *
 * Stopping: Finance is told first; if it cannot be told, nothing changes here, so InfoDot never shows a plan as stopping while Paystack
 * still charges it. Paid time is kept to the end of the period.
 */
class PlanPurchases
{
    public function __construct(private readonly FinanceCheckout $finance, private readonly Entitlements $entitlements, private readonly PlatformAccess $access) {}

    /** Whether the owner can be offered a checkout at all just now (live mode and Finance connected). */
    public function open(): bool
    {
        return $this->finance->configured() && app(CommercialMode::class)->isLive();
    }

    /**
     * @return array{order: PlatformPlanOrder, url: string}
     *
     * @throws EntitlementRefused
     */
    public function start(Team $team, string $key, PlatformPlan $plan, User $owner): array
    {
        Gate::forUser($owner)->authorize('cancelPlatforms', $team);

        if (! app(CommercialMode::class)->isLive()) {
            throw new EntitlementRefused('Paid plans are not on sale yet. Nothing has been charged.');
        }

        if (! $this->finance->configured()) {
            throw new EntitlementRefused('Paid plans cannot be bought just now: payments are not connected yet. Nothing has been charged.');
        }

        if ($plan->platform_key !== $key || ! $plan->isSellable() || $plan->isFree() || ! in_array($plan->getAttribute('interval'), ['month', 'year'], true)) {
            throw new EntitlementRefused('That plan cannot be bought for this platform.');
        }

        $current = $this->access->entitlement($team, $key);

        if ($current !== null && $current->source === 'paid' && in_array($current->status, [PlatformEntitlement::ACTIVE, PlatformEntitlement::PAYMENT_REQUIRED], true)) {
            throw new EntitlementRefused('The company already pays for this platform. Changing to another plan is not available online yet. Nothing has been charged.');
        }

        // Records the request (pending, or the plan noted on a trial or grant the company keeps until it is paid). Checks everything again.
        $this->entitlements->subscribe($team, $key, $plan, $owner);

        $order = PlatformPlanOrder::where('team_id', $team->getKey())->where('platform_key', $key)->where('plan_id', $plan->getKey())
            ->where('status', PlatformPlanOrder::PENDING)->where('interval', $plan->getAttribute('interval'))
            ->where('amount_minor', $plan->amount_minor)->where('currency', $plan->currency)->where('created_at', '>', now()->subDay())
            ->orderByDesc('id')->first()
            ?? PlatformPlanOrder::create([
                'team_id' => $team->getKey(), 'platform_key' => $key, 'plan_id' => $plan->getKey(), 'interval' => (string) $plan->getAttribute('interval'),
                'amount_minor' => (int) $plan->amount_minor, 'currency' => (string) $plan->currency, 'status' => PlatformPlanOrder::PENDING, 'created_by' => $owner->getKey(),
            ]);

        try {
            $url = $this->finance->startPlan($order, $team, $key, (string) $plan->getAttribute('slug'), (string) $owner->name, (string) $owner->email);
        } catch (LicenceRefused $e) {
            throw new EntitlementRefused($e->getMessage());
        }

        Log::info('platform_plan.checkout_started', ['order' => $order->uuid, 'platform' => $key]);

        return ['order' => $order, 'url' => $url];
    }

    /**
     * Stop a paid plan renewing. Finance first; the company keeps the platform until the end of the period already paid.
     *
     * @throws EntitlementRefused
     */
    public function stop(Team $team, string $key, User $owner): PlatformEntitlement
    {
        Gate::forUser($owner)->authorize('cancelPlatforms', $team);
        $current = $this->access->entitlement($team, $key);

        if ($current === null || $current->source !== 'paid' || ! in_array($current->status, [PlatformEntitlement::ACTIVE, PlatformEntitlement::PAYMENT_REQUIRED], true)) {
            throw new EntitlementRefused('The company does not pay for this platform, so there is nothing to stop.');
        }

        $order = PlatformPlanOrder::where('team_id', $team->getKey())->where('platform_key', $key)->where('status', PlatformPlanOrder::PAID)->orderByDesc('id')->first();

        if ($order === null) {
            throw new EntitlementRefused('This plan was not bought online, so it cannot be stopped here. Contact InfoDot support. Nothing was changed.');
        }

        try {
            $this->finance->cancelPlan($order, $team, $current->current_period_ends_at?->toIso8601String());
        } catch (LicenceRefused $e) {
            throw new EntitlementRefused($e->getMessage());
        }

        $entitlement = $this->entitlements->cancel($team, $key, $owner, 'Stopped by the owner online.');
        $order->forceFill(['status' => PlatformPlanOrder::ENDED])->save();

        return $entitlement;
    }

    /** A signed `paid` confirmation for this company, platform and plan marks its pending order paid (and any older paid one ended). */
    public static function confirmed(Team $team, string $key, ?PlatformPlan $plan): void
    {
        if ($plan === null) {
            return;
        }

        $order = PlatformPlanOrder::where('team_id', $team->getKey())->where('platform_key', $key)->where('plan_id', $plan->getKey())
            ->where('status', PlatformPlanOrder::PENDING)->orderByDesc('id')->first();

        if ($order === null) {
            return;
        }

        PlatformPlanOrder::where('team_id', $team->getKey())->where('platform_key', $key)->where('status', PlatformPlanOrder::PAID)->update(['status' => PlatformPlanOrder::ENDED]);
        $order->forceFill(['status' => PlatformPlanOrder::PAID])->save();
    }
}
