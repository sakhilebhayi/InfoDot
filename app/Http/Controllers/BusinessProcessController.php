<?php

namespace App\Http\Controllers;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessVersion;
use App\Models\Solutions;
use App\Models\Team;
use App\Models\User;
use App\Services\Departments\DepartmentAccess;
use App\Services\Journey\CustomerTries;
use App\Services\Processes\ProcessAccess;
use App\Services\Processes\ProcessDocuments;
use App\Services\Processes\ProcessFormStarts;
use App\Services\Processes\ProcessService;
use App\Services\Processes\StepWork;
use App\Services\Week\WeekFeature;
use App\Support\Knowledge\LinkedContent;
use App\Support\Processes\PlatformActions;
use App\Support\Processes\ProcessShape;
use App\Support\TeamRoles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Knowledge to execution, Phase 1: a business's processes. The list, a new process (from scratch or from a solution), the draft
 * editor, approval, retiring, settings, the version history and the history log. Runs live in ProcessRunController.
 */
class BusinessProcessController extends Controller
{
    public function __construct(private ProcessAccess $access, private ProcessService $processes, private ProcessDocuments $documents, private ProcessFormStarts $formStarts, private DepartmentAccess $departments) {}

    public function index(Request $request, Team $team): View
    {
        $user = $request->user();
        abort_unless($this->access->isMember($user, $team), 404);

        $approves = $this->access->approves($user, $team);
        $all = BusinessProcess::where('team_id', $team->id)
            ->with(['owner:id,name', 'currentVersion:id,number,steps', 'draft:id,process_id,number,submitted_at,drafted_by'])
            ->withCount(['runs as open_runs_count' => fn ($q) => $this->departments->runs($q->where('status', 'open'), $user, $team)])
            ->orderBy('name')->get()
            ->filter(fn (BusinessProcess $p) => $this->access->canView($user, $p));

        return view('business.processes.index', [
            'team' => $team,
            'inUse' => $all->where('status', BusinessProcess::APPROVED)->values(),
            'drafts' => $all->where('status', BusinessProcess::DRAFT)->values(),
            'retired' => $all->where('status', BusinessProcess::RETIRED)->values(),
            'waiting' => $approves ? $all->filter(fn (BusinessProcess $p) => $p->draft?->submitted_at !== null)->values() : collect(),
            'canDraft' => $this->access->drafts($user, $team),
            'approves' => $approves,
        ]);
    }

    public function create(Request $request, Team $team): View
    {
        abort_unless($this->access->drafts($request->user(), $team), 403);

        return view('business.processes.edit', ['team' => $team, 'process' => null, 'draft' => null, 'roles' => self::roles()]);
    }

    public function store(Request $request, Team $team): RedirectResponse
    {
        abort_unless($this->access->drafts($request->user(), $team), 403);
        $process = $this->processes->create($team, $request->user(), $this->validated($request));

        return $this->toDraft($team, $process, $request->input('then'), 'Draft saved. Only you and the people who approve can see it.');
    }

    /** "Make this a process" on a solution: a draft in the chosen business, built from the solution's steps. */
    public function fromSolution(Request $request, int $solution): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['team' => ['required', 'string', 'max:64']]);
        $team = Team::where('uuid', $data['team'])->first();
        abort_unless($team !== null && $this->access->drafts($user, $team), 403);

        $from = Solutions::find($solution);
        abort_unless($from !== null && ! $from->isHidden() && $from->visibleTo($user), 404);

        $process = $this->processes->createFromSolution($team, $user, $from);

        return redirect()->route('business.processes.draft', [$team, $process])
            ->with('status', 'A draft process was made from the solution. Check each step and say who does it, then save.');
    }

    public function show(Request $request, Team $team, BusinessProcess $process): View
    {
        $user = $request->user();
        $this->mustBelong($team, $process);
        abort_unless($this->access->canView($user, $process), 404);

        $process->load(['owner:id,name', 'currentVersion.approver:id,name', 'sourceSolution:id,solution_title', 'sourceTemplate:id,slug,title,status,based_on', 'draft.drafter:id,name']);
        $draft = $process->draft;

        return view('business.processes.show', [
            'team' => $team,
            'process' => $process,
            'version' => $process->currentVersion,
            'draft' => $draft !== null && $this->access->canSeeDraft($user, $draft) ? $draft : null,
            'linked' => $process->sourceTemplate?->isPublished() ? app(LinkedContent::class)->process($process->sourceTemplate) : null,
            'versions' => $process->versions()->where('status', '!=', BusinessProcessVersion::DRAFT)->with('approver:id,name')->orderByDesc('number')->get(),
            'openRuns' => $this->departments->runs($process->runs()->getQuery(), $user, $team)->where('status', 'open')->with('steps:id,run_id,done_at,due_on')->latest()->get(),
            'pastRuns' => $this->departments->runs($process->runs()->getQuery(), $user, $team)->where('status', '!=', 'open')->latest()->limit(10)->get(),
            // Someone here only for a step they were given sees the procedure and their run, not the process's whole history.
            'events' => ! $this->departments->seesAll($user, $process) ? collect() : $process->events()->with(['user:id,name', 'run:id,uuid,label'])->latest('id')->limit(40)->get(),
            'members' => $this->processes->members($team)->sortBy('name'),
            'owners' => $this->processes->members($team)->filter(fn (User $u) => $this->access->drafts($u, $team))->sortBy('name'),
            'approves' => $this->access->approves($user, $team),
            'canStartRun' => $this->access->canStartRun($user, $process),
            'isWay' => app(CustomerTries::class)->isWay($process),
            'before' => app(CustomerTries::class)->before($process, $user, $request->query('again')),
            'canStartVersion' => $this->access->canStartVersion($user, $process),
            'access' => $this->access,
            'roleNames' => self::roles(),
            'documentsOn' => $this->documents->isOnFor($team) && ! $this->departments->isPrivate($team, $process->department),
            'document' => $this->documents->state($process),
            'formStartsOn' => $formStartsOn = $this->formStarts->isOnFor($team),
            // The list is asked of Dot.Forms only when an owner or administrator opens the chooser.
            'startForms' => $formStartsOn && $request->query('form') === 'choose' && $this->access->approves($user, $team) ? $this->formStarts->forms($user, $team) : null,
            'choosingForm' => $request->query('form') === 'choose',
            // Guided onboarding G4: how often it comes round, behind its own switch.
            'weekOn' => app(WeekFeature::class)->available(),
        ]);
    }

    public function version(Request $request, Team $team, BusinessProcess $process, int $number): View
    {
        $this->mustBelong($team, $process);
        abort_unless($this->access->canView($request->user(), $process), 404);
        $version = $process->versions()->where('number', $number)->where('status', '!=', BusinessProcessVersion::DRAFT)->with(['approver:id,name', 'drafter:id,name'])->firstOrFail();

        return view('business.processes.version', ['team' => $team, 'process' => $process, 'version' => $version, 'roleNames' => self::roles()]);
    }

    public function draft(Request $request, Team $team, BusinessProcess $process): View|RedirectResponse
    {
        $this->mustBelong($team, $process);
        $draft = $process->draft;
        abort_unless($draft !== null && $this->access->canSeeDraft($request->user(), $draft), 404);

        return view('business.processes.edit', [
            'team' => $team, 'process' => $process, 'draft' => $draft, 'roles' => self::roles(),
            'canEdit' => $this->access->canEditDraft($request->user(), $draft),
            'approves' => $this->access->approves($request->user(), $team),
            'current' => $process->currentVersion,
        ]);
    }

    public function saveDraft(Request $request, Team $team, BusinessProcess $process): RedirectResponse
    {
        $this->mustBelong($team, $process);
        $draft = $process->draft;
        abort_unless($draft !== null && $this->access->canEditDraft($request->user(), $draft), 403);

        $this->processes->saveDraft($draft, $request->user(), $this->validated($request, withSummary: $process->current_version_id !== null));

        return $this->toDraft($team, $process, $request->input('then'), 'Draft saved.');
    }

    public function startVersion(Request $request, Team $team, BusinessProcess $process): RedirectResponse
    {
        $this->mustBelong($team, $process);
        abort_unless($this->access->canStartVersion($request->user(), $process), 403);
        $level = $request->validate(['level' => ['nullable', Rule::in(ProcessShape::levelKeys())]])['level'] ?? null;
        $this->processes->startVersion($process, $request->user(), $level);

        return redirect()->route('business.processes.draft', [$team, $process])
            ->with('status', $level !== null ? 'A new draft at the '.ProcessShape::levelName($level).' level. The version in use stays as it is until this one is approved.' : null);
    }

    public function submit(Request $request, Team $team, BusinessProcess $process): RedirectResponse
    {
        $this->mustBelong($team, $process);
        $draft = $process->draft;
        abort_unless($draft !== null && $this->access->canEditDraft($request->user(), $draft), 403);
        $this->processes->submit($draft, $request->user());

        return redirect()->route('business.processes.draft', [$team, $process])->with('status', 'Sent for approval. The owner and administrators have been told.');
    }

    public function approve(Request $request, Team $team, BusinessProcess $process): RedirectResponse
    {
        $this->mustBelong($team, $process);
        $draft = $process->draft;
        abort_unless($draft !== null && $this->access->approves($request->user(), $team), 403);
        $this->processes->approve($draft, $request->user());

        return redirect()->route('business.processes.show', [$team, $process])->with('status', "Version {$draft->number} approved. It is now the one in use, and runs start from it.");
    }

    /** Save the version in use to Dot.Files again, in this person's name: after a refusal, or when it never went. */
    public function saveDocument(Request $request, Team $team, BusinessProcess $process): RedirectResponse
    {
        $this->mustBelong($team, $process);
        abort_unless($this->access->approves($request->user(), $team), 403);
        $version = $process->currentVersion;
        abort_if($version === null || ! $process->isApproved(), 404);

        if (in_array($version->files_status, [ProcessDocuments::SENDING, ProcessDocuments::FILED], true)) {
            return back()->with('status', $version->files_status === ProcessDocuments::FILED ? 'This version is already in Dot.Files.' : 'It is on its way to Dot.Files.');
        }

        if (! $this->documents->queue($version->setRelation('process', $process), $request->user())) {
            return back()->with('status', 'Saving procedures to Dot.Files is not available for this business.');
        }

        return back()->with('status', 'Sending version '.$version->number.' to Dot.Files. It should be there within a minute.');
    }

    /** Each new copy of a form in Dot.Forms starts a run of this process, in this person's name. */
    public function linkForm(Request $request, Team $team, BusinessProcess $process): RedirectResponse
    {
        $this->mustBelong($team, $process);
        abort_unless($this->access->approves($request->user(), $team) && $this->formStarts->isOnFor($team), 403);
        abort_unless($process->isApproved(), 404);
        $data = $request->validate(['form_id' => ['required', 'string', 'regex:/^\d{1,20}$/']]);

        $refusal = $this->formStarts->link($process, $request->user(), $data['form_id']);

        if ($refusal !== null) {
            return redirect()->route('business.processes.show', [$team, $process])->withErrors(['form_id' => $refusal]);
        }

        return redirect()->route('business.processes.show', [$team, $process])->with('status', 'Linked. Each new copy of '.$process->start_form_title.' now starts this process.');
    }

    public function unlinkForm(Request $request, Team $team, BusinessProcess $process): RedirectResponse
    {
        $this->mustBelong($team, $process);
        abort_unless($this->access->approves($request->user(), $team), 403);
        $this->formStarts->unlink($process, $request->user());

        return back()->with('status', 'The form no longer starts this process. Runs it started are kept.');
    }

    public function discard(Request $request, Team $team, BusinessProcess $process): RedirectResponse
    {
        $this->mustBelong($team, $process);
        $draft = $process->draft;
        abort_unless($draft !== null && $this->access->canEditDraft($request->user(), $draft), 403);

        return $this->processes->discardDraft($draft, $request->user()) === null
            ? redirect()->route('business.processes', $team)->with('status', 'The draft was deleted.')
            : redirect()->route('business.processes.show', [$team, $process])->with('status', 'The draft was discarded. The version in use has not changed.');
    }

    public function retire(Request $request, Team $team, BusinessProcess $process): RedirectResponse
    {
        $this->mustBelong($team, $process);
        abort_unless($this->access->approves($request->user(), $team), 403);
        $this->processes->retire($process, $request->user());

        return back()->with('status', 'Retired. Runs already open can still be finished; no new run can start.');
    }

    public function restore(Request $request, Team $team, BusinessProcess $process): RedirectResponse
    {
        $this->mustBelong($team, $process);
        abort_unless($this->access->approves($request->user(), $team), 403);
        $this->processes->restore($process, $request->user());

        return back()->with('status', 'The process is back in use.');
    }

    public function settings(Request $request, Team $team, BusinessProcess $process): RedirectResponse
    {
        $this->mustBelong($team, $process);
        abort_unless($this->access->approves($request->user(), $team), 403);

        $data = $request->validate([
            'owner_id' => ['nullable', 'integer'],
            'review_months' => ['nullable', 'integer', Rule::in(BusinessProcess::REVIEW_MONTHS)],
            'category' => ['nullable', 'string', 'max:60'],
        ]);

        $owner = isset($data['owner_id']) ? $this->processes->members($team)->get((int) $data['owner_id']) : null;
        if (isset($data['owner_id']) && $owner === null) {
            return back()->withErrors(['owner_id' => 'Choose someone in this business.']);
        }

        $category = isset($data['category']) && trim($data['category']) !== '' ? trim($data['category']) : null;
        $this->processes->saveSettings($process, $request->user(), $owner, isset($data['review_months']) ? (int) $data['review_months'] : null, $category);

        return back()->with('status', 'Saved.');
    }

    public function reviewed(Request $request, Team $team, BusinessProcess $process): RedirectResponse
    {
        $this->mustBelong($team, $process);
        $user = $request->user();
        abort_unless($this->access->approves($user, $team) || ((int) $process->owner_id === (int) $user->id && $this->access->drafts($user, $team)), 403);
        $this->processes->markReviewed($process, $user);

        return back()->with('status', 'Marked as reviewed. The next review date has moved on.');
    }

    /** @return array<string, string> */
    public static function roles(): array
    {
        return [TeamRoles::OWNER => 'Owner', TeamRoles::ADMIN => 'Administrator', TeamRoles::MANAGER => 'Manager', TeamRoles::MEMBER => 'Member'];
    }

    private function mustBelong(Team $team, BusinessProcess $process): void
    {
        abort_unless((int) $process->team_id === (int) $team->id, 404);
    }

    private function toDraft(Team $team, BusinessProcess $process, mixed $then, string $status): RedirectResponse
    {
        if ($then === 'submit') {
            $draft = BusinessProcessVersion::draftOf($process);
            if ($draft !== null) {
                $this->processes->submit($draft, request()->user());
                $status = 'Saved and sent for approval. The owner and administrators have been told.';
            }
        }

        return redirect()->route('business.processes.draft', [$team, $process])->with('status', $status);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $withSummary = false): array
    {
        // A row marked "Remove", or left wholly empty (the editor always offers one), is not a step.
        $filled = fn ($v) => is_string($v) && trim($v) !== '';
        $request->merge(['steps' => collect((array) $request->input('steps', []))
            ->filter(fn ($s) => is_array($s) && empty($s['remove']) && ($filled($s['title'] ?? null) || $filled($s['instructions'] ?? null) || $filled($s['needs'] ?? null)))
            ->map(fn (array $s) => array_diff_key($s, ['remove' => true]))
            ->values()->all()]);

        return $request->validate([
            ...ProcessShape::rules(),
            'name' => ['required', 'string', 'max:120'],
            'level' => ['nullable', Rule::in(ProcessShape::levelKeys())],
            'category' => ['nullable', 'string', 'max:60'],
            'change_summary' => [$withSummary ? 'nullable' : 'prohibited', 'string', 'max:500'],
            'steps' => ['required', 'array', 'min:1', 'max:50'],
            'steps.*.title' => ['required', 'string', 'max:160'],
            'steps.*.instructions' => ['nullable', 'string', 'max:2000'],
            'steps.*.needs' => ['nullable', 'string', 'max:500'],
            'steps.*.role' => ['nullable', Rule::in(array_keys(self::roles()))],
            'steps.*.due_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'steps.*.approval' => ['nullable', 'boolean'],
            'steps.*.tool' => ['nullable', Rule::in(StepWork::choiceKeys())],
            'steps.*.action' => ['nullable', Rule::in(array_keys(PlatformActions::ACTIONS))],
        ], [
            'steps.required' => 'Add at least one step.',
            'steps.*.title.required' => 'Every step needs a title.',
            'steps.*.due_days.max' => 'A step can be due at most 365 days after the run starts.',
            'platforms.*.in' => 'Choose a Dot platform from the list.',
        ]);
    }
}
