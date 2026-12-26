<?php

namespace App\Services\Enquiries;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\Enquiry;
use App\Models\EnquiryMessage;
use App\Models\ProcessRun;
use App\Models\ProcessTemplate;
use App\Models\User;
use App\Services\Departments\JoinedDepartmentsFeature;
use App\Services\Processes\ProcessAccess;
use App\Services\Processes\ProcessService;
use App\Services\Processes\StepWork;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Business Operating System R6: a customer's enquiry starts one of the business's processes, so the quote or the support work follows from it.
 *
 * The run says it came from an enquiry and when that arrived. It never carries the customer's name, the subject or the message: a run is read
 * by everyone who may see the process, an enquiry only by the people who handle it. The link back opens for them alone. In the same way the
 * enquiry names a process only to someone who may see that run.
 */
class EnquiryProcesses
{
    public const SOURCE_PREFIX = 'infodot:enquiry:';

    /** The library process that usually follows an enquiry of each kind. Any other kind is offered with nothing chosen. */
    private const USUAL = [
        'quote' => 'writing-and-sending-a-quote',
        'product' => 'taking-and-fulfilling-a-customer-order',
        'support' => 'handling-customer-support-requests',
    ];

    public function __construct(private JoinedDepartmentsFeature $feature, private ProcessAccess $access, private ProcessService $processes, private StepWork $work) {}

    public function available(): bool
    {
        return $this->feature->available();
    }

    /**
     * What the enquiry page shows this person: the runs they may see, and the processes they may start from it.
     *
     * @return array{runs: Collection<int, ProcessRun>, choices: Collection<int, BusinessProcess>, usual: int|null, starts: bool}|null
     */
    public function card(Enquiry $enquiry, User $user): ?array
    {
        if (! $this->available()) {
            return null;
        }

        $runs = $this->runs($enquiry)->with('process.team')->withCount(['steps', 'steps as done_count' => fn ($q) => $q->whereNotNull('done_at')])->latest('id')->get()
            ->filter(fn (ProcessRun $run) => $this->access->canViewRun($user, $run))->values()->toBase();
        $starts = ! $enquiry->isClosed() && $this->access->drafts($user, $enquiry->team);
        $choices = $starts ? $this->choices($enquiry, $user) : collect();

        if ($runs->isEmpty() && ! $starts) {
            return null;
        }

        $usual = isset(self::USUAL[$enquiry->category]) ? ProcessTemplate::where('slug', self::USUAL[$enquiry->category])->value('id') : null;

        return [
            'runs' => $runs,
            'choices' => $choices,
            'usual' => $usual !== null ? $choices->firstWhere('source_template_id', $usual)?->id : null,
            'starts' => $starts,
        ];
    }

    /** Starts a run from the enquiry, or gives back the one this process already has for it. The caller checks both sides' permissions. */
    public function start(Enquiry $enquiry, BusinessProcess $process, User $user): ProcessRun
    {
        $run = DB::transaction(function () use ($enquiry, $process, $user) {
            Enquiry::whereKey($enquiry->id)->lockForUpdate()->firstOrFail();
            $earlier = $this->runs($enquiry)->where('process_id', $process->id)->get();
            $standing = $earlier->first(fn (ProcessRun $r) => $r->status !== ProcessRun::CANCELLED);

            if ($standing !== null) {
                return $standing;
            }

            $run = $this->processes->startRun($process, $user, 'Enquiry of '.$enquiry->created_at->format('j M Y'), []);
            $run->forceFill(['source' => $this->prefix($enquiry).$process->id.':'.($earlier->count() + 1)])->save();
            BusinessProcessEvent::record($process, $user, 'run_started_by_enquiry', null, $run);
            EnquiryMessage::create(['enquiry_id' => $enquiry->id, 'user_id' => $user->id, 'kind' => EnquiryMessage::EVENT, 'body' => 'Started a process from this enquiry', 'created_at' => now()]);

            return $run;
        });

        if ($run->wasRecentlyCreated) {
            $this->work->sendSoon($run);
        }

        return $run;
    }

    public static function startedFrom(ProcessRun $run): bool
    {
        return str_starts_with((string) $run->source, self::SOURCE_PREFIX);
    }

    /** The enquiry behind a run, for someone who handles it. */
    public function enquiryFor(ProcessRun $run, User $user): ?Enquiry
    {
        if (! self::startedFrom($run)) {
            return null;
        }

        $enquiry = Enquiry::where('team_id', $run->team_id)->where('uuid', explode(':', (string) $run->source)[2] ?? '')->first();

        return $enquiry !== null && $user->can('handle', $enquiry) ? $enquiry : null;
    }

    /** @return Builder<ProcessRun> */
    private function runs(Enquiry $enquiry): Builder
    {
        return ProcessRun::query()->where('team_id', $enquiry->team_id)->where('source', 'like', $this->prefix($enquiry).'%');
    }

    /** @return Collection<int, BusinessProcess> */
    private function choices(Enquiry $enquiry, User $user): Collection
    {
        return BusinessProcess::where('team_id', $enquiry->team_id)->where('status', BusinessProcess::APPROVED)->with('team')->orderBy('name')->get()
            ->filter(fn (BusinessProcess $p) => $this->access->canStartRun($user, $p))->values()->toBase();
    }

    private function prefix(Enquiry $enquiry): string
    {
        return self::SOURCE_PREFIX.$enquiry->uuid.':process:';
    }
}
