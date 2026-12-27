<?php

namespace App\Services\Journey;

use App\Models\ContentLink;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Services\Knowledge\LinkRecord;
use Illuminate\Support\Collection;

/**
 * Business navigation N3: what usually follows a process a business has just finished, with the reason, taken from the record of links. A
 * process the business already has, says is in place, or said is not for it, is left out, so the list holds only work still to do.
 */
class NextProcesses
{
    public const LIMIT = 3;

    public function __construct(private LinkRecord $links, private JourneyDesk $desk) {}

    /**
     * Null when there is nothing to say: the run is not finished, or the process is the business's own and the library knows no next one. An
     * empty list means everything that usually follows is already in place.
     *
     * @return Collection<int, ProcessTemplate>|null each with its link (why, requirement, source_url) as the relation "link"
     */
    public function after(ProcessRun $run): ?Collection
    {
        $template = $run->status === ProcessRun::DONE ? $run->process->sourceTemplate : null;
        $next = $template === null ? collect() : $this->links->processes($template->slug, ContentLink::NEXT);

        return $next->isEmpty() ? null : $this->desk->stillToDo($run->process->team, $next)->take(self::LIMIT)->values();
    }
}
