<?php

namespace App\Services\Brains;

use App\Models\BusinessGoal;
use App\Models\ProcessTemplate;
use App\Models\Solutions;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentAccess;
use App\Services\Journey\BusinessGoals;
use App\Services\Journey\JourneyDesk;
use App\Services\Journey\JourneySetup;
use App\Services\Journey\ProcessRecommendations;
use App\Services\Platforms\PlatformAccess;
use App\Support\Processes\ProcessShape;
use Illuminate\Support\Collection;

/**
 * What Dot.Brains is told about one business, for one person (contract: Dot.Brains docs/contracts/INFODOT_BRAIN_CONTEXT.md §2).
 * Only what InfoDot holds and this person may see; nothing from another platform's records. Brains marks every fact with where
 * it came from and never treats a discussion as policy, so `verified` is sent as it is.
 */
final class BrainContext
{
    /** How the journey desk's states read to Brains. */
    private const STATES = ['done' => 'adopted', 'ready' => 'adopted', 'in_place' => 'adopted', 'running' => 'running', 'draft' => 'draft', 'todo' => 'todo', 'not_for_us' => 'not_for_us'];

    /** People per size band, for the maturity when no head count was given. */
    private const BAND_PEOPLE = ['solo' => 1, '2-5' => 5, '6-20' => 20, '21-100' => 100, '100+' => 250];

    public function __construct(
        private ProcessRecommendations $recommendations,
        private JourneyDesk $desk,
        private JourneySetup $setup,
        private BusinessGoals $goals,
        private PlatformAccess $access,
        private DepartmentAccess $departments,
    ) {}

    /** @return array<string, mixed> */
    public function for(Team $company, User $person): array
    {
        $profile = $company->profile()->first();
        $facts = $this->recommendations->facts($company);
        $level = $this->setup->currentLevel($company);
        $items = $this->desk->levelItems($company, $person);

        return [
            'contract' => 1,
            'as_of' => now()->toIso8601ZuluString(),
            'company' => ['uuid' => (string) $company->uuid, 'name' => (string) $company->name],
            'maturity' => self::maturity($facts['stage'], $facts['employees'], $facts['size'], filled($profile?->registration_number)),
            'profile' => [
                'trading_name' => $profile?->trading_name,
                'industry' => $facts['industry'],
                'business_type' => $profile?->business_type,
                'size_band' => $facts['size'] === null ? null : (string) config('onboarding.size_bands.'.$facts['size']),
                'employee_count' => $facts['employees'],
                'stage' => $facts['stage'] === null ? null : (string) config('onboarding.stages.'.$facts['stage']),
                'registration_number' => filled($profile?->registration_number) ? 'registered' : null,
                'offering' => $profile?->products_services ?: $facts['offering'],
                'description' => $profile?->description,
                'regions' => array_values(array_filter(array_map('trim', explode(',', (string) ($profile === null ? '' : $profile->regions))))),
                'objectives' => array_map(fn (string $k) => (string) config('onboarding.objectives.'.$k.'.label', $k), $facts['objectives'] ?? []),
                'challenges' => array_map(fn (string $k) => (string) config('journey.challenges.'.$k, $k), $facts['challenges'] ?? []),
            ],
            'goals' => $this->goals->canRead($person, $company) ? $this->openGoals($company, $person) : [],
            'processes' => $this->processes($items),
            'journey' => ['level' => ProcessShape::JOURNEY_LEVELS[$level]['name'] ?? null],
            'templates' => $this->templates($items, $level),
            'solutions' => $this->solutions($company),
            'platforms' => array_values(array_filter($facts['holds'], fn (string $key) => $key !== 'infodot' && $this->access->decideFor($person, $company, $key)->allowed)),
        ];
    }

    /** Brains' six bands, from the stage the business gave and its size. Unsure means smaller. */
    public static function maturity(?string $stage, ?int $employees, ?string $band, bool $registered): string
    {
        $people = $employees ?? ($band !== null ? (self::BAND_PEOPLE[$band] ?? null) : null);

        return match (true) {
            $stage === 'idea' => 'idea',
            $stage === 'starting' || $stage === null && $people === null => $registered ? 'registered' : 'idea',
            $people === null => match ($stage) {
                'growing' => 'growing', 'established' => 'established', default => 'small'
            },
            $people <= 1 => 'registered',
            $people <= 10 => 'small',
            $people <= 50 => 'growing',
            $people <= 250 => 'established',
            default => 'large',
        };
    }

    /** @return list<array<string, string|null>> */
    private function openGoals(Team $company, User $person): array
    {
        return $this->departments->goals(BusinessGoal::where('team_id', $company->id)->where('status', BusinessGoal::OPEN), $person, $company)->with(['entries' => fn ($q) => $q->latest('recorded_on')->limit(1)])
            ->orderBy('due_on')->limit(10)->get()
            ->map(fn (BusinessGoal $g) => [
                'title' => $g->title,
                'target' => $g->target_value.' '.$g->unit.' (from '.$g->start_value.')',
                'progress' => ($e = $g->entries->first()) === null ? null : 'latest '.$e->value.' '.$g->unit.' on '.$e->recorded_on->toDateString(),
                'due' => $g->due_on->toDateString(),
            ])->values()->all();
    }

    /**
     * @param  array<int, array{level: array<string, string>, items: Collection<int, array<string, mixed>>}>  $items
     * @return list<array<string, mixed>>
     */
    private function processes(array $items): array
    {
        $out = [];

        foreach ($items as $n => $level) {
            foreach ($level['items'] as $item) {
                // What a rule left out says nothing the business said itself.
                if ($item['state'] === 'todo' || ($item['state'] === 'not_for_us' && $item['answer'] === null)) {
                    continue;
                }

                $out[] = ['name' => $item['template']->title, 'status' => self::STATES[$item['state']] ?? 'todo', 'level' => $level['level']['name'],
                    'steps_done' => $item['steps_done'], 'steps_total' => $item['steps_total']];
            }
        }

        return array_slice($out, 0, 40);
    }

    /**
     * The library processes still to do at this business's level and the next one: what Brains may suggest, with the platform each runs on.
     *
     * @param  array<int, array{level: array<string, string>, items: Collection<int, array<string, mixed>>}>  $items
     * @return list<array<string, mixed>>
     */
    private function templates(array $items, int $level): array
    {
        $out = [];

        foreach ([$level, $level + 1] as $n) {
            foreach (($items[$n]['items'] ?? collect())->filter(fn (array $i): bool => $i['state'] === 'todo' && ! JourneyDesk::isOffer($i)) as $item) {
                /** @var ProcessTemplate $t */
                $t = $item['template'];
                $platform = ((array) $t->platforms)[0] ?? null;
                $out[] = ['name' => $t->title, 'level' => $items[$n]['level']['name'], 'fits' => true,
                    'steps' => array_map(fn (array $step) => ['step' => (string) $step['title'], 'platform' => $platform, 'kind' => null], array_slice((array) $t->steps, 0, 12))];
            }
        }

        return array_slice($out, 0, 12);
    }

    /** @return list<array<string, mixed>> */
    private function solutions(Team $company): array
    {
        return Solutions::where('team_id', $company->id)->whereNull('hidden_at')->whereNull('withdrawn_at')->latest('id')->limit(10)->get()
            ->map(fn (Solutions $s) => ['id' => $s->id, 'title' => $s->solution_title, 'summary' => mb_substr(strip_tags((string) $s->solution_description), 0, 1500), 'verified' => $s->verified_at !== null])
            ->values()->all();
    }
}
