<?php

namespace App\Services\Journey;

use App\Models\JourneySetting;
use App\Models\Team;
use App\Models\TeamProfile;
use App\Support\BusinessKinds;
use App\Support\Industry;
use Illuminate\Support\Facades\DB;

/**
 * What a business has said about itself, and whether a rule's conditions hold for it. Read by the recommendations
 * (config/process_recommendations.php) and by the journey's own rules (database/journey/rules.php), so both mean the same thing by the
 * same word. A fact the business has not given is null and is never guessed.
 */
class JourneyFacts
{
    /** How each offering reads after "You sell". */
    public const OFFERING_WORDS = ['products' => 'products', 'services' => 'services', 'both' => 'products and services'];

    /** @var list<string> facts that are one value, and hold when it is among the wanted ones */
    private const ONE_OF = ['industry', 'stage', 'offering', 'model', 'size', 'legal', 'employs'];

    /** @var list<string> facts that are yes or no */
    private const YES_OR_NO = ['registered', ...BusinessKinds::TRAITS];

    /**
     * @return array{industry: ?string, stage: ?string, offering: ?string, model: ?string, size: ?string, employees: ?int, employs: ?string, legal: ?string, registered: ?bool, challenges: ?list<string>, objectives: ?list<string>, holds: list<string>, stock: ?bool, premises: ?bool, jobs: ?bool, equipment: ?bool, food: ?bool}
     */
    public function for(Team $team): array
    {
        $profile = $team->profile()->first();
        $known = fn (?string $value, array $options): ?string => $value !== null && array_key_exists($value, $options) ? $value : null;
        $list = function (mixed $values, array $options): ?array {
            $values = array_values(array_filter((array) ($values ?? []), fn ($v) => is_string($v) && array_key_exists($v, $options)));

            return $values === [] ? null : $values;
        };

        // The employee count when the business gave one; none when it says it employs nobody and has no plan to; otherwise not known.
        $employs = $known(JourneySetting::where('team_id', $team->id)->value('employs'), JourneySetting::EMPLOYS);
        $employees = $profile->employee_count ?? ($employs === JourneySetting::NONE ? 0 : null);
        $offering = $known($profile?->offering, self::OFFERING_WORDS);
        $traits = BusinessKinds::traitsOf($team);

        return [
            'industry' => Industry::valid($team->industry) ? (string) $team->industry : null,
            'stage' => $known($profile?->stage, (array) config('onboarding.stages')),
            'offering' => $offering,
            'model' => $known($profile?->business_model, (array) config('journey.business_models')),
            'size' => $known($profile?->size_band, (array) config('onboarding.size_bands')),
            'employees' => $employees,
            'employs' => (int) $employees > 0 ? JourneySetting::YES : $employs,
            'legal' => $known($profile?->business_type, TeamProfile::BUSINESS_TYPES),
            // Only a number says it is registered: no number may only mean it was not filled in.
            'registered' => filled($profile?->registration_number) ? true : null,
            'challenges' => $list($profile?->challenges, (array) config('journey.challenges')),
            'objectives' => $list($profile?->objectives, (array) config('onboarding.objectives')),
            'holds' => DB::table('platform_entitlements')->where('team_id', $team->id)->whereIn('status', ['active', 'trial'])
                ->distinct()->pluck('platform_key')->map(fn ($k) => (string) $k)->all(),
            ...$traits,
            // What the business says it sells comes before what its kind usually sells.
            'stock' => match ($offering) {
                'products', 'both' => true,
                // A restaurant may well say it sells a service: it still keeps food to sell.
                'services' => $traits['food'] === true,
                default => $traits['stock'],
            },
        ];
    }

    /**
     * Whether every condition of a rule holds: true, false, or the list of facts still to be given when every condition that could be
     * decided holds. A rule with a condition this class does not know never holds: it must rest on a fact.
     *
     * @param  array<string, mixed>  $when
     * @param  array<string, mixed>  $facts
     * @return bool|list<string>
     */
    public function holds(array $when, array $facts): bool|array
    {
        $missing = [];

        foreach ($when as $condition => $wanted) {
            $fact = match (true) {
                $condition === 'lacks' => $facts['holds'] ?? [],
                $condition === 'employees_below' => $facts['employees'] ?? null,
                in_array($condition, ['employees', 'challenges', 'objectives', 'buyers', ...self::ONE_OF, ...self::YES_OR_NO], true) => $facts[$condition] ?? null,
                default => false,
            };

            if ($fact === null) {
                $missing[] = (string) $condition;

                continue;
            }

            $ok = match (true) {
                in_array($condition, self::ONE_OF, true) => in_array($fact, (array) $wanted, true),
                in_array($condition, self::YES_OR_NO, true) => $fact === $wanted,
                $condition === 'employees' => (int) $fact >= max(1, (int) $wanted),
                $condition === 'employees_below' => (int) $fact < (int) $wanted,
                $condition === 'challenges', $condition === 'objectives', $condition === 'buyers' => array_intersect((array) $fact, (array) $wanted) !== [],
                $condition === 'lacks' => array_intersect((array) $fact, (array) $wanted) === [],
                default => false,
            };

            if (! $ok) {
                return false;
            }
        }

        return $missing === [] ? true : $missing;
    }
}
