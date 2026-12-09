<?php

namespace App\Services\Journey;

use App\Models\BusinessProcessVersion;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Processes\ProcessAccess;
use Illuminate\Support\Collection;

/**
 * Business journey, Phase C5: "Your next steps" on the desk. At most five things, from three real sources only, never a generic tip:
 * approvals waiting for this person (drafts sent for approval, steps asking for sign-off), steps given to this person (overdue first), and
 * the journey's next move (the step up next, or the first process of the current level not yet started).
 */
class NextSteps
{
    public const LIMIT = 5;

    public function __construct(private ProcessAccess $access, private JourneyDesk $desk) {}

    /**
     * @param  array<string, mixed>|null  $desk  the journey desk already worked out for this company and person, if any
     * @return list<array{kind: string, title: string, why: string, url: string}>
     */
    public function for(Team $team, User $user, ?array $desk = null): array
    {
        $items = collect();

        if ($this->access->approves($user, $team)) {
            $items = $items->merge($this->approvals($team, $user));
        }

        $items = $items->merge($this->mine($team, $user));

        $desk ??= $this->desk->for($team, $user);
        $journey = $this->journey($team, $desk);
        if ($journey !== null && ! $items->contains(fn ($i) => $i['url'] === $journey['url'])) {
            $items->push($journey);
        }

        return $items->take(self::LIMIT)->values()->all();
    }

    /** @return Collection<int, array{kind: string, title: string, why: string, url: string}> */
    private function approvals(Team $team, User $user): Collection
    {
        $drafts = BusinessProcessVersion::where('status', BusinessProcessVersion::DRAFT)->whereNotNull('submitted_at')
            ->whereHas('process', fn ($q) => $q->where('team_id', $team->id))->with('process:id,team_id,uuid,name')->oldest('submitted_at')->limit(self::LIMIT)->get()
            ->map(fn (BusinessProcessVersion $v) => ['kind' => 'approval', 'title' => 'Approve '.$v->name, 'why' => 'Sent for your approval', 'url' => route('business.processes.draft', [$team, $v->process])]);

        $signOffs = ProcessRunStep::whereNull('done_at')->whereNotNull('sign_off_asked_at')->where(fn ($q) => $q->whereNull('sign_off_asked_by')->orWhere('sign_off_asked_by', '!=', $user->id))
            ->whereHas('run', fn ($q) => $q->where('team_id', $team->id)->where('status', ProcessRun::OPEN))->with('run.process:id,name')->oldest('sign_off_asked_at')->limit(self::LIMIT)->get()
            ->map(fn (ProcessRunStep $s) => ['kind' => 'approval', 'title' => 'Sign off '.$s->title, 'why' => 'Ready for your sign-off in '.$s->run->process->name, 'url' => route('business.processes.run', [$team, $s->run]).'#step-'.$s->position]);

        return $drafts->concat($signOffs);
    }

    /** @return Collection<int, array{kind: string, title: string, why: string, url: string}> */
    private function mine(Team $team, User $user): Collection
    {
        return ProcessRunStep::whereNull('done_at')->where('assignee_id', $user->id)
            ->whereHas('run', fn ($q) => $q->where('team_id', $team->id)->where('status', ProcessRun::OPEN))->with('run.process:id,name')
            ->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')->limit(self::LIMIT)->get()
            ->map(fn (ProcessRunStep $s) => [
                'kind' => 'mine',
                'title' => $s->title,
                'why' => ($s->isOverdue() ? 'Overdue since '.$s->due_on->format('j M') : ($s->due_on ? 'Due '.$s->due_on->format('j M') : 'Given to you')).', in '.$s->run->process->name,
                'url' => route('business.processes.run', [$team, $s->run]).'#step-'.$s->position,
            ]);
    }

    /**
     * @param  array<string, mixed>  $desk
     * @return array{kind: string, title: string, why: string, url: string}|null
     */
    private function journey(Team $team, array $desk): ?array
    {
        $next = $desk['next'];
        if ($next instanceof ProcessRunStep) {
            return ['kind' => 'journey', 'title' => $next->title, 'why' => 'Next in your business journey: '.$next->run->process->name, 'url' => route('business.processes.run', [$team, $next->run]).'#step-'.$next->position];
        }

        $todo = collect($desk['items'])->firstWhere('state', 'todo');
        if ($todo !== null) {
            return ['kind' => 'journey', 'title' => 'Start '.$todo['template']->title, 'why' => 'Next in your business journey, level '.$desk['current'], 'url' => route('business.processes.template', [$team, $todo['template']])];
        }

        return null;
    }
}
