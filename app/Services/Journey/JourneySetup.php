<?php

namespace App\Services\Journey;

use App\Models\BusinessProcess;
use App\Models\JourneyAnswer;
use App\Models\JourneySetting;
use App\Models\ProcessTemplate;
use App\Models\Team;
use App\Models\User;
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
        $order = array_flip(array_keys(ProcessShape::journeyLevelsBySlug()));

        return $this->suited($team, ProcessTemplate::published()->where('journey_level', $level)->get())
            ->sortBy(fn (ProcessTemplate $t) => $order[$t->slug] ?? PHP_INT_MAX)->values();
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
        $others = $templates->filter(fn (ProcessTemplate $t): bool => ! in_array(IndustryPacks::industryOf($t->slug), [null, $team->industry], true));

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
     */
    public function suggestedLevel(Team $team): int
    {
        $answers = $this->answers($team);
        $levels = array_keys($this->levels($team));

        foreach ($levels as $level) {
            foreach ($this->templates($team, $level) as $template) {
                if (in_array($answers->get($template->id)?->answer, [null, JourneyAnswer::NOT_YET], true)) {
                    return $level;
                }
            }
        }

        // With nothing published anywhere there is nothing to have done yet: start at the first level, not the last.
        $anyPublished = collect($levels)->contains(fn (int $level) => $this->templates($team, $level)->isNotEmpty());

        return (int) ($anyPublished ? end($levels) : reset($levels));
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

        return DB::transaction(function () use ($team, $user, $rows) {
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
    }
}
