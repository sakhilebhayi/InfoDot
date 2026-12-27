<?php

namespace App\Services\Journey;

use App\Models\JourneySetting;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Support\BusinessKinds;
use App\Support\IndustryPacks;
use Illuminate\Support\Collection;

/**
 * Guided onboarding G1: what each library process is to one business (must, should, optional or left out, and why), which processes are
 * its own, and the level it starts at. A process that is simply good practice has no reason of its own ('')
 * and the pages say it once. Fixed rules in database/journey/rules.php, so the same facts always give the same journey. While
 * the switch is off, the journey is the same for every business, as before.
 *
 * @phpstan-type Fit array{label: string, reason: string, source: ?string, before: ?string}
 */
class JourneyFit
{
    public const MUST = 'must';

    public const SHOULD = 'should';

    public const OPTIONAL = 'optional';

    public const LEFT_OUT = 'left_out';

    /** @var array<string, string> in the order a business sees them */
    public const LABELS = [
        self::MUST => 'Must do',
        self::SHOULD => 'Should do',
        self::OPTIONAL => 'If it suits you',
        self::LEFT_OUT => 'Left out',
    ];

    public function __construct(private JourneyFacts $facts, private JourneyFitFeature $feature) {}

    /**
     * What the business says or does comes before a rule: something left out that it asked for, or already has, is back.
     *
     * @param  Fit  $fit
     * @return Fit
     */
    public static function unless(bool $taken, array $fit): array
    {
        return $taken && $fit['label'] === self::LEFT_OUT
            ? ['label' => self::OPTIONAL, 'reason' => 'You brought this one back.', 'source' => null, 'before' => null] : $fit;
    }

    public function on(): bool
    {
        return $this->feature->available();
    }

    /**
     * What each of these processes is to this business, by template id.
     *
     * @param  Collection<int, ProcessTemplate>  $templates
     * @return array<int, Fit>
     */
    public function labels(Team $team, Collection $templates): array
    {
        $facts = $this->facts->for($team);
        $own = $this->own($team);
        $rules = self::rules();
        $out = [];

        foreach ($templates as $template) {
            $fit = isset($own[$template->slug])
                ? ['label' => self::SHOULD, 'reason' => 'Written for your kind of business.']
                : $this->first($rules['rules'][$template->slug] ?? [], $facts, IndustryPacks::industryOf($template->slug) === null ? '' : 'Written for your kind of business.');
            $out[(int) $template->id] = ['label' => $fit['label'], 'reason' => $fit['reason'], 'source' => $fit['source'] ?? null, 'before' => $fit['before'] ?? null];
        }

        return $out;
    }

    /**
     * The library processes written for exactly this kind of business, with the level each sits at.
     *
     * @return array<string, int> slug => level
     */
    public function own(Team $team): array
    {
        $own = [];
        foreach (BusinessKinds::of($team) as $kind) {
            $own += array_filter([(string) $kind['start'] => $kind['start'] === null ? 0 : BusinessKinds::START_LEVEL, (string) $kind['run'] => $kind['run'] === null ? 0 : BusinessKinds::RUN_LEVEL]);
        }

        return $own;
    }

    /**
     * The kinds of this business that InfoDot has a process for which is still being checked, so the page can say so. Nothing of it is shown.
     *
     * @return list<string>
     */
    public function waiting(Team $team): array
    {
        $published = ProcessTemplate::published()->whereIn('slug', array_keys($this->own($team)))->pluck('slug')->all();

        return array_column(array_filter(BusinessKinds::of($team), fn (array $kind): bool => $kind['start'] !== null && ! in_array($kind['start'], $published, true)), 'name');
    }

    /** @return list<string> the industries of this business: the one on its profile and those of its kinds */
    public function industries(Team $team): array
    {
        return array_values(array_unique(array_filter([$team->industry, ...array_column(BusinessKinds::of($team), 'industry')])));
    }

    /**
     * The level a business starts at, from the stage it gave: only levels it can see. The first level while it has not said.
     *
     * @param  list<int>  $levels
     */
    public function startLevel(Team $team, array $levels): int
    {
        $facts = $this->facts->for($team);
        $level = match ($facts['stage']) {
            'starting' => $facts['registered'] === true ? 2 : 1,
            'running' => 3,
            'growing' => $facts['employs'] === JourneySetting::YES && in_array(4, $levels, true) ? 4 : 5,
            'established' => 5,
            default => 1,
        };

        return in_array($level, $levels, true) ? $level : (int) reset($levels);
    }

    public function stage(Team $team): ?string
    {
        return $this->facts->for($team)['stage'];
    }

    /** @return array{default: string, rules: array<string, list<array{label: string, when: array<string, mixed>, reason: string, source?: string, before?: string}>>} */
    public static function rules(): array
    {
        static $rules = null;

        return $rules ??= require database_path('journey/rules.php');
    }

    /**
     * The first rule that holds. One that waits for a fact does not hold: it is never said that the law applies on a guess.
     *
     * @param  list<array{label: string, when: array<string, mixed>, reason: string, source?: string, before?: string}>  $rules
     * @param  array<string, mixed>  $facts
     * @return array{label: string, reason: string, source?: string, before?: string}
     */
    private function first(array $rules, array $facts, string $default): array
    {
        return array_find($rules, fn (array $rule): bool => $this->facts->holds($rule['when'], $facts) === true) ?? ['label' => self::SHOULD, 'reason' => $default];
    }
}
