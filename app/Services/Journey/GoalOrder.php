<?php

namespace App\Services\Journey;

use App\Models\BusinessGoal;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentAccess;
use Illuminate\Database\Eloquent\Collection;

/**
 * Guided onboarding G7: what a business is working towards changes what comes first. The processes linked to its open goals come before
 * other good practice and after what the law requires. Only a goal this person may read counts, so the goal of a private department neither
 * moves anything for others nor is named to them.
 */
class GoalOrder
{
    public function __construct(private GoalsFeature $feature, private DepartmentAccess $departments) {}

    /** @return Collection<int, BusinessGoal>|null the open goals this person may read, the soonest first; null while goals are not open */
    public function goals(Team $team, User $user): ?Collection
    {
        return $this->feature->available()
            ? $this->departments->goals(BusinessGoal::where('team_id', $team->id)->where('status', BusinessGoal::OPEN), $user, $team)
                ->with('templates:id')->orderBy('due_on')->orderBy('id')->get()
            : null;
    }

    /**
     * @param  Collection<int, BusinessGoal>|null  $goals
     * @return array<int, BusinessGoal> the first goal each process helps with, by template id, in the order of the goals
     */
    public static function byTemplate(?Collection $goals): array
    {
        $out = [];
        foreach ($goals ?? [] as $goal) {
            foreach ($goal->templates as $template) {
                $out[(int) $template->id] ??= $goal;
            }
        }

        return $out;
    }
}
