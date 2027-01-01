<?php

namespace App\Services\Growth;

use App\Models\OnboardingEvent;
use App\Support\HomepageVersions;
use Carbon\CarbonInterface;

/**
 * R-59 Phase 1B: how many people reached each onboarding step, and what share of the people at the step it follows (see config/onboarding.php) reached it.
 * Counts are people, from the events as they were written; nothing is estimated.
 */
class OnboardingFunnel
{
    /** @return list<array{step: string, label: string, people: int, parent: ?string, of_parent: ?float, of_first: ?float}> */
    public function steps(?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $counts = OnboardingEvent::query()
            ->when($from, fn ($q) => $q->where('occurred_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('occurred_at', '<=', $to))
            ->selectRaw('step, count(distinct user_id) as people')
            ->groupBy('step')
            ->pluck('people', 'step');

        $labels = config('onboarding.steps');
        $parents = config('onboarding.parents');
        $first = (int) ($counts[array_key_first($labels)] ?? 0);
        $out = [];

        foreach ($labels as $step => $label) {
            $people = (int) ($counts[$step] ?? 0);
            $parent = $parents[$step] ?? null;
            $parentPeople = $parent === null ? null : (int) ($counts[$parent] ?? 0);
            $out[] = [
                'step' => $step,
                'label' => $label,
                'people' => $people,
                'parent' => $parent === null ? null : $labels[$parent],
                'of_parent' => $parentPeople === null || $parentPeople === 0 ? null : min(100.0, round($people / $parentPeople * 100, 1)),
                'of_first' => $first > 0 ? round($people / $first * 100, 1) : null,
                'lost' => $parentPeople === null ? null : max(0, $parentPeople - $people),
            ];
        }

        return $out;
    }

    /**
     * Where most people stop: the steps that lost the most people between the step they follow and themselves, biggest first. Only steps that
     * lost somebody are listed; a step with nobody before it says nothing.
     *
     * @param  list<array<string, mixed>>  $rows  the result of steps()
     * @return list<array{label: string, parent: string, lost: int, of_parent: ?float}>
     */
    public function biggestDropOffs(array $rows, int $limit = 3): array
    {
        return collect($rows)->filter(fn ($r) => ($r['lost'] ?? 0) > 0)->sortByDesc('lost')->take($limit)
            ->map(fn ($r) => ['label' => $r['label'], 'parent' => (string) $r['parent'], 'lost' => (int) $r['lost'], 'of_parent' => $r['of_parent']])->values()->all();
    }

    /**
     * Accounts created in the period by people who saw a homepage earlier in the same visit, by homepage, and how many of them confirmed their
     * email and set up a business. Recorded since the owner's brief of 2026-12-27; earlier accounts name no homepage and are left out.
     *
     * @return array<string, array{accounts: int, verified: int, business: int}>
     */
    public function byHomepage(?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $groups = OnboardingEvent::query()->where('step', 'account_created')
            ->when($from, fn ($q) => $q->where('occurred_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('occurred_at', '<=', $to))
            ->get(['user_id', 'meta'])
            ->filter(fn (OnboardingEvent $event): bool => is_string($event->meta['home'] ?? null))
            ->groupBy(fn (OnboardingEvent $event): string => (string) $event->meta['home']);

        $out = [];
        foreach (HomepageVersions::keys() as $key) {
            $ids = $groups->get($key)?->pluck('user_id')->unique()->all() ?? [];
            $reached = $ids === [] ? collect() : OnboardingEvent::query()->whereIn('user_id', $ids)->whereIn('step', ['email_verified', 'business_created'])
                ->selectRaw('step, count(distinct user_id) as people')->groupBy('step')->pluck('people', 'step');
            $out[$key] = ['accounts' => count($ids), 'verified' => (int) ($reached['email_verified'] ?? 0), 'business' => (int) ($reached['business_created'] ?? 0)];
        }

        return $out;
    }

    /** R-73: where a sign-up came from on the homepage, and the steps after it that mean the person actually got going. */
    public const SOURCE_LABELS = ['hero' => 'Homepage: the top button', 'start' => 'Homepage: the Start tab', 'close' => 'Homepage: the final call',
        'processes' => 'A business process', 'answers' => 'A question', 'guides' => 'A step-by-step guide', 'skills' => 'The skills page', 'customers' => 'Find your customers', 'other' => 'Anywhere else'];

    public const SOURCE_STEPS = ['email_verified', 'business_created', 'company_joined', 'platform_opened'];

    /**
     * People who created an account in the period, by the homepage button they came from (recorded with account_created since R-73),
     * and how many of each group went on to the steps that matter. A count of people, never of clicks.
     *
     * @return list<array{source: string, label: string, accounts: int, steps: array<string, int>}>
     */
    public function bySignupSource(?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $groups = [];
        OnboardingEvent::query()->where('step', 'account_created')
            ->when($from, fn ($q) => $q->where('occurred_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('occurred_at', '<=', $to))
            ->get(['user_id', 'meta'])
            ->each(function (OnboardingEvent $event) use (&$groups): void {
                $from = $event->meta['from'] ?? null;
                $groups[is_string($from) && isset(self::SOURCE_LABELS[$from]) ? $from : 'other'][] = (int) $event->user_id;
            });

        $out = [];
        foreach (self::SOURCE_LABELS as $source => $label) {
            $ids = array_values(array_unique($groups[$source] ?? []));
            $reached = $ids === [] ? collect() : OnboardingEvent::query()->whereIn('user_id', $ids)->whereIn('step', self::SOURCE_STEPS)
                ->selectRaw('step, count(distinct user_id) as people')->groupBy('step')->pluck('people', 'step');
            $out[] = [
                'source' => $source,
                'label' => $label,
                'accounts' => count($ids),
                'steps' => collect(self::SOURCE_STEPS)->mapWithKeys(fn (string $step) => [$step => (int) ($reached[$step] ?? 0)])->all(),
            ];
        }

        return $out;
    }
}
