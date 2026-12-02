<?php

namespace App\Services\Earn;

use App\Models\BusinessModel;
use App\Models\BusinessModelCopy;
use App\Models\Team;
use App\Models\User;

/**
 * Copy a business that works (R-76 P5). Only the owner or an administrator of a verified business can publish its model, and only by choice;
 * figures are the business's own, shown as reported. Every model is reviewed before publishing (rule 6), and a change sends it back to review.
 * Starting one like it is open to anyone signed in; the published model is the permission, and the original business is credited.
 */
class BusinessModels
{
    public function whyNotShare(User $user, Team $team): ?string
    {
        if ($team->personal_team || ! ($user->ownsTeam($team) || $user->hasTeamRole($team, 'admin'))) {
            return 'Only the owner or an administrator of a business can share how it started.';
        }

        if (! $team->isVerified()) {
            return 'Only verified businesses can share their model, so people know it is real.';
        }

        return $team->isRestricted() ? 'This business is restricted while a review is open.' : null;
    }

    /** @param array<string, string|null> $words */
    public function submit(User $user, Team $team, array $words): BusinessModel
    {
        abort_if($this->whyNotShare($user, $team) !== null, 404);

        return BusinessModel::updateOrCreate(['team_id' => $team->getKey()], [
            'submitted_by_user_id' => $user->getKey(), 'headline' => $words['headline'], 'what_they_sell' => $words['what_they_sell'],
            'startup_costs' => $words['startup_costs'], 'where_they_buy' => $words['where_they_buy'], 'first_month' => $words['first_month'],
            'lessons' => $words['lessons'] ?? null, 'status' => 'in_review', 'reviewed_by_user_id' => null, 'reviewed_at' => null,
        ]);
    }

    public function withdraw(User $user, Team $team): void
    {
        abort_if($this->whyNotShare($user, $team) !== null && ! $user->ownsTeam($team), 404);
        BusinessModel::where('team_id', $team->getKey())->update(['status' => 'withdrawn', 'updated_at' => now()]);
    }

    public function publish(User $reviewer, BusinessModel $model): void
    {
        abort_unless(PackReview::canReview($reviewer) && ! $reviewer->belongsToTeam($model->team), 404);
        $model->forceFill(['status' => 'published', 'reviewed_by_user_id' => $reviewer->getKey(), 'reviewed_at' => now(), 'published_at' => $model->published_at ?? now()])->save();
    }

    public function copy(User $user, BusinessModel $model, ?string $town): BusinessModelCopy
    {
        return BusinessModelCopy::updateOrCreate(['business_model_id' => $model->getKey(), 'user_id' => $user->getKey()], ['town' => $town]);
    }
}
