<?php

namespace App\Http\Controllers;

use App\Models\PlatformEntitlement;
use App\Models\PlatformPlanOrder;
use App\Models\Team;
use App\Models\User;
use App\Services\Platforms\CompanyCatalogue;
use App\Services\Platforms\EntitlementRefused;
use App\Services\Platforms\PlanPurchases;
use App\Services\Platforms\PlatformAccess;
use App\Support\Input;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Buying and stopping a paid platform plan (commercial readiness C8). Each act is behind a page that says what happens: the price, how
 * often it renews, that payment is taken by Paystack through Dot.Finance, and that nothing opens until the payment is confirmed. Only the
 * company's owner. The plan is named by its slug among this platform's sellable plans; the price is the plan's own.
 */
class PlatformPlansController extends Controller
{
    public function buyConfirm(Request $request, string $platform, PlanPurchases $purchases): View|RedirectResponse
    {
        [$user, $team, $row] = $this->resolve($request, $platform);
        abort_unless($team->exists && ! $team->personal_team && $user->can('cancelPlatforms', $team), 403);

        $plans = CompanyCatalogue::shared()->plans($platform)->reject->isFree()->values();
        $chosen = $plans->firstWhere('slug', Input::text($request->query('plan'))) ?? $plans->first();

        if ($chosen === null) {
            return redirect()->route('platforms.show', ['platform' => $platform]);
        }

        return view('platforms.buy', ['row' => $row, 'team' => $team, 'plans' => $plans, 'chosen' => $chosen, 'open' => $purchases->open()]);
    }

    public function buy(Request $request, string $platform, PlanPurchases $purchases): RedirectResponse
    {
        [$user, $team] = $this->resolve($request, $platform);
        $this->sameCompany($request, $team);
        abort_unless($user->can('cancelPlatforms', $team), 403);

        $plan = CompanyCatalogue::shared()->plans($platform)->firstWhere('slug', Input::text($request->input('plan')));

        try {
            if ($plan === null) {
                throw new EntitlementRefused('Choose the plan to buy.');
            }

            $started = $purchases->start($team, $platform, $plan, $user);
        } catch (EntitlementRefused $e) {
            return redirect()->route('platforms.show', ['platform' => $platform])->with('status', $e->getMessage());
        }

        return redirect()->away($started['url']);
    }

    public function stopConfirm(Request $request, string $platform): View
    {
        [$user, $team, $row] = $this->resolve($request, $platform);
        abort_unless($team->exists && ! $team->personal_team && $user->can('cancelPlatforms', $team), 403);
        $entitlement = app(PlatformAccess::class)->entitlement($team, $platform);
        abort_unless($entitlement !== null && $entitlement->source === 'paid' && in_array($entitlement->status, [PlatformEntitlement::ACTIVE, PlatformEntitlement::PAYMENT_REQUIRED], true), 404);

        return view('platforms.stop', ['row' => $row, 'team' => $team, 'entitlement' => $entitlement]);
    }

    public function stop(Request $request, string $platform, PlanPurchases $purchases): RedirectResponse
    {
        [$user, $team, $row] = $this->resolve($request, $platform);
        $this->sameCompany($request, $team);
        abort_unless($user->can('cancelPlatforms', $team), 403);

        try {
            $entitlement = $purchases->stop($team, $platform, $user);
        } catch (EntitlementRefused $e) {
            return redirect()->route('platforms.show', ['platform' => $platform])->with('status', $e->getMessage());
        }

        $until = $entitlement->ended_at === null ? $entitlement->current_period_ends_at?->format('j F Y') : null;

        return redirect()->route('platforms.show', ['platform' => $platform])->with('status', "{$row['name']} will not renew for {$team->name}."
            .($until !== null ? " It stays open until {$until}." : '').' Nothing was deleted.');
    }

    /** Where Dot.Finance sends the owner back after paying. Reads what InfoDot holds; the address can say success or failure but changes nothing. */
    public function returned(Request $request, ?string $result = null): View
    {
        $order = self::orderFromReturn($request);
        abort_if($order === null || $order->team === null, 404);
        abort_unless($request->user()->belongsToTeam($order->team), 404);

        $entitlement = app(PlatformAccess::class)->entitlement($order->team, $order->platform_key);
        $row = CompanyCatalogue::shared()->find($request->user(), $order->team, $order->platform_key);
        $waiting = $order->status === PlatformPlanOrder::PENDING;

        return view('platforms.returned', [
            'order' => $order, 'team' => $order->team, 'name' => $row['name'] ?? $order->platform_key, 'entitlement' => $entitlement,
            'result' => $result === 'failed' ? 'failed' : 'success', 'waiting' => $waiting, 'refresh' => $waiting ? 8 : null,
        ]);
    }

    /** The order a return names, by `order` or by Paystack's reference ("pln_" then the order uuid without dashes). */
    public static function orderFromReturn(Request $request): ?PlatformPlanOrder
    {
        $uuid = (string) $request->query('order', '');

        if ($uuid === '' && preg_match('/\Apln_([0-9a-f]{32})(?:_\d{1,3})?\z/i', (string) ($request->query('reference') ?: $request->query('trxref')), $m) === 1) {
            $uuid = Str::lower((string) preg_replace('/\A(.{8})(.{4})(.{4})(.{4})(.{12})\z/', '$1-$2-$3-$4-$5', $m[1]));
        }

        return preg_match('/\A[0-9a-f-]{36}\z/i', $uuid) === 1 ? PlatformPlanOrder::with('team')->where('uuid', Str::lower($uuid))->first() : null;
    }

    /** @return array{0: User, 1: Team, 2: array<string, mixed>} */
    private function resolve(Request $request, string $platform): array
    {
        $user = $request->user();
        $team = CompanyCatalogue::teamOf($user);
        $row = CompanyCatalogue::shared()->find($user, $team, $platform);
        abort_if($row === null, 404);

        return [$user, $team, $row];
    }

    private function sameCompany(Request $request, Team $team): void
    {
        abort_if(! $team->exists || ! hash_equals((string) $team->uuid, Input::text($request->input('company'))), 409, 'You have switched company since this page was opened. Go back and try again.');
    }
}
