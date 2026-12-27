<?php

namespace App\Services\Results;

use App\Models\BusinessGoal;
use App\Models\BusinessGoalEntry;
use App\Models\BusinessMilestone;
use App\Models\BusinessProcess;
use App\Models\GuidanceResult;
use App\Models\ProcessRunStep;
use App\Models\Questions;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentAccess;
use App\Services\Journey\GoalsFeature;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Guided onboarding G5: what the activity page adds to a business's history once this is on: its goals, the questions asked for it, what it
 * said about its results, and its milestones. Read from the records themselves, each cut to what the reader may see, so a private department
 * stays private. A person's own answer about a guide is never here.
 *
 * @phpstan-type Entry array{key: string, title: string, what: string, who: ?string, at: CarbonInterface, url: ?string, priority: string}
 */
class BusinessHistory
{
    private const MOST = 200;

    public function __construct(private DidItWorkFeature $feature, private DepartmentAccess $departments, private GoalsFeature $goals) {}

    /** @return list<Entry> */
    public function entries(Team $team, User $user, CarbonInterface $since, CarbonInterface $until): array
    {
        if (! $this->feature->available()) {
            return [];
        }

        return [...$this->goals($team, $user, $since, $until), ...$this->questions($team, $user, $since, $until), ...$this->results($team, $user, $since, $until),
            // A result and a goal are already told by their own lines.
            ...$this->milestones($team, $user)->whereIn('kind', [BusinessMilestone::PROCESS, BusinessMilestone::LEVEL])->filter(fn (BusinessMilestone $m): bool => $m->reached_at >= $since && $m->reached_at < $until)
                ->map(fn (BusinessMilestone $m): array => self::line('milestone:'.$m->id, $m->title, 'Milestone. '.BusinessMilestone::KNOWN[$m->known], null, $m->reached_at, null))->values()->all()];
    }

    /** @return Collection<int, BusinessMilestone> newest first, only those about what this person may see */
    public function milestones(Team $team, User $user): Collection
    {
        $all = BusinessMilestone::where('team_id', $team->id)->orderByDesc('reached_at')->orderByDesc('id')->limit(self::MOST)->get()->toBase();
        $ids = fn (string ...$kinds): array => $all->whereIn('kind', $kinds)->pluck('ref')->map(fn (string $ref): int => (int) $ref)->all();
        $processes = $this->departments->processes(BusinessProcess::where('team_id', $team->id)->whereIn('id', $ids(BusinessMilestone::PROCESS, BusinessMilestone::RESULT)), $user, $team)->pluck('id')->flip();
        $goals = $this->departments->goals(BusinessGoal::where('team_id', $team->id)->whereIn('id', $ids(BusinessMilestone::GOAL)), $user, $team)->pluck('id')->flip();

        return $all->filter(fn (BusinessMilestone $m): bool => match ($m->kind) {
            BusinessMilestone::LEVEL => true,
            BusinessMilestone::GOAL => $goals->has((int) $m->ref),
            default => $processes->has((int) $m->ref),
        })->values();
    }

    /** @return list<Entry> */
    private function goals(Team $team, User $user, CarbonInterface $since, CarbonInterface $until): array
    {
        if (! $this->goals->available()) {
            return [];
        }

        $goals = $this->departments->goals(BusinessGoal::where('team_id', $team->id), $user, $team)->with('closer:id,name')->get()->keyBy('id');
        $url = fn (BusinessGoal $g): string => route('business.goals.show', [$team, $g]);
        $within = fn (?CarbonInterface $at): bool => $at !== null && $at >= $since && $at < $until;

        return [
            ...$goals->filter(fn (BusinessGoal $g): bool => $within($g->created_at))->map(fn (BusinessGoal $g): array => self::line('goal:'.$g->id, $g->title, 'Goal set', null, $g->created_at, $url($g)))->values()->all(),
            ...$goals->filter(fn (BusinessGoal $g): bool => $within($g->closed_at))->map(fn (BusinessGoal $g): array => self::line('goal:'.$g->id, $g->title, $g->status === BusinessGoal::ACHIEVED ? 'Goal reached. Confirmed by the business' : 'Goal closed', $g->closer?->name, $g->closed_at, $url($g)))->values()->all(),
            ...BusinessGoalEntry::whereIn('goal_id', $goals->keys())->where('created_at', '>=', $since)->where('created_at', '<', $until)->latest('id')->limit(self::MOST)->get()
                ->map(fn (BusinessGoalEntry $e): array => self::line('goal:'.$e->goal_id, $goals[$e->goal_id]->title, 'New figure: '.BusinessGoal::figure($e->value).' '.$goals[$e->goal_id]->unit, null, $e->created_at, $url($goals[$e->goal_id])))->values()->all(),
        ];
    }

    /** @return list<Entry> the company's own questions, and those asked from a step of its work, under the usual rules on who may read them */
    private function questions(Team $team, User $user, CarbonInterface $since, CarbonInterface $until): array
    {
        $steps = $this->departments->steps(ProcessRunStep::whereHas('run', fn ($q) => $q->where('team_id', $team->id)), $user, $team)->select('process_run_steps.id');

        return Questions::query()->where('created_at', '>=', $since)->where('created_at', '<', $until)
            ->where(fn ($q) => $q->whereIn('process_run_step_id', $steps)->orWhere(fn ($own) => $own->where('team_id', $team->id)->whereNull('process_run_step_id')))
            ->with('user:id,name')->latest('id')->limit(self::MOST)->get()
            ->map(fn (Questions $q): array => self::line('question:'.$q->id, $q->question, $q->visibility === 'private' ? 'Question asked inside the business' : 'Question asked', $q->user->name, $q->created_at, route('questions.view', ['qid' => $q->id])))->values()->all();
    }

    /** @return list<Entry> */
    private function results(Team $team, User $user, CarbonInterface $since, CarbonInterface $until): array
    {
        return GuidanceResult::where('team_id', $team->id)->whereNotNull('run_id')->where('result', '!=', GuidanceResult::NOT_YET)->where('updated_at', '>=', $since)->where('updated_at', '<', $until)
            ->with(['run.process', 'sayer:id,name'])->latest('id')->limit(self::MOST)->get()
            ->filter(fn (GuidanceResult $r): bool => $r->run !== null && $this->departments->seesRun($user, $r->run->setRelation('process', $r->run->process->setRelation('team', $team))))
            ->map(fn (GuidanceResult $r): array => self::line('result:'.$r->id, $r->run->process->name, $r->words().', the business said', $r->sayer?->name, $r->updated_at, route('business.processes.run', [$team, $r->run]).'#did-it-work'))->values()->all();
    }

    /** @return Entry */
    private static function line(string $key, string $title, string $what, ?string $who, CarbonInterface $at, ?string $url): array
    {
        return ['key' => $key, 'title' => $title, 'what' => $what, 'who' => $who, 'at' => $at, 'url' => $url, 'priority' => 'normal'];
    }
}
