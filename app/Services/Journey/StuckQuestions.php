<?php

namespace App\Services\Journey;

use App\Models\ProcessRunStep;
use App\Models\Questions;
use App\Models\User;
use App\Services\Processes\ProcessAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Business journey, Phase C4: "I'm stuck, ask other businesses". A step's button opens the ask form filled from the process and the step;
 * the person changes anything before posting, and the question remembers the step. Public by default (owner decision, 9 December 2026),
 * with the company's name never added; the person can keep it to the company. Behind the journey desk switch.
 */
class StuckQuestions
{
    public function __construct(private ProcessAccess $access) {}

    /** The step, when the journey desk is open and the person belongs to its company; otherwise null (and nothing is filled). */
    public function step(mixed $id, ?User $user): ?ProcessRunStep
    {
        if ($user === null || ! is_numeric($id) || ! app(JourneyDeskFeature::class)->available()) {
            return null;
        }

        $step = ProcessRunStep::with('run.process.team')->find((int) $id);
        $team = $step?->run?->process?->team;

        return $team !== null && $this->access->isMember($user, $team) ? $step : null;
    }

    /**
     * What the ask form starts with. Only the process and the step: never the company's name, people, figures or notes.
     *
     * @return array{question: string, description: string}
     */
    public function draft(ProcessRunStep $step): array
    {
        $process = $step->run->process->name;
        $lines = ['We are working through "'.$process.'" and are stuck on the step "'.$step->title.'".'];

        if ($step->instructions) {
            $lines[] = 'The step says: '.Str::limit(trim($step->instructions), 600);
        }

        $lines[] = 'What we tried:';
        $lines[] = 'Where we are stuck:';
        $lines[] = 'How have other businesses done this step?';

        return [
            'question' => Str::limit('How do other businesses handle "'.$step->title.'"?', 255, ''),
            'description' => implode("\n\n", $lines),
        ];
    }

    /** @return Collection<int, Questions> the questions asked from this step that this person may read */
    public function asked(ProcessRunStep $step): Collection
    {
        return Questions::where('process_run_step_id', $step->id)->latest('id')->limit(5)->get(['id', 'question', 'status', 'visibility', 'team_id']);
    }
}
