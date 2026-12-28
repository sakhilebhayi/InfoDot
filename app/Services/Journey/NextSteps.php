<?php

namespace App\Services\Journey;

use App\Models\BusinessProcessVersion;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Decisions\InfoDotDecisions;
use App\Services\Processes\ProcessAccess;
use Illuminate\Support\Collection;

/**
 * Business journey, Phase C5: "Your next steps" on the desk. At most five things, from three real sources only, never a generic tip:
 * approvals waiting for this person (drafts sent for approval, steps asking for sign-off, and W5: steps someone else says are blocked),
 * steps given to this person (overdue first, steps on hold last, with the reason), and the journey's next move (the step up next, or the
 * first process of the current level not yet started).
 */
class NextSteps
{
    public const LIMIT = 5;

    public function __construct(private ProcessAccess $access, private JourneyDesk $desk, private InfoDotDecisions $decisions) {}

    /**
     * @param  array<string, mixed>|null  $desk  the journey desk already worked out for this company and person, if any
     * @return list<array{kind: string, title: string, why: string, url: string, key?: string, facts?: array<string, scalar|null>}>
     */
    public function for(Team $team, User $user, ?array $desk = null): array
    {
        $items = collect();

        $items = $items->merge($this->waiting($team, $user, self::LIMIT))->merge($this->given($team, $user, self::LIMIT));

        $desk ??= $this->desk->for($team, $user);
        $journey = $this->journey($team, $desk);
        if ($journey !== null && ! $items->contains(fn ($i) => $i['url'] === $journey['url'])) {
            $items->push($journey);
        }

        return $items->take(self::LIMIT)->values()->all();
    }

    /**
     * What waits for this person as an owner or administrator; nothing for anybody else. N4: each line carries a key that names it and the
     * facts behind it, so the one list of work (WorkList) can tell when a line set aside has changed.
     *
     * @return Collection<int, array{kind: string, title: string, why: string, url: string, key: string, facts: array<string, scalar|null>}>
     */
    public function waiting(Team $team, User $user, int $limit): Collection
    {
        if (! $this->access->approves($user, $team)) {
            return collect();
        }

        $drafts = $this->decisions->drafts($team)->limit($limit)->get()
            ->map(fn (BusinessProcessVersion $v) => ['kind' => 'approval', 'title' => 'Approve '.$v->name, 'why' => 'Sent for your approval', 'url' => route('business.processes.draft', [$team, $v->process]),
                'key' => 'draft:'.$v->id, 'facts' => ['sent' => $v->submitted_at?->toDateTimeString()]]);

        $signOffs = $this->decisions->signOffs($team)->where(fn ($q) => $q->whereNull('sign_off_asked_by')->orWhere('sign_off_asked_by', '!=', $user->id))
            ->with('run.process:id,name')->limit($limit)->get()
            ->map(fn (ProcessRunStep $s) => ['kind' => 'approval', 'title' => 'Sign off '.$s->title, 'why' => 'Ready for your sign-off in '.$s->run->process->name, 'url' => route('business.processes.run', [$team, $s->run]).'#step-'.$s->position,
                'key' => 'step:'.$s->id, 'facts' => self::facts($s)]);

        // W5: a blocked step needs someone who can clear the way; the person who said it is blocked already knows.
        $blocked = ProcessRunStep::whereNull('done_at')->where('hold', ProcessRunStep::BLOCKED)->where(fn ($q) => $q->whereNull('held_by')->orWhere('held_by', '!=', $user->id))
            ->whereHas('run', fn ($q) => $q->where('team_id', $team->id)->where('status', ProcessRun::OPEN))->with('run.process:id,name')->oldest('held_at')->limit($limit)->get()
            ->map(fn (ProcessRunStep $s) => ['kind' => 'blocked', 'title' => 'Unblock '.$s->title, 'why' => 'Blocked: '.$s->hold_reason.' In '.$s->run->process->name, 'url' => route('business.processes.run', [$team, $s->run]).'#step-'.$s->position,
                'key' => 'step:'.$s->id, 'facts' => self::facts($s)]);

        return $drafts->concat($signOffs)->concat($blocked);
    }

    /**
     * The open steps given to this person: overdue first, those on hold last.
     *
     * @return Collection<int, array{kind: string, title: string, why: string, url: string, key: string, facts: array<string, scalar|null>}>
     */
    public function given(Team $team, User $user, int $limit): Collection
    {
        return ProcessRunStep::whereNull('done_at')->where('assignee_id', $user->id)
            ->whereHas('run', fn ($q) => $q->where('team_id', $team->id)->where('status', ProcessRun::OPEN))->with('run.process:id,name')
            ->orderByRaw('hold is not null')->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')->limit($limit)->get()
            ->map(fn (ProcessRunStep $s) => [
                'kind' => 'mine',
                'title' => $s->title,
                'why' => ($s->isHeld()
                    ? ProcessRunStep::HOLDS[$s->hold].': '.rtrim((string) $s->hold_reason, '.')
                    : ($s->isOverdue() ? 'Overdue since '.$s->due_on->format('j M') : ($s->due_on ? 'Due '.$s->due_on->format('j M') : 'Given to you'))).', in '.$s->run->process->name,
                'url' => route('business.processes.run', [$team, $s->run]).'#step-'.$s->position,
                'key' => 'step:'.$s->id,
                'facts' => self::facts($s),
            ]);
    }

    /** @return array<string, scalar|null> what a person knew about a step when they set it aside */
    public static function facts(ProcessRunStep $step): array
    {
        return [
            'due' => $step->due_on?->toDateString(),
            'late' => $step->isOverdue() ?: null,
            'hold' => $step->hold,
            'given' => $step->assignee_id,
            'sign_off' => $step->sign_off_asked_at?->toDateTimeString(),
        ];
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

        $todo = JourneyDesk::queue($desk)->first();
        if ($todo !== null) {
            return ['kind' => 'journey', 'title' => 'Start '.$todo['template']->title, 'why' => $todo['goal'] !== null ? 'It helps with your goal “'.$todo['goal']->title.'”' : 'Next in your business journey, level '.$desk['current'], 'url' => route('business.processes.template', [$team, $todo['template']])];
        }

        return null;
    }
}
