<?php

namespace App\Services\Results;

use App\Models\GuidanceResult;
use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\SavedSolution;
use App\Models\Solutions;
use App\Models\Team;
use App\Models\User;
use App\Services\Knowledge\Confirmations;
use App\Services\Processes\ProcessAccess;
use App\Support\Processes\Rhythm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Guided onboarding G5: keeps what people say about whether something worked. An answer about a finished process is the business's, given by
 * its owner, an administrator or a manager. An answer about a solution is one person's: only "it worked" is public, as the confirmation the
 * solution page already had. Every write first forgets answers older than 24 months.
 */
class Results
{
    public function __construct(private ProcessAccess $access, private HelpNow $help, private Milestones $milestones, private Confirmations $confirmations) {}

    public function maySay(User $user, ProcessRun $run): bool
    {
        return $run->status === ProcessRun::DONE && $this->access->drafts($user, $run->process->team) && $this->access->canViewRun($user, $run);
    }

    public function sayRun(ProcessRun $run, User $user, string $result, ?string $problem, ?ProcessRunStep $step): GuidanceResult
    {
        $this->forgetOld();

        return DB::transaction(function () use ($run, $user, $result, $problem, $step): GuidanceResult {
            $before = $this->aboutRun($run)?->result;
            $row = $this->write(['run_id' => $run->id], ['team_id' => $run->team_id, 'said_by' => $user->id, 'step_id' => $step?->id], $result, $problem,
                fn (): array => $this->help->forRun($run, $step));
            $this->milestones->resultSaid($row->setRelation('run', $run), $before, $user);

            return $row;
        });
    }

    public function saySolution(Solutions $solution, User $user, string $result, ?string $problem): GuidanceResult
    {
        $this->forgetOld();
        $team = $user->currentTeam;
        $before = $this->aboutSolution($solution, $user)?->result;

        $row = $this->write(['solution_id' => $solution->id, 'user_id' => $user->id], ['said_by' => $user->id, 'team_id' => $team instanceof Team && ! $team->personal_team ? $team->id : null],
            $result, $problem, fn (): array => $this->help->forSolution($solution, $user));

        if ($result === GuidanceResult::WORKED) {
            $this->confirmations->add($solution, $user);
        } elseif ($before === GuidanceResult::WORKED) {
            // They said here that it worked and now say otherwise, so the public line goes too.
            $this->confirmations->remove($solution, $user);
        }

        return $row;
    }

    public function aboutRun(ProcessRun $run): ?GuidanceResult
    {
        return GuidanceResult::where('run_id', $run->id)->with(['sayer:id,name', 'step'])->first();
    }

    public function aboutSolution(Solutions $solution, User $user): ?GuidanceResult
    {
        return GuidanceResult::where('solution_id', $solution->id)->where('user_id', $user->id)->first();
    }

    /**
     * Whether to ask about a solution: the person saved it to try, on an earlier day, or has answered before. The first look never asks.
     */
    public function asksAbout(?SavedSolution $saved, ?GuidanceResult $said): bool
    {
        return $said !== null || ($saved?->created_at !== null && $saved->created_at->copy()->timezone((string) config('app.display_timezone', 'Africa/Johannesburg'))->toDateString() < Rhythm::today()->toDateString());
    }

    public function forgetOld(): int
    {
        return GuidanceResult::where('updated_at', '<', now()->subMonths(GuidanceResult::KEEP_MONTHS))->delete();
    }

    /**
     * @param  array<string, int>  $which
     * @param  array<string, int|null>  $about
     * @param  \Closure(): list<array{kind: string, title: string, url: string}>  $offers
     */
    private function write(array $which, array $about, string $result, ?string $problem, \Closure $offers): GuidanceResult
    {
        $asksHelp = in_array($result, [GuidanceResult::PARTLY, GuidanceResult::FAILED], true);
        $row = GuidanceResult::updateOrCreate($which, [...$about, 'result' => $result,
            'problem' => $asksHelp && filled($problem) ? Str::limit(trim((string) $problem), 500, '') : null, 'offered' => $asksHelp ? $offers() : null]);
        // The same answer given again starts its time again.
        $row->touch();

        return $row;
    }
}
