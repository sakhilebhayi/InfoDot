<?php

namespace App\Services\Journey;

use App\Models\JourneyAnswer;
use App\Models\Team;
use App\Models\User;
use App\Models\WorkChoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Business navigation N4: records what a person decided about a line of the list of work. Every write first forgets choices older than twelve months. */
class WorkChoices
{
    public function __construct(private WorkList $list, private JourneySetup $setup) {}

    /**
     * @param  array<string, mixed>  $line  the line as the list shows it now
     * @return string what to tell the person
     */
    public function choose(Team $team, User $user, array $line, string $choice, ?Carbon $until, ?string $reason): string
    {
        $this->forgetOld();
        $everyone = $choice === WorkChoice::NOT_FOR_US && $this->list->forEveryone($line, $team, $user);
        $level = ($line['template'] ?? null)?->journey_level;

        // What a business says about a process of its journey has one home, the setup check, where it can be read and changed later.
        if ($everyone && $level !== null) {
            $this->setup->answerLevel($team, $user, $level, [$line['template']->id => JourneyAnswer::NOT_FOR_US], [$line['template']->id => $reason]);

            return 'Set aside for the whole business. You can change it under “The whole journey”.';
        }

        $audience = $everyone ? WorkChoice::TEAM : WorkChoice::audienceOf($user);
        $row = WorkChoice::updateOrCreate(['team_id' => $team->id, 'audience' => $audience, 'item' => $line['key']], [
            'choice' => $choice, 'until' => $until, 'reason' => $reason, 'title' => Str::limit($line['title'], 250), 'facts' => $line['facts'],
            'user_id' => $everyone ? null : $user->id, 'chosen_by' => $user->id,
        ]);
        // The same choice made again starts its twelve months again.
        $row->touch();

        return match ($choice) {
            WorkChoice::LATER => 'Moved to '.$until?->format('j F').'.',
            WorkChoice::FIRST => 'Put first.',
            default => $everyone ? 'Set aside for the whole business.' : 'Set aside for you. Other people still see it.',
        };
    }

    /** The business already works this way, so the process counts as in place. */
    public function inPlace(Team $team, User $user, array $line): string
    {
        $this->setup->answerLevel($team, $user, (int) $line['template']->journey_level, [$line['template']->id => JourneyAnswer::IN_PLACE], []);

        return 'Marked as in place for your business.';
    }

    public function forgetOld(): int
    {
        return WorkChoice::where('updated_at', '<', now()->subMonths(WorkChoice::KEEP_MONTHS))->delete();
    }
}
