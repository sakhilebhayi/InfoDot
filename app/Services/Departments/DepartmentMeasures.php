<?php

namespace App\Services\Departments;

use App\Models\BusinessGoal;
use App\Models\BusinessProcess;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Platforms\CompanyCatalogue;
use App\Services\Workspace\Office;
use App\Services\Workspace\PlatformActivityFeed;
use App\Support\Processes\Rhythm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Business Operating System R4: how a department is doing. Two kinds of measure, each worked out for the person reading and never stored,
 * so the work of a private department run inside this one is not in the count shown to someone outside it.
 *
 *  - InfoDot's own, from the department's processes and goals: steps done on time, processes reviewed on time, goals keeping pace.
 *  - Figures the Dot platforms report. They are about the whole business, and are shown only to someone who may use that platform, and the
 *    ones a platform keeps for owners and administrators only to them. Heading a department opens none of them.
 *
 * Nothing is estimated: too few records, or a platform that has not reported, says so.
 */
class DepartmentMeasures
{
    /** The days one period of steps covers; the one before it is what it is compared with. */
    public const DAYS = 90;

    /** Below this many due steps the count is not shown: one late step would read as a pattern. */
    public const MIN_STEPS = 3;

    public function __construct(private DepartmentAccess $privacy, private PlatformActivityFeed $feed) {}

    /** @return array<string, array{figures: array<string, string>, suggested: array<string, array{title: string, unit: string, direction: string, how: string}>}> */
    public static function catalogue(): array
    {
        return (array) config('department_measures', []);
    }

    /**
     * @param  list<string>  $keys  the department and the ones run inside it
     * @param  Collection<int, BusinessProcess>  $processes  the ones this person may see
     * @param  Collection<int, BusinessGoal>|null  $goals  the open ones this person may see; null while goals are switched off
     * @return list<array{name: string, about: string, now: ?string, missing: string, amount: ?string, before: string, as_of: ?Carbon, quiet: bool, url: ?string}>
     */
    public function for(Team $team, User $user, array $keys, Collection $processes, ?Collection $goals, bool $approver): array
    {
        return [
            $this->stepsOnTime($team, $user, $keys),
            $this->reviewsInDate($processes),
            ...($goals === null ? [] : [$this->goalsOnPace($goals)]),
            ...$this->reported($team, $user, $keys, $approver),
        ];
    }

    /**
     * What the departments could measure themselves, each to be set as a goal.
     *
     * @param  list<string>  $keys
     * @return list<array{key: string, department: string, title: string, how: string}>
     */
    public function suggested(array $keys): array
    {
        $out = [];

        foreach ($keys as $department) {
            foreach (self::catalogue()[$department]['suggested'] ?? [] as $key => $s) {
                $out[] = ['key' => $key, 'department' => $department, 'title' => $s['title'], 'how' => $s['how']];
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function stepsOnTime(Team $team, User $user, array $keys): array
    {
        [$now, $before] = [$this->steps($team, $user, $keys, 0), $this->steps($team, $user, $keys, self::DAYS)];
        $words = fn (array $c): ?string => $c['due'] >= self::MIN_STEPS ? $c['kept'].' of '.$c['due'] : null;

        return $this->own('Steps done on time', 'Process steps that were due in the last '.self::DAYS.' days, done by their date.', $words($now),
            $now['due'] === 0 ? 'No step was due' : 'Not enough data', $words($before) === null ? null : $words($before).' in the '.self::DAYS.' days before');
    }

    /**
     * Steps due in one period, and how many were done by their date. A step due today still has the day; one that did not apply, or in a
     * cancelled run, is not counted.
     *
     * @param  list<string>  $keys
     * @return array{due: int, kept: int}
     */
    private function steps(Team $team, User $user, array $keys, int $daysBack): array
    {
        $to = Rhythm::today()->subDays($daysBack);
        $steps = $this->privacy->steps(ProcessRunStep::query(), $user, $team)
            ->whereHas('run', fn (Builder $q) => $q->where('team_id', $team->id)->where('status', '!=', ProcessRun::CANCELLED)->whereHas('process', fn (Builder $p) => $p->whereIn('department', $keys)))
            ->where('due_on', '>=', $to->copy()->subDays(self::DAYS))->where('due_on', '<', $to)
            ->where(fn (Builder $q) => $q->whereNull('outcome')->orWhere('outcome', '!=', ProcessRunStep::NOT_APPLICABLE))
            ->toBase()->get(['due_on', 'done_at']);

        return [
            'due' => $steps->count(),
            'kept' => $steps->filter(fn ($s) => $s->done_at !== null && substr((string) $s->done_at, 0, 10) <= substr((string) $s->due_on, 0, 10))->count(),
        ];
    }

    /**
     * @param  Collection<int, BusinessProcess>  $processes
     * @return array<string, mixed>
     */
    private function reviewsInDate(Collection $processes): array
    {
        $dated = $processes->filter(fn (BusinessProcess $p) => $p->isApproved() && $p->next_review_on !== null);

        return $this->own('Processes reviewed on time', 'Processes in use with a review date that has not come up.',
            $dated->isEmpty() ? null : $dated->reject(fn (BusinessProcess $p) => $p->reviewIsDue())->count().' of '.$dated->count(), 'None has a review date', null);
    }

    /**
     * Open goals whose latest figure has moved at least as far towards the target as the time that has gone. One without a figure is not
     * counted either way; the page says how many there are.
     *
     * @param  Collection<int, BusinessGoal>  $goals
     * @return array<string, mixed>
     */
    private function goalsOnPace(Collection $goals): array
    {
        $measured = $goals->filter(fn (BusinessGoal $g) => $g->latest() !== null);
        $silent = $goals->count() - $measured->count();
        $keeping = $measured->filter(function (BusinessGoal $g): bool {
            $set = $g->created_at->copy()->startOfDay();
            $days = max(1, (int) $set->diffInDays($g->due_on, true));
            $gone = min($days, (int) $set->diffInDays(Rhythm::today(), true));

            return (int) $g->share() >= (int) floor($gone / $days * 100);
        })->count();

        return $this->own('Goals keeping pace', 'Open goals whose latest figure has moved as far as the time that has gone.'.($silent === 0 ? '' : ' '.$silent.($silent === 1 ? ' has' : ' have').' no figure yet.'),
            $measured->isEmpty() ? null : $keeping.' of '.$measured->count(), $goals->isEmpty() ? 'No open goal' : 'No figure yet', null);
    }

    /**
     * @param  list<string>  $keys
     * @return list<array<string, mixed>>
     */
    private function reported(Team $team, User $user, array $keys, bool $approver): array
    {
        $feeds = $this->feed->figuresFor($team, $user, $approver);
        $openable = CompanyCatalogue::shared()->openable($user, $team);
        $wanted = [];

        foreach ($keys as $key) {
            $wanted += self::catalogue()[$key]['figures'] ?? [];
        }

        $out = [];

        foreach ($wanted as $figure => $name) {
            [$platform, $label] = explode('|', $figure, 2);
            $feed = $feeds[$platform] ?? null;
            $found = $feed === null ? null : collect($feed['figures'])->firstWhere('label', $label);

            if ($found !== null) {
                $out[] = [
                    'name' => $name, 'about' => 'Across the whole business, from '.$feed['name'].'.', 'now' => number_format($found['count'], 0, '.', ' '), 'missing' => '',
                    'amount' => $found['amount'], 'before' => $found['last_week'] === null ? 'No earlier figure' : number_format($found['last_week'], 0, '.', ' ').' last week',
                    'as_of' => $feed['reported_at'], 'quiet' => $feed['quiet'], 'url' => Office::open($platform, $found['url'], $team),
                ];
            } elseif ($approver && $feed === null && $openable->has($platform)) {
                // Only the owner and administrators are told a report is missing: for anyone else it may be a figure they are never shown.
                $out[] = [
                    'name' => $name, 'about' => 'Across the whole business, from '.$openable[$platform]['name'].'.', 'now' => null, 'missing' => 'No report yet', 'amount' => null, 'before' => 'No earlier figure',
                    'as_of' => null, 'quiet' => false, 'url' => Office::open($platform, null, $team),
                ];
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function own(string $name, string $about, ?string $now, string $missing, ?string $before): array
    {
        return ['name' => $name, 'about' => $about, 'now' => $now, 'missing' => $missing, 'amount' => null, 'before' => $before ?? 'Not compared', 'as_of' => null, 'quiet' => false, 'url' => null];
    }
}
