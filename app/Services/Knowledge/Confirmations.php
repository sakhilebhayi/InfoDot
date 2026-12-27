<?php

namespace App\Services\Knowledge;

use App\Models\SolutionConfirmation;
use App\Models\Solutions;
use App\Models\User;
use App\Models\UserNotice;

/** The public "I tried this and it works" on a solution (R-16), for each place it can be said. One per person, and never the author's own. */
class Confirmations
{
    public function add(Solutions $solution, User $user): bool
    {
        if ((int) $solution->user_id === (int) $user->id) {
            return false;
        }

        SolutionConfirmation::firstOrCreate(['solution_id' => $solution->id, 'user_id' => $user->id]);

        // The author hears that someone tried their work and it worked — once per person, however often the button is
        // toggled. Never able to fail the confirmation itself.
        try {
            $ref = 'infodot:tried:'.$solution->id.':'.$user->id;
            if (! UserNotice::where('user_id', $solution->user_id)->where('kind', UserNotice::SOLUTION_CONFIRMED)->where('ref', $ref)->exists()) {
                app(InAppNotices::class)->record(UserNotice::SOLUTION_CONFIRMED, $solution->user, 'solution', $solution->id, $ref, $user);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return true;
    }

    public function remove(Solutions $solution, User $user): void
    {
        SolutionConfirmation::where('solution_id', $solution->id)->where('user_id', $user->id)->delete();
    }
}
