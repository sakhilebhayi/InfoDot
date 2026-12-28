<?php

namespace App\Services\Journey;

use App\Models\CustomerTry;
use App\Models\GuidanceResult;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\User;
use App\Services\Enquiries\SalesPipeline;
use App\Services\Processes\ProcessAccess;
use App\Support\Knowledge\LinkedContent;
use App\Support\Processes\CustomerMethods;
use Illuminate\Support\Str;

/**
 * Customer acquisition C4 (owner brief 2026-12-27), behind the find_customers switch: when a way of finding customers did not bring customers,
 * where it stopped, what to look at, what to change, and which other ways suit the business. Fixed rules on the business's own figures. What
 * the business says itself comes first. The words are in database/processes/customer_stops.php.
 *
 * @phpstan-type Stop array{label: string, title: string, about: string, look: list<string>, change: string, read: list<string>, ways: list<string>, spend?: bool}
 * @phpstan-type Link array{title: string, url: string}
 */
class CustomerStops
{
    /** Below this many people reached, or below the target when that is lower, the figures are too small to say where it stopped. */
    private const ENOUGH = 10;

    /** The most other ways offered. */
    private const WAYS = 3;

    public function __construct(private CustomerTries $tries, private CustomerFit $fit, private ProcessAccess $access) {}

    /** @return array<string, Stop> */
    public static function all(): array
    {
        static $file = null;

        return $file ??= require database_path('processes/customer_stops.php');
    }

    /** Where the figures say it stopped, or null when they do not say. A figure that was not counted decides nothing. */
    public static function fromFigures(CustomerTry $try): ?string
    {
        return match (true) {
            $try->customers === 0 && $try->interested > 0 => 'no_sale',
            $try->customers === 0 && $try->reached !== null && $try->reached < min(self::ENOUGH, $try->target ?? self::ENOUGH) => 'few',
            $try->customers === 0 && $try->interested === 0 && $try->answered > 0 => 'no_interest',
            $try->customers === 0 && $try->answered === 0 && $try->reached > 0 => 'no_answer',
            $try->budget !== null && $try->spent > $try->budget => 'cost',
            default => null,
        };
    }

    /**
     * What the run's page shows, or null when there is nothing to ask or say.
     *
     * @param  GuidanceResult|null  $said  the business's answer to "did it work?"
     * @return array{key: string|null, chosen: bool, fact: string|null, stop: Stop|null, mayChoose: bool, again: string|null, read: list<Link>, ways: list<array{title: string, url: string, reason: string}>}|null
     */
    public function card(ProcessRun $run, User $user, ?GuidanceResult $said): ?array
    {
        if ($run->status === ProcessRun::CANCELLED || ! $this->tries->isWay($run->process)) {
            return null;
        }

        $try = $run->customerTry;
        $chosen = isset(self::all()[(string) $try?->stopped_at]) ? $try?->stopped_at : null;
        $figures = $try === null ? null : self::fromFigures($try);
        $key = $chosen ?? $figures;
        $mayChoose = $this->tries->mayCount($user, $run);

        if ($chosen === null && ! $this->asks($run, $try, $figures, $said, $mayChoose)) {
            return null;
        }

        $stop = $key === null ? null : self::all()[$key];

        return [
            'key' => $key,
            'chosen' => $chosen !== null,
            'fact' => $try !== null && $key === $figures ? self::fact($try, $figures) : null,
            'stop' => $stop,
            'mayChoose' => $mayChoose,
            'again' => $run->isOpen() ? null : $this->again($run, $user),
            'read' => $stop === null ? [] : $this->read($stop['read'], $user),
            'ways' => $stop === null ? [] : $this->ways($run, $user, $stop),
        ];
    }

    /** Where to plan the same way again, for whoever may start it. */
    public function again(ProcessRun $run, User $user): ?string
    {
        return $this->access->canStartRun($user, $run->process) ? route('business.processes.show', [$run->process->team, $run->process, 'again' => $run->getRouteKey()]).'#start' : null;
    }

    /** While it runs only the figures can bring this up, and not that there are few of them. Once finished, so can the answer that it did not work. */
    private function asks(ProcessRun $run, ?CustomerTry $try, ?string $figures, ?GuidanceResult $said, bool $mayChoose): bool
    {
        if ($run->isOpen()) {
            return $figures !== null && $figures !== 'few';
        }
        if ($said !== null) {
            return $said->needsHelp() && ($figures !== null || $mayChoose);
        }

        return $figures !== null || ($mayChoose && $try?->customers === 0);
    }

    /** What the figures say, in one sentence. */
    private static function fact(CustomerTry $try, ?string $key): ?string
    {
        $people = fn (?int $n): string => number_format((int) $n, 0, '.', ' ').' '.Str::plural('person', (int) $n);

        return match ($key) {
            'no_sale' => ucfirst($people($try->interested)).' '.($try->interested === 1 ? 'was' : 'were').' interested and nobody bought.',
            'few' => 'You reached '.($try->reached === 0 ? 'nobody' : $people($try->reached)).($try->target === null ? '' : ' of the '.number_format($try->target, 0, '.', ' ').' you planned').'.',
            'no_interest' => ucfirst($people($try->answered)).' answered and nobody was interested.',
            'no_answer' => 'You reached '.$people($try->reached).' and nobody answered.',
            'cost' => 'You planned to spend '.($try->budget === 0 ? 'nothing' : SalesPipeline::rand((int) $try->budget)).' and spent '.SalesPipeline::rand((int) $try->spent).'.',
            default => null,
        };
    }

    /**
     * @param  list<string>  $slugs
     * @return list<Link>
     */
    private function read(array $slugs, User $user): array
    {
        $found = $slugs === [] ? collect() : ProcessTemplate::published()->whereIn('slug', $slugs)->get()->keyBy('slug');

        return array_values(collect($slugs)->map(fn (string $slug): ?ProcessTemplate => $found->get($slug))->filter()
            ->map(fn (ProcessTemplate $t): array => ['title' => $t->title, 'url' => LinkedContent::processUrl($t, $user)])->all());
    }

    /**
     * Other ways that suit the business and avoid this problem, the ones named for it first. Not this way, nor one it is trying now, nor one it
     * set aside or said did not work.
     *
     * @param  Stop  $stop
     * @return list<array{title: string, url: string, reason: string}>
     */
    private function ways(ProcessRun $run, User $user, array $stop): array
    {
        if ($stop['ways'] === []) {
            return [];
        }

        $team = $run->process->team;
        $order = $this->fit->order(['spend' => $stop['spend'] ?? true] + $this->fit->answersOf($team), CustomerMethods::published(), $team, $user);
        $not = [$run->process->sourceTemplate?->slug, ...$this->tries->running($team, $user)->map(fn (ProcessRun $r): ?string => $r->process->sourceTemplate?->slug)];

        return array_values(collect([...$order['start'], ...$order['fits']])
            ->reject(fn (array $way): bool => in_array($way['template']->slug, $not, true))
            ->sortBy(fn (array $way): int => ($at = array_search($way['template']->slug, $stop['ways'], true)) === false ? count($stop['ways']) : $at)
            ->take(self::WAYS)
            ->map(fn (array $way): array => ['title' => $way['template']->title, 'url' => LinkedContent::processUrl($way['template'], $user), 'reason' => $way['reason']])->all());
    }
}
