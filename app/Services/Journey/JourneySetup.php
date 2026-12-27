<?php

namespace App\Services\Journey;

use App\Models\BusinessProcess;
use App\Models\JourneyAnswer;
use App\Models\JourneySetting;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
use App\Services\Results\Milestones;
use App\Support\IndustryPacks;
use App\Support\Processes\ProcessShape;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Business journey, Phase C1: the setup check. A company says whether it employs people and, level by level, which library processes it
 * already has, so a running business is not walked through what it already does. The answers decide the company's current level: the
 * lowest level it can see that still has a process not yet in place. The owner may choose another level.
 */
class JourneySetup
{
    public function __construct(private JourneyFit $fit) {}

    public function settings(Team $team): JourneySetting
    {
        return JourneySetting::firstOrNew(['team_id' => $team->id]);
    }

    /**
     * The levels this company sees: Taking on and managing staff is left out while it says it employs nobody and has no plan to.
     *
     * @return array<int, array{name: string, about: string, stage: string}>
     */
    public function levels(Team $team): array
    {
        $levels = ProcessShape::JOURNEY_LEVELS;

        if ($this->settings($team)->employs === JourneySetting::NONE) {
            unset($levels[4]);
        }

        return $levels;
    }

    /**
     * The published templates of one level that are for this company, in the order of the levels file.
     *
     * @return Collection<int, ProcessTemplate>
     */
    public function templates(Team $team, int $level): Collection
    {
        return $this->byLevel($team)[$level] ?? collect();
    }

    /**
     * The same for every level the company sees, read once. Its own process (App\Services\Journey\JourneyFit) comes first in its level.
     *
     * @return array<int, Collection<int, ProcessTemplate>>
     */
    public function byLevel(Team $team): array
    {
        $order = array_flip(array_keys(ProcessShape::journeyLevelsBySlug()));
        $own = $this->fit->on() ? $this->fit->own($team) : [];
        $templates = $this->suited($team, ProcessTemplate::published()
            ->where(fn ($q) => $q->whereNotNull('journey_level')->when($own !== [], fn ($q) => $q->orWhereIn('slug', array_keys($own))))->get())
            ->sortBy(fn (ProcessTemplate $t) => isset($own[$t->slug]) ? -1 : ($order[$t->slug] ?? PHP_INT_MAX))
            ->groupBy(fn (ProcessTemplate $t): int => $own[$t->slug] ?? (int) $t->journey_level);

        return collect(ProcessShape::JOURNEY_LEVELS)->map(fn (array $level, int $n): Collection => $templates->get($n, collect())->values())->all();
    }

    /**
     * Of these templates, the ones for this company: a process written for one kind of business (config/industry_packs.php) is only for
     * companies of that kind, so a consultant is never told to do food safety checks. One the company already made its own stays, even
     * after it changes what it does. The order is kept.
     *
     * @param  Collection<int, ProcessTemplate>  $templates
     * @return Collection<int, ProcessTemplate>
     */
    public function suited(Team $team, Collection $templates): Collection
    {
        $industries = [null, ...($this->fit->on() ? $this->fit->industries($team) : [$team->industry])];
        $others = $templates->filter(fn (ProcessTemplate $t): bool => ! in_array(IndustryPacks::industryOf($t->slug), $industries, true));

        if ($others->isEmpty()) {
            return $templates->values();
        }

        $own = BusinessProcess::where('team_id', $team->id)->where('status', '!=', BusinessProcess::RETIRED)
            ->whereIn('source_template_id', $others->pluck('id'))->pluck('source_template_id');

        return $templates->reject(fn (ProcessTemplate $t): bool => $others->contains('id', $t->id) && ! $own->contains($t->id))->values();
    }

    /** @return Collection<int, JourneyAnswer> the company's answers, by template id */
    public function answers(Team $team): Collection
    {
        return JourneyAnswer::where('team_id', $team->id)->with('answerer:id,name')->get()->keyBy('process_template_id');
    }

    /**
     * The level the answers point to: the lowest level the company sees with a published process still not yet in place (unanswered
     * counts as not yet). With every level answered, the last one.
     *
     * Where the journey follows the kind of business (JourneyFit), it starts from the stage the company gave instead of from the first
     * level, and only what it must or should do holds it at a level: never something optional, left out, or done in a finished run.
     */
    public function suggestedLevel(Team $team): int
    {
        $answers = $this->answers($team);
        $levels = array_keys($this->levels($team));
        $all = $this->byLevel($team);
        $fits = $this->fit->on() ? $this->fit->labels($team, collect($all)->flatten(1)) : null;
        $done = $fits === null ? [] : $this->finished($team);
        $from = $fits === null ? (int) reset($levels) : $this->fit->startLevel($team, $levels);

        foreach ($levels as $level) {
            foreach ($level < $from ? [] : $all[$level] as $template) {
                $holds = $fits === null || in_array($fits[$template->id]['label'], [JourneyFit::MUST, JourneyFit::SHOULD], true) && ! in_array($template->id, $done, true);

                if ($holds && in_array($answers->get($template->id)?->answer, [null, JourneyAnswer::NOT_YET], true)) {
                    return $level;
                }
            }
        }

        // With nothing published anywhere there is nothing to have done yet: start at the first level, not the last.
        $anyPublished = collect($levels)->contains(fn (int $level) => $all[$level]->isNotEmpty());

        return (int) ($anyPublished ? end($levels) : $from);
    }

    /**
     * What the company must do from the levels before its own that it has not answered and is not working on. A business that starts at
     * level 3 is not walked through levels 1 and 2, but is asked about these.
     *
     * @return Collection<int, array{template: ProcessTemplate, level: int, reason: string, source: ?string}>
     */
    public function earlier(Team $team): Collection
    {
        if (! $this->fit->on()) {
            return collect();
        }

        $current = $this->currentLevel($team);
        $before = collect($this->byLevel($team))->only(array_keys($this->levels($team)))->filter(fn (Collection $t, int $level): bool => $level < $current);
        $fits = $this->fit->labels($team, $before->flatten(1));
        $answers = $this->answers($team);
        $has = BusinessProcess::where('team_id', $team->id)->where('status', '!=', BusinessProcess::RETIRED)->pluck('source_template_id')->filter()->all();

        return $before->flatMap(fn (Collection $templates, int $level) => $templates
            ->filter(fn (ProcessTemplate $t): bool => $fits[$t->id]['label'] === JourneyFit::MUST && ! in_array($t->id, $has, true) && $answers->get($t->id) === null)
            ->map(fn (ProcessTemplate $t): array => ['template' => $t, 'level' => $level, 'reason' => $fits[$t->id]['reason'], 'source' => $fits[$t->id]['source']]))->values();
    }

    /**
     * "All of these are in place", for what the company must do from earlier levels. Only what it was asked about is taken.
     *
     * @param  list<int>  $ids
     */
    public function settleEarlier(Team $team, User $user, array $ids): int
    {
        return $this->earlier($team)->filter(fn (array $item): bool => in_array($item['template']->id, $ids, true))->groupBy('level')
            ->reduce(fn (int $n, Collection $items, int $level): int => $n + $this->answerLevel($team, $user, $level, $items->mapWithKeys(fn (array $i): array => [$i['template']->id => JourneyAnswer::IN_PLACE])->all(), []), 0);
    }

    /** @return list<int> the templates whose process this company has finished a run of */
    private function finished(Team $team): array
    {
        return BusinessProcess::where('team_id', $team->id)->where('status', '!=', BusinessProcess::RETIRED)->whereNotNull('source_template_id')
            ->whereHas('runs', fn ($q) => $q->where('status', ProcessRun::DONE))->pluck('source_template_id')->map(fn ($id): int => (int) $id)->values()->all();
    }

    /** The owner's chosen level when it is one the company sees, otherwise the level the answers point to. */
    public function currentLevel(Team $team): int
    {
        $chosen = $this->settings($team)->chosen_level;

        return $chosen !== null && isset($this->levels($team)[$chosen]) ? $chosen : $this->suggestedLevel($team);
    }

    public function setEmploys(Team $team, User $user, string $employs): void
    {
        if (! isset(JourneySetting::EMPLOYS[$employs])) {
            throw ValidationException::withMessages(['employs' => 'Choose one of the answers.']);
        }

        JourneySetting::updateOrCreate(['team_id' => $team->id], ['employs' => $employs, 'updated_by' => $user->id]);
    }

    /** Null goes back to the level the answers point to. */
    public function chooseLevel(Team $team, User $user, ?int $level): void
    {
        if ($level !== null && ! isset($this->levels($team)[$level])) {
            throw ValidationException::withMessages(['level' => 'Choose one of the levels.']);
        }

        JourneySetting::updateOrCreate(['team_id' => $team->id], ['chosen_level' => $level, 'updated_by' => $user->id]);
    }

    /**
     * Saves the answers for one level. Only published templates of that level are taken; anything else in the form is ignored. "Not for
     * us" needs a short reason. Returns how many answers changed.
     *
     * @param  array<int|string, mixed>  $answers  template id => answer
     * @param  array<int|string, mixed>  $reasons  template id => reason
     */
    public function answerLevel(Team $team, User $user, int $level, array $answers, array $reasons): int
    {
        $templates = $this->templates($team, $level)->keyBy('id');
        $errors = [];
        $rows = [];

        foreach ($answers as $id => $answer) {
            $template = $templates->get((int) $id);

            if ($template === null || ! is_string($answer) || ! isset(JourneyAnswer::ANSWERS[$answer])) {
                continue;
            }

            $reason = is_string($reasons[$id] ?? null) && trim($reasons[$id]) !== '' ? Str::limit(trim($reasons[$id]), 300, '') : null;

            if ($answer === JourneyAnswer::NOT_FOR_US && $reason === null) {
                $errors["reasons.$id"] = 'Say briefly why “'.$template->title.'” is not for you.';
            }

            $rows[$template->id] = ['answer' => $answer, 'reason' => $answer === JourneyAnswer::NOT_FOR_US ? $reason : null];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $changed = DB::transaction(function () use ($team, $user, $rows) {
            $existing = JourneyAnswer::where('team_id', $team->id)->whereIn('process_template_id', array_keys($rows))->lockForUpdate()->get()->keyBy('process_template_id');
            $changed = 0;

            foreach ($rows as $id => $row) {
                $now = $existing->get($id);

                if ($now !== null && $now->answer === $row['answer'] && $now->reason === $row['reason']) {
                    continue;
                }

                JourneyAnswer::updateOrCreate(['team_id' => $team->id, 'process_template_id' => $id], [...$row, 'answered_by' => $user->id]);
                $changed++;
            }

            return $changed;
        });

        // Guided onboarding G5: setting the last must aside, or saying it is in place, can finish a level.
        if ($changed > 0) {
            app(Milestones::class)->levels($team, $user);
        }

        return $changed;
    }
}
