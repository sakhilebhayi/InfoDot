<?php

namespace App\Services\Results;

use App\Models\BusinessGoal;
use App\Models\BusinessMilestone;
use App\Models\GuidanceResult;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Journey\JourneyDesk;
use App\Services\Journey\JourneyFit;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Guided onboarding G5: what a business has reached, each recorded once with how it is known. Finishing a process for the first time is done
 * in InfoDot, or reported by a Dot platform when every step was; a result, a goal reached and a finished level are confirmed by the
 * business. When the business takes its word back, the milestone goes too.
 */
class Milestones
{
    /** What still counts as open for a level: neither in place or finished, nor set aside. */
    private const SETTLED = ['done', 'in_place', 'not_for_us'];

    public function __construct(private DidItWorkFeature $feature, private JourneyDesk $desk, private JourneyFit $fit) {}

    public function runFinished(ProcessRun $run, ?User $user): void
    {
        if (! $this->feature->available()) {
            return;
        }

        $steps = $run->steps()->where(fn ($q) => $q->whereNull('outcome')->orWhere('outcome', '!=', ProcessRunStep::NOT_APPLICABLE))->pluck('outcome');
        $reported = $steps->isNotEmpty() && $steps->every(fn (?string $o): bool => $o === ProcessRunStep::VERIFIED);
        $this->reached($run->process->team, BusinessMilestone::PROCESS, (string) $run->process_id, 'Finished '.$run->process->name.' for the first time',
            $reported ? BusinessMilestone::BY_PLATFORM : BusinessMilestone::IN_INFODOT, $user);
        $this->levels($run->process->team, $user);
    }

    public function resultSaid(GuidanceResult $result, ?string $before, User $user): void
    {
        $process = $result->run->process;

        if ($result->result === GuidanceResult::WORKED) {
            $this->reached($process->team, BusinessMilestone::RESULT, (string) $process->id, $process->name.' worked', BusinessMilestone::BY_BUSINESS, $user);
        } elseif ($before === GuidanceResult::WORKED && ! $this->answeredWorked($process->id)) {
            BusinessMilestone::where('team_id', $process->team_id)->where('kind', BusinessMilestone::RESULT)->where('ref', (string) $process->id)->delete();
        }

        $this->levels($process->team, $user);
    }

    public function goalClosed(BusinessGoal $goal, User $user): void
    {
        if ($this->feature->available() && $goal->status === BusinessGoal::ACHIEVED) {
            $this->reached($goal->team, BusinessMilestone::GOAL, (string) $goal->id, 'Reached the goal: '.$goal->title, BusinessMilestone::BY_BUSINESS, $user);
        }
    }

    public function goalReopened(BusinessGoal $goal): void
    {
        BusinessMilestone::where('team_id', $goal->team_id)->where('kind', BusinessMilestone::GOAL)->where('ref', (string) $goal->id)->delete();
    }

    /** Records each level that is finished, and forgets one that no longer is. */
    public function levels(Team $team, ?User $user): void
    {
        if (! $this->feature->available()) {
            return;
        }

        foreach ($this->standing($team) as $n => $level) {
            if ($level['finished']) {
                $this->reached($team, BusinessMilestone::LEVEL, (string) $n, 'Finished level '.$n.', '.$level['name'], BusinessMilestone::BY_BUSINESS, $user);
            } else {
                BusinessMilestone::where('team_id', $team->id)->where('kind', BusinessMilestone::LEVEL)->where('ref', (string) $n)->delete();
            }
        }
    }

    /**
     * What each level still asks. A level is finished when every process that is a must for this business is in place, finished or set aside,
     * and the business has confirmed that at least one process of the level worked. While the journey does not know the kind of business,
     * every process of the level counts. A level with no must counts those the business should have, so one result alone never finishes it.
     *
     * @return array<int, array{name: string, needed: int, settled: int, worked: bool, finished: bool, asks: list<string>}>
     */
    public function standing(Team $team): array
    {
        $out = [];

        foreach ($this->desk->levelItems($team) as $n => ['level' => $level, 'items' => $items]) {
            $labelled = fn (string $label) => $items->filter(fn (array $i): bool => $i['fit'] === null || $i['fit']['label'] === $label);
            $must = $labelled(JourneyFit::MUST);
            $needed = $must->isNotEmpty() ? $must : $labelled(JourneyFit::SHOULD);
            $settled = $needed->whereIn('state', self::SETTLED)->count();
            $worked = $this->workedFor($team, $items->pluck('process.id')->filter()->all());
            $left = $needed->count() - $settled;
            $asks = array_values(array_filter([
                $left > 0 ? $left.' more '.Str::plural('process', $left).($this->fit->on() ? ($must->isNotEmpty() ? ' your business must have' : ' your business should have') : '').' in place, finished or set aside' : null,
                $worked ? null : 'your word that one of its processes worked, given on the page of a finished run',
            ]));
            $out[$n] = ['name' => (string) $level['name'], 'needed' => $needed->count(), 'settled' => $settled, 'worked' => $worked, 'finished' => $worked && $left === 0, 'asks' => $asks];
        }

        return $out;
    }

    /**
     * Whether the business has confirmed that one of these worked. Read from the milestone, which outlives the answer it came from.
     *
     * @param  array<int, int>  $processes
     */
    private function workedFor(Team $team, array $processes): bool
    {
        return $processes !== [] && BusinessMilestone::where('team_id', $team->id)->where('kind', BusinessMilestone::RESULT)->whereIn('ref', array_map(strval(...), $processes))->exists();
    }

    private function answeredWorked(int $process): bool
    {
        return GuidanceResult::where('result', GuidanceResult::WORKED)->whereHas('run', fn ($q) => $q->where('process_id', $process))->exists();
    }

    private function reached(Team $team, string $kind, string $ref, string $title, string $known, ?User $user, ?CarbonInterface $at = null): void
    {
        BusinessMilestone::insertOrIgnore(['team_id' => $team->id, 'kind' => $kind, 'ref' => $ref, 'title' => mb_substr($title, 0, 255), 'known' => $known, 'user_id' => $user?->id, 'reached_at' => $at ?? now()]);
    }
}
