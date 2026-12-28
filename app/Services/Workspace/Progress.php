<?php

namespace App\Services\Workspace;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessVersion;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentAccess;
use App\Services\Journey\JourneyDesk;
use App\Services\Journey\JourneySetup;
use App\Services\Platforms\CompanyCatalogue;
use App\Services\Processes\ProcessAccess;
use App\Support\CompanyEssentials;
use App\Support\Processes\Rhythm;

/**
 * Business workspace, W2: where the business stands. Built only from what the company has actually done or said: processes in place or
 * completed, processes being worked on, what is still outstanding at each level, the company page essentials and the platforms in use.
 * Processes the company marked "not for us" are left out of every count, so nothing irrelevant is held against it. It measures how far the
 * business has developed, never whether it will succeed.
 */
class Progress
{
    /** Journey item states, grouped the way the page talks about them. */
    public const ESTABLISHED = ['in_place', 'done'];

    public const WORKING = ['running', 'ready', 'draft'];

    public function __construct(private JourneyDesk $desk, private JourneySetup $setup, private ProcessAccess $access, private DepartmentAccess $departments) {}

    /**
     * @return array{
     *     current: int,
     *     levels: array<int, array{name: string, about: string, established: list<array{title: string, url: string}>, working: list<array{title: string, url: string, note: string}>, outstanding: list<array{title: string, url: string, note: string}>, set_aside: int, optional: int, counted: int}>,
     *     established: int, counted: int,
     *     attention: list<array{title: string, why: string, url: string}>,
     *     essentials: array<string, bool>,
     *     platforms: list<string>,
     *     people: int,
     *     focus: ?array{title: string, url: string, note: string, level: string}
     * }
     */
    public function for(Team $team, User $user): array
    {
        $current = $this->setup->currentLevel($team);
        $levels = [];
        $established = 0;
        $counted = 0;
        $focus = null;

        foreach ($this->desk->levelItems($team, $user) as $n => ['level' => $level, 'items' => $items]) {
            $row = ['name' => (string) $level['name'], 'about' => (string) $level['about'], 'established' => [], 'working' => [], 'outstanding' => [], 'set_aside' => 0, 'optional' => 0, 'counted' => 0];

            foreach ($items as $item) {
                $title = (string) $item['template']->title;
                $url = $item['process'] instanceof BusinessProcess
                    ? route('business.processes.show', [$team, $item['process']])
                    : route('business.processes.template', [$team, $item['template']]);

                match (true) {
                    $item['state'] === 'not_for_us' => $row['set_aside']++,
                    in_array($item['state'], self::ESTABLISHED, true) => $row['established'][] = ['title' => $title, 'url' => $url],
                    in_array($item['state'], self::WORKING, true) => $row['working'][] = ['title' => $title, 'url' => $url, 'note' => $this->note($item)],
                    JourneyDesk::isOffer($item) => $row['optional']++,
                    default => $row['outstanding'][] = ['title' => $title, 'url' => $url, 'note' => ($gap = JourneyDesk::gap($item)) === null ? '' : $gap.'.'],
                };
            }

            $row['counted'] = count($row['established']) + count($row['working']) + count($row['outstanding']);
            $established += count($row['established']);
            $counted += $row['counted'];

            // The one thing to prioritise: the first outstanding process at the company's level, or the nearest level after it.
            if ($focus === null && $n >= $current && $row['outstanding'] !== []) {
                $focus = $row['outstanding'][0] + ['level' => $row['name']];
            }

            $levels[$n] = $row;
        }

        $rows = CompanyCatalogue::shared()->rows($user, $team);

        return [
            'current' => $current,
            'levels' => $levels,
            'established' => $established,
            'counted' => $counted,
            'attention' => $this->attention($team, $user),
            'essentials' => CompanyEssentials::check($team),
            'platforms' => $rows->filter(fn (array $row) => $row['held'] === true && $row['open'] === true)->pluck('name')->map(fn ($n) => (string) $n)->values()->all(),
            'people' => $team->allUsers()->count(),
            'focus' => $focus,
        ];
    }

    /** @param  array<string, mixed>  $item */
    private function note(array $item): string
    {
        return match ($item['state']) {
            'running' => $item['steps_done'].' of '.$item['steps_total'].' steps done',
            'ready' => 'Approved, not started yet',
            default => 'Being written',
        };
    }

    /**
     * What needs attention across the company: overdue steps, processes due for review, and drafts waiting for approval (for the people
     * who approve). Each line opens the place where it is dealt with.
     *
     * @return list<array{title: string, why: string, url: string}>
     */
    private function attention(Team $team, User $user): array
    {
        $out = [];

        $overdue = $this->departments->steps(ProcessRunStep::whereNull('done_at'), $user, $team)->whereNotNull('due_on')->whereDate('due_on', '<', Rhythm::today())
            ->whereHas('run', fn ($q) => $q->where('team_id', $team->id)->where('status', ProcessRun::OPEN))->count();
        if ($overdue > 0) {
            $out[] = ['title' => $overdue.' overdue '.str('step')->plural($overdue), 'why' => 'Steps past their due date in running processes', 'url' => route('business.processes', $team)];
        }

        $this->departments->processes(BusinessProcess::where('team_id', $team->id), $user, $team)->where('status', BusinessProcess::APPROVED)->whereNotNull('next_review_on')->whereDate('next_review_on', '<=', Rhythm::today())
            ->orderBy('next_review_on')->limit(5)->get()
            ->each(function (BusinessProcess $p) use (&$out, $team) {
                $out[] = ['title' => 'Review '.$p->name, 'why' => 'Review was due '.$p->next_review_on->format('j M Y'), 'url' => route('business.processes.show', [$team, $p])];
            });

        if ($this->access->approves($user, $team)) {
            $waiting = BusinessProcessVersion::where('status', BusinessProcessVersion::DRAFT)->whereNotNull('submitted_at')->whereHas('process', fn ($q) => $q->where('team_id', $team->id))->count();
            if ($waiting > 0) {
                $out[] = ['title' => $waiting.' '.str('draft')->plural($waiting).' waiting for approval', 'why' => 'Processes written and sent to you', 'url' => route('business.processes', $team)];
            }
        }

        return $out;
    }
}
