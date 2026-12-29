<?php

namespace App\Services\Growth;

use App\Models\BusinessProcess;
use App\Models\PilotBusiness;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Support\Processes\Rhythm;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Where each pilot business is with its process (market brief, owner 2026-12-15). The process is the one chosen for the business, or
 * the one its stage suggests: registering the business for an idea or a business just starting, invoicing for one that trades. The
 * state is read from the business's own records: whether it adopted the template, and how far its latest run of it has gone.
 */
class PilotProgress
{
    /** The template suggested for a business at this stage (the profile's "stage" answer). */
    public const SUGGESTED = ['idea' => 'registering-the-business', 'starting' => 'registering-the-business'];

    public const TRADING = 'invoicing-and-following-up';

    public static function suggestedFor(?string $stage): string
    {
        return self::SUGGESTED[$stage ?? ''] ?? self::TRADING;
    }

    /**
     * @return list<array{pilot: PilotBusiness, template: ?ProcessTemplate, chosen: bool, state: string, label: string, done: int, total: int, at: ?string, overdue: bool, last: ?CarbonInterface}>
     */
    public function rows(): array
    {
        $pilots = PilotBusiness::query()->with('team.profile')->orderBy('created_at')->get();
        $templates = ProcessTemplate::query()->get()->keyBy('slug');
        $rows = [];

        foreach ($pilots as $pilot) {
            $chosen = $pilot->template_slug !== null;
            $template = $templates->get($pilot->template_slug ?? self::suggestedFor($pilot->team?->profile?->stage));
            $row = ['pilot' => $pilot, 'template' => $template, 'chosen' => $chosen, 'state' => 'not_adopted', 'label' => 'Not adopted yet', 'done' => 0, 'total' => 0, 'at' => null, 'overdue' => false, 'last' => null];

            $process = $template === null ? null : BusinessProcess::query()->where('team_id', $pilot->team_id)->where('source_template_id', $template->id)
                ->where('status', '!=', BusinessProcess::RETIRED)->latest('id')->first();
            if ($process !== null) {
                $row = array_merge($row, ['state' => 'adopted', 'label' => $process->status === BusinessProcess::APPROVED ? 'Adopted, no run yet' : 'Adopted, not approved yet', 'last' => $process->updated_at]);
                $run = ProcessRun::query()->where('process_id', $process->id)->where('status', '!=', ProcessRun::CANCELLED)->latest('id')->first();
                if ($run !== null) {
                    $steps = DB::table('process_run_steps')->where('run_id', $run->id)->orderBy('position')->get(['position', 'title', 'due_on', 'done_at']);
                    $next = $steps->first(fn ($s) => $s->done_at === null);
                    $lastDone = $steps->max('done_at');
                    $row = array_merge($row, [
                        'state' => $run->status === ProcessRun::DONE ? 'finished' : 'running',
                        'label' => $run->status === ProcessRun::DONE ? 'Finished' : 'Running',
                        'done' => $steps->whereNotNull('done_at')->count(),
                        'total' => $steps->count(),
                        'at' => $next === null ? null : 'Step '.$next->position.': '.$next->title,
                        'overdue' => $next !== null && $next->due_on !== null && $next->due_on < Rhythm::today()->toDateString(),
                        'last' => $lastDone !== null ? now()->parse($lastDone) : $run->updated_at,
                    ]);
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }
}
