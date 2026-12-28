<?php

namespace App\Services\Journey;

use App\Models\CustomerMethodSetAside;
use App\Models\GuidanceResult;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\ProcessAccess;
use App\Services\Results\DidItWorkFeature;
use App\Support\BusinessKinds;
use App\Support\Processes\CustomerMethods;
use Illuminate\Support\Collection;

/**
 * Customer acquisition C2 (owner brief 2026-12-27): which ways of finding customers suit a business, in order and with the reason for each.
 * Fixed rules in database/processes/customer_fit.php. A visitor answers the questions on the page and nothing is kept; for a business the
 * answers come from what it told InfoDot.
 *
 * @phpstan-type Answers array{kind: ?string, have: ?string, spend: bool}
 * @phpstan-type Way array{template: ProcessTemplate, reason: string, cost: string, first: ?string}
 */
class CustomerFit
{
    /** The questions on the page, and what the answer to "do you have customers yet?" means as a stage. */
    public const HAVE = ['no' => 'Not yet', 'yes' => 'Yes'];

    /** The ways to begin with. */
    public const START_WITH = 3;

    private const STAGE_OF = ['no' => 'starting', 'yes' => 'running'];

    public function __construct(private JourneyFacts $facts, private ProcessAccess $access) {}

    /** @return array{buyers: array<string, list<string>>, rules: array<string, list<array{label: string, when: array<string, mixed>, reason: string, rank?: int}>>, by_hand: array<string, array<string, string>>} */
    public static function file(): array
    {
        static $file = null;

        return $file ??= require database_path('processes/customer_fit.php');
    }

    /**
     * The answers a business has already given.
     *
     * @return Answers
     */
    public function answersOf(Team $team): array
    {
        $stage = $this->facts->for($team)['stage'];

        return [
            'kind' => array_key_first(BusinessKinds::of($team)),
            'have' => $stage === null ? null : (in_array($stage, ['idea', 'starting'], true) ? 'no' : 'yes'),
            'spend' => true,
        ];
    }

    /**
     * The published ways in the order that suits these answers.
     *
     * @param  Answers  $answers
     * @param  Collection<string, ProcessTemplate>  $published  by slug
     * @param  Team|null  $team  whose own facts count, while the answers are the ones it gave
     * @param  User|null  $viewer  who is looking: what the business said about a way it tried is used only when this person may see that work
     * @return array{start: list<Way>, fits: list<Way>, later: list<Way>, unlikely: list<Way>, aside: list<Way>}
     */
    public function order(array $answers, Collection $published, ?Team $team = null, ?User $viewer = null): array
    {
        $facts = $this->factsFor($answers, $team);
        $byHand = self::file()['by_hand'][(string) $answers['kind']] ?? [];
        $aside = $team === null ? [] : CustomerMethodSetAside::where('team_id', $team->id)->pluck('slug')->all();
        $tried = $team === null || $viewer === null ? [] : $this->tried($team, $viewer);
        $out = ['fits' => [], 'later' => [], 'unlikely' => [], 'aside' => []];

        foreach (CustomerMethods::groups($published) as $group) {
            foreach ($group['methods'] as $method) {
                $slug = $method['template']->slug;
                $rule = $this->ruleFor($slug, $facts);
                $label = $rule['label'];
                $rank = $rule['rank'] ?? 0;
                $reason = $rule['reason'];

                if ($label === 'fits' && isset($byHand[$slug])) {
                    $rank = array_search($slug, array_keys($byHand), true) + 2;
                    $reason = $byHand[$slug];
                }
                if ($label === 'fits' && ! $answers['spend'] && $method['cost'] === CustomerMethods::COSTS['money']) {
                    [$label, $reason] = ['later', 'It needs a budget, and you said you cannot spend money now.'];
                }

                // What happened here counts for more than what is usual.
                [$label, $rank, $reason] = match ($tried[$slug] ?? null) {
                    GuidanceResult::WORKED => ['fits', 0, 'You said this worked for you. Do it again.'],
                    GuidanceResult::PARTLY => ['fits', 1, 'You said this partly worked. Change one thing and try again.'],
                    GuidanceResult::FAILED => ['later', $rank, 'You tried this and said it did not work. Try another way first.'],
                    default => [$label, $rank, $reason],
                };

                $out[in_array($slug, $aside, true) ? 'aside' : $label][] = ['rank' => $rank, 'way' => [
                    'template' => $method['template'], 'reason' => $reason, 'cost' => $method['cost'], 'first' => $method['first'],
                ]];
            }
        }

        $ways = array_map(fn (array $list): array => array_column(array_values(collect($list)->sortBy('rank')->all()), 'way'), $out);

        return [
            'start' => array_slice($ways['fits'], 0, self::START_WITH),
            'fits' => array_slice($ways['fits'], self::START_WITH),
            'later' => $ways['later'],
            'unlikely' => $ways['unlikely'],
            'aside' => $ways['aside'],
        ];
    }

    /**
     * The business's last answer to "did it work?" for each way it finished.
     *
     * @return array<string, string> by slug
     */
    private function tried(Team $team, User $viewer): array
    {
        if (! app(DidItWorkFeature::class)->available()) {
            return [];
        }

        return GuidanceResult::where('team_id', $team->id)->whereNotNull('run_id')->where('result', '!=', GuidanceResult::NOT_YET)
            ->whereHas('run.process.sourceTemplate', fn ($template) => $template->whereIn('slug', CustomerMethods::slugs()))
            ->with('run.process.sourceTemplate:id,slug')->orderBy('updated_at')->orderBy('id')->get()
            ->filter(fn (GuidanceResult $said): bool => $said->run !== null && $this->access->canViewRun($viewer, $said->run))
            ->mapWithKeys(fn (GuidanceResult $said): array => [(string) $said->run?->process->sourceTemplate?->slug => $said->result])
            ->all();
    }

    /**
     * What the rules are checked against. The business's own facts are used for its own kinds; another kind chosen on the page says only what
     * is usual for that kind.
     *
     * @param  Answers  $answers
     * @return array<string, mixed>
     */
    private function factsFor(array $answers, ?Team $team): array
    {
        $kinds = $team === null ? [] : BusinessKinds::of($team);
        $own = $team !== null && ($answers['kind'] === null || isset($kinds[$answers['kind']]));
        $stage = self::STAGE_OF[(string) $answers['have']] ?? null;

        if ($own) {
            $facts = $this->facts->for($team);
            $said = $facts['stage'] === null ? null : (in_array($facts['stage'], ['idea', 'starting'], true) ? 'no' : 'yes');

            // "Yes" on the page is less than what the business said about itself, so its own stage stays unless the answer differs.
            return [...$facts, 'stage' => $said === $answers['have'] ? $facts['stage'] : $stage, 'buyers' => $this->buyers(array_keys($kinds), $facts['model'])];
        }

        $kind = BusinessKinds::find($answers['kind']);
        $traits = $kind === null ? [] : array_combine(BusinessKinds::TRAITS, array_map(fn (string $t): bool => in_array($t, $kind['traits'], true), BusinessKinds::TRAITS));

        return [...$traits, 'stage' => $stage, 'buyers' => $kind === null ? null : $this->buyers([(string) $answers['kind']], null)];
    }

    /**
     * Who buys from the business: what is usual for its kinds, narrowed by who it says it sells to. Null while nothing is known.
     *
     * @param  list<string>  $kinds
     * @return list<string>|null
     */
    private function buyers(array $kinds, ?string $model): ?array
    {
        $usual = array_values(array_unique(array_merge(...array_map(fn (string $kind): array => self::file()['buyers'][$kind] ?? [], $kinds), ...[[]])));
        $organisations = ['businesses', 'government'];

        $buyers = match ($model) {
            'businesses' => array_values(array_unique(['businesses', ...array_intersect($usual, $organisations)])),
            'public' => array_values(array_diff($usual, $organisations)) ?: ['homes'],
            'both' => array_values(array_unique([...$usual, 'businesses', 'homes'])),
            default => $usual,
        };

        return $buyers === [] ? null : $buyers;
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array{label: string, when: array<string, mixed>, reason: string, rank?: int}
     */
    private function ruleFor(string $slug, array $facts): array
    {
        return array_find(self::file()['rules'][$slug] ?? [], fn (array $rule): bool => $this->facts->holds($rule['when'], $facts) === true)
            ?? ['label' => 'fits', 'when' => [], 'rank' => 99, 'reason' => ''];
    }
}
