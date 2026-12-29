<?php

namespace App\Services\Journey;

use App\Models\BusinessProcess;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\ProcessTemplate;
use App\Models\Questions;
use App\Models\Team;
use App\Models\User;
use App\Models\WorkChoice;
use App\Services\Processes\ProcessAccess;
use App\Services\Week\Repeats;
use App\Services\Week\WeekFeature;
use App\Support\CompanyEssentials;
use App\Support\Processes\Rhythm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Business navigation N4: the one list of work for a person in a business. It gathers what the existing pieces already find, removes repeats
 * and puts it in one order: someone is waiting or something is late; the step they were last busy with and the steps given to them; work
 * that comes round again; what follows what they just finished; then the next processes of the journey: the musts, what the
 * business asked for help with, what an open goal needs, then the rest. Every line says why it is here and nothing is
 * made up to fill it. A line can be moved to a date, put first or set aside, and returns only when a fact behind it changes, saying which.
 *
 * @phpstan-type Found array{kind: string, title: string, why: string, url: string, key: string, facts: array<string, scalar|null>, group: int, template?: ProcessTemplate, repeat?: BusinessProcess, stopped?: string}
 * @phpstan-type Line array{kind: string, title: string, why: string, url: string, key: string, facts: array<string, scalar|null>, group: int, template?: ProcessTemplate, repeat?: BusinessProcess, stopped?: string, step: ProcessRunStep|null, back?: string, pinned?: bool, choice?: WorkChoice}
 */
class WorkList
{
    /** How many lines show before the person asks for the rest. */
    public const SHOWN = 3;

    /** The most lines worked out from one source, and the most the page ever lists. */
    private const LIMIT = 20;

    /** A finished run suggests what follows for this many days. */
    private const FINISHED_DAYS = 30;

    /** What changed, in words, for each fact that can bring a line back. */
    private const CHANGED = [
        'due' => 'its date changed',
        'late' => 'it is now late',
        'hold' => 'it is now waiting or blocked',
        'given' => 'it was given to someone else',
        'sign_off' => 'it is now ready for sign-off',
        'sent' => 'it was sent for approval again',
        'after' => 'you finished something it follows',
        'must' => 'it is now a must for your business',
        'goal' => 'you have a goal it helps with',
    ];

    public function __construct(private ProcessAccess $access, private NextSteps $steps, private NextProcesses $next, private JourneyDesk $desk, private ProcessRecommendations $recommendations) {}

    /**
     * @param  array<string, mixed>|null  $desk  the journey desk already worked out for this business and person, if any
     * @return array{lines: Collection<int, Line>, aside: Collection<int, Line>}
     */
    public function for(Team $team, User $user, ?array $desk = null): array
    {
        $all = $this->gather($team, $user, $desk ?? $this->desk->for($team, $user));
        $choices = WorkChoice::query()->seenBy($team, $user)->with('chooser:id,name')->get()->groupBy('item');
        $lines = collect();
        $aside = collect();

        foreach ($all as $found) {
            $line = [...$found, 'step' => $this->tickable($user, $found)];
            $hiding = null;

            foreach ($choices->get($line['key'], collect()) as $choice) {
                if ($choice->choice === WorkChoice::FIRST) {
                    $line['pinned'] = true;
                    $line['choice'] = $choice;

                    continue;
                }

                $back = $this->back($choice, $line['facts']);
                if ($back === null) {
                    $hiding = $choice;
                } else {
                    $line['back'] = $back;
                }
            }

            if ($hiding !== null) {
                $aside->push([...$line, 'choice' => $hiding]);
            } else {
                $lines->push($line);
            }
        }

        return [
            'lines' => $lines->sortBy(fn (array $l): int => ($l['pinned'] ?? false) ? 0 : 1)->take(self::LIMIT)->values(),
            'aside' => $aside->values(),
        ];
    }

    /**
     * Whether a person may say this line is not for them: not when somebody waits for their decision, and one that
     * comes round is skipped this time or stopped on its own page.
     *
     * @param  array<string, mixed>  $line
     */
    public function mayRefuse(array $line): bool
    {
        return ! in_array($line['kind'], ['approval', 'blocked', 'repeat'], true);
    }

    /**
     * A process or the company page is the business's own matter, so the owner's or an administrator's "not for us" holds for everyone. A step is
     * one person's.
     *
     * @param  array<string, mixed>  $line
     */
    public function forEveryone(array $line, Team $team, User $user): bool
    {
        return in_array($line['kind'], ['follows', 'journey', 'asked', 'profile'], true) && $this->access->approves($user, $team);
    }

    /**
     * Whether this person may say the business already works this way: a process of its journey, by the owner or an administrator.
     *
     * @param  array<string, mixed>  $line
     */
    public function mayBeInPlace(array $line, Team $team, User $user): bool
    {
        return ($line['template'] ?? null)?->journey_level !== null && $this->forEveryone($line, $team, $user);
    }

    /**
     * Every line there is, in order, each thing once: the first place it is found wins.
     *
     * @param  array<string, mixed>  $desk
     * @return Collection<int, Found>
     */
    private function gather(Team $team, User $user, array $desk): Collection
    {
        $given = $this->steps->given($team, $user, self::LIMIT)->map(fn (array $l) => [...$l, 'group' => $l['facts']['late'] ? 1 : 2]);

        $stopped = $this->stoppedAt($team, $user);

        return $this->steps->waiting($team, $user, self::LIMIT)->map(fn (array $l) => [...$l, 'group' => 1])
            ->concat($given->where('group', 1))
            ->concat($stopped)
            ->concat($given->where('group', 2))
            ->concat($this->journeyStep($team, $user, $desk))
            ->concat(app(WeekFeature::class)->available() ? app(Repeats::class)->lines($team, $user) : [])
            ->concat($this->follows($team, $user))
            ->concat($this->processes($team, $user, $desk))
            ->concat($this->profile($team, $user))
            ->unique('key')
            // A step that is late or given to them can also be the one they stopped at: it keeps its own reason, and this one beside it.
            ->map(fn (array $l): array => $l['kind'] !== 'stopped' && $l['key'] === ($stopped->first()['key'] ?? null) ? [...$l, 'stopped' => $stopped->first()['why']] : $l)->values();
    }

    /**
     * Where the person stopped, from their last recorded action in a run that is still open: a run they started, or a step they finished, put
     * on hold or asked about.
     * Pages they only read are not remembered.
     *
     * @return Collection<int, Found>
     */
    private function stoppedAt(Team $team, User $user): Collection
    {
        $mine = fn (string $by, string $at): ?ProcessRunStep => ProcessRunStep::where($by, $user->id)->whereNotNull($at)
            ->whereHas('run', fn ($q) => $q->where('team_id', $team->id)->where('status', ProcessRun::OPEN))->latest($at)->latest('id')->first();
        $asked = Questions::where('user_id', $user->id)->whereNotNull('process_run_step_id')
            ->whereIn('process_run_step_id', ProcessRunStep::select('id')->whereNull('done_at')->whereHas('run', fn ($q) => $q->where('team_id', $team->id)->where('status', ProcessRun::OPEN)))
            ->latest()->latest('id')->first();
        $done = $mine('done_by', 'done_at');
        $held = $mine('held_by', 'held_at');

        // Starting a process is an action too: the first open step of the run they started last.
        $started = ProcessRun::where('team_id', $team->id)->where('status', ProcessRun::OPEN)->where('started_by', $user->id)
            // One that starts by itself starts in this person's name, and they did nothing.
            ->whereHas('process', fn ($q) => $q->where('repeats_start', false))->latest('id')->first();
        $firstOpen = $started?->steps()->whereNull('done_at')->orderBy('position')->first();

        $last = collect([
            $done === null ? null : ['at' => $done->done_at, 'step' => $done, 'did' => 'you finished “'.$done->title.'”'],
            $held === null ? null : ['at' => $held->held_at, 'step' => $held, 'did' => 'you put it on hold'],
            $asked === null ? null : ['at' => $asked->created_at, 'step' => ProcessRunStep::find($asked->process_run_step_id), 'did' => (int) $asked->status === 1 ? 'the question you asked about it is solved' : 'you asked a question about it'],
            $started === null || $firstOpen === null ? null : ['at' => $started->created_at, 'step' => $firstOpen, 'did' => 'you started this process'],
        ])->filter(fn (?array $a) => $a !== null && $a['step'] !== null)->sortByDesc('at')->first();

        if ($last === null) {
            return collect();
        }

        $run = $last['step']->run;
        if (! $this->access->canViewRun($user, $run)) {
            return collect();
        }

        $step = $last['step']->isDone() || $last['step']->is($firstOpen)
            ? $run->steps()->whereNull('done_at')->orderBy('position')->get()->first(fn (ProcessRunStep $s) => $this->access->canTick($user, $s->setRelation('run', $run)))
            : $last['step'];

        return $step === null ? collect() : collect([$this->stepLine($team, $step, 'You stopped here on '.Carbon::parse($last['at'])->format('j M').': '.$last['did'].', in '.$run->process->name, 'stopped')]);
    }

    /**
     * The step the journey puts next, for a person who may do it.
     *
     * @param  array<string, mixed>  $desk
     * @return Collection<int, Found>
     */
    private function journeyStep(Team $team, User $user, array $desk): Collection
    {
        $next = $desk['next'];

        return $next instanceof ProcessRunStep && $this->access->canTick($user, $next)
            ? collect([$this->stepLine($team, $next, 'Next in your business journey: '.$next->run->process->name, 'step')]) : collect();
    }

    /** @return Found */
    private function stepLine(Team $team, ProcessRunStep $step, string $why, string $kind): array
    {
        return ['kind' => $kind, 'title' => $step->title, 'why' => $why, 'url' => Repeats::listUrl($team, $step->run->process) ?? route('business.processes.run', [$team, $step->run]).'#step-'.$step->position,
            'key' => 'step:'.$step->id, 'facts' => NextSteps::facts($step), 'group' => 2];
    }

    /**
     * What usually follows the runs this person worked on and that were finished lately, for a person who may start a process.
     *
     * @return Collection<int, Found>
     */
    private function follows(Team $team, User $user): Collection
    {
        if (! $this->access->drafts($user, $team)) {
            return collect();
        }

        return ProcessRun::where('team_id', $team->id)->where('status', ProcessRun::DONE)->where('completed_at', '>=', now()->subDays(self::FINISHED_DAYS))
            ->whereHas('steps', fn ($q) => $q->where('done_by', $user->id))->with('process.sourceTemplate')->latest('completed_at')->latest('id')->limit(3)->get()
            ->filter(fn (ProcessRun $run) => $this->access->canViewRun($user, $run))->toBase()
            ->flatMap(fn (ProcessRun $run) => ($this->next->after($run) ?? collect())->map(function (ProcessTemplate $t) use ($team, $run): array {
                $link = $t->getRelation('link');

                return $this->processLine($team, $t, 'follows', 4, 'You finished '.$run->process->name.'. '.Str::finish((string) $link->why, '.'), ['after' => $run->process->id]);
            }));
    }

    /**
     * The processes not yet started: what must be done at the current level, then what the open goals need whatever its level, then the rest of
     * the level. Whether one is a must for this kind of business is read from the desk when it says so (guided onboarding G1); an optional
     * process or one that does not fit is never put in front of a person, unless the business linked it to a goal.
     *
     * @param  array<string, mixed>  $desk
     * @return Collection<int, Found>
     */
    private function processes(Team $team, User $user, array $desk): Collection
    {
        if (! $this->access->drafts($user, $team)) {
            return collect();
        }

        $lines = JourneyDesk::queue($desk)
            ->map(function (array $i) use ($team, $desk): array {
                $label = $i['fit']['label'] ?? null;
                $goal = $i['goal'];
                $reason = trim((string) ($i['fit']['reason'] ?? ''));
                $why = match (true) {
                    $goal !== null => ($label === 'must' ? 'Must do. '.($reason === '' ? '' : Str::finish($reason, '.').' ') : '').'It helps with your goal “'.$goal->title.'”.',
                    $label === 'must' => 'Must do. '.Str::finish($reason, '.'),
                    $label === 'should' && $reason !== '' => 'Good practice. '.Str::finish($reason, '.'),
                    $label === 'should' => 'Good practice. Next in your business journey, level '.$desk['current'].'.',
                    default => 'Next in your business journey, level '.$desk['current'].'.',
                };

                return $this->processLine($team, $i['template'], 'journey', 5, $why, ['must' => $label === 'must' ?: null, 'goal' => $goal?->id]);
            });

        // The owner said what they most need help with: it waits only for what the law requires. One line, and a must keeps its own reason.
        $asked = $this->access->approves($user, $team) ? $this->recommendations->asked($team) : null;
        if ($asked === null) {
            return $lines;
        }

        [$musts, $rest] = $lines->partition(fn (array $l): bool => ($l['facts']['must'] ?? null) === true);
        $goal = $rest->firstWhere('key', 'process:'.$asked['template']->slug)['facts']['goal'] ?? null;

        return $musts->concat([$this->processLine($team, $asked['template'], 'asked', 5, $asked['reason'], ['goal' => $goal])])->concat($rest)->unique('key')->values();
    }

    /**
     * @param  array<string, scalar|null>  $facts
     * @return Found
     */
    private function processLine(Team $team, ProcessTemplate $template, string $kind, int $group, string $why, array $facts): array
    {
        return ['kind' => $kind, 'title' => 'Start '.$template->title, 'why' => $why, 'url' => route('business.processes.template', [$team, $template]),
            'key' => 'process:'.$template->slug, 'facts' => $facts, 'group' => $group, 'template' => $template];
    }

    /** @return Collection<int, Found> what the company page still lacks, for the people who can add it */
    private function profile(Team $team, User $user): Collection
    {
        $missing = $this->access->approves($user, $team) ? array_keys(array_filter(CompanyEssentials::check($team))) : [];

        return $missing === [] ? collect() : collect([[
            'kind' => 'profile', 'title' => 'Finish the company page', 'why' => 'Still to add: '.implode(', ', $missing), 'url' => route('business.edit', $team),
            'key' => 'profile', 'facts' => collect($missing)->mapWithKeys(fn (string $m) => ['missing_'.Str::slug($m, '_') => true])->all(), 'group' => 5,
        ]]);
    }

    /** @param  array<string, mixed>  $line */
    private function tickable(User $user, array $line): ?ProcessRunStep
    {
        // Somebody else's blocked step is cleared, not ticked, and an approval is read before it is given.
        if (! in_array($line['kind'], ['mine', 'stopped', 'step'], true)) {
            return null;
        }

        $step = ProcessRunStep::with('run.process.team')->find((int) Str::after($line['key'], ':'));

        return $step !== null && ! $step->needs_approval && $this->access->canTick($user, $step) ? $step : null;
    }

    /**
     * Why a line set aside is back, or null while it stays away. A fact that went away (a hold taken off, a date removed) asks nothing new of
     * the person, so only a new fact brings a line back.
     *
     * @param  array<string, scalar|null>  $facts
     */
    private function back(WorkChoice $choice, array $facts): ?string
    {
        foreach ($facts as $name => $now) {
            if ($now !== null && $now !== ($choice->facts[$name] ?? null)) {
                return 'Back because '.(self::CHANGED[$name] ?? 'there is something new to add').'.';
            }
        }

        return $choice->choice === WorkChoice::LATER && $choice->until !== null && $choice->until->lte(Rhythm::today())
            ? 'You moved this to '.$choice->until->format('j M').'.' : null;
    }
}
