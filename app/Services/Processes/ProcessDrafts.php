<?php

namespace App\Services\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessEvent;
use App\Models\BusinessProcessVersion;
use App\Models\ProcessTemplate;
use App\Models\Solutions;
use App\Models\Steps;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotice;
use App\Services\Knowledge\InAppNotices;
use App\Support\Departments;
use App\Support\Processes\PlatformActions;
use App\Support\Processes\ProcessShape;
use App\Support\Processes\Rhythm;
use App\Support\TeamRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Refactoring Phase 2d, from ProcessService: writing a process and its versions, from a first draft to the version in use. Each change is
 * one transaction that locks the rows it decides on and writes the history. Permission checks are the caller's (see ProcessAccess).
 */
final class ProcessDrafts
{
    public function __construct(private InAppNotices $notices, private ProcessDocuments $documents, private ProcessAccess $access) {}

    /**
     * A new process, as a first draft.
     *
     * @param  array{name: string, purpose?: ?string, trigger?: ?string, expected_outcome?: ?string, measures?: ?string, steps: list<array<string, mixed>>, category?: ?string}  $data
     */
    public function create(Team $team, User $user, array $data, ?Solutions $from = null, ?ProcessTemplate $template = null): BusinessProcess
    {
        return DB::transaction(function () use ($team, $user, $data, $from, $template) {
            $process = BusinessProcess::create([
                'team_id' => $team->id,
                'name' => $data['name'],
                'category' => $data['category'] ?? null,
                'department' => $template === null ? null : Departments::ofTemplate($template->slug),
                'owner_id' => $user->id,
                'status' => BusinessProcess::DRAFT,
                'source' => $from ? 'solution' : ($template ? 'template' : 'scratch'),
                'source_solution_id' => $from?->id,
                'source_template_id' => $template?->id,
                'source_template_version' => $template?->version,
                'created_by' => $user->id,
            ]);

            $process->versions()->create([
                'number' => 1,
                'status' => BusinessProcessVersion::DRAFT,
                'drafted_by' => $user->id,
                ...$this->content($data),
            ]);

            BusinessProcessEvent::record($process, $user, match (true) {
                $from !== null => 'created_from_solution',
                $template !== null => 'created_from_template',
                default => 'created',
            }, $from ? ['solution' => $from->id] : ($template ? ['template' => $template->slug, 'version' => $template->version] : null));

            return $process;
        });
    }

    /**
     * A first draft copied from a published template, at the level the business chose. The copy is the business's own and carries every
     * section of the template: the process keeps which template and version it came from, and nothing else ties them together.
     */
    public function createFromTemplate(Team $team, User $user, ProcessTemplate $template, ?string $level = null): BusinessProcess
    {
        return DB::transaction(function () use ($team, $user, $template, $level) {
            $copy = ['name' => Str::limit($template->title, 120, ''), 'category' => Str::limit($template->functionName(), 60, ''),
                'purpose' => trim((string) ($template->purpose ?: $template->summary)), 'level' => ProcessShape::level($level),
                'platforms' => $template->platforms, 'indicators' => $template->indicators, 'steps' => array_slice($template->steps, 0, 50)];

            foreach (array_keys(ProcessShape::SECTIONS) as $field) {
                $copy[$field] ??= $template->getAttribute($field);
            }

            // A template's sections may be longer than a business's own process allows: each is cut to fit, never refused.
            foreach (ProcessShape::SECTIONS as $field => $section) {
                $copy[$field] = Str::limit(trim((string) $copy[$field]), $section['max'], '');
            }

            $process = $this->create($team, $user, $copy, template: $template);

            $process->update([
                'review_months' => in_array($template->review_months, BusinessProcess::REVIEW_MONTHS, true) ? $template->review_months : null,
            ]);

            return $process;
        });
    }

    /** A first draft built from a solution's description and steps. The solution itself is never changed. */
    public function createFromSolution(Team $team, User $user, Solutions $solution): BusinessProcess
    {
        $steps = Steps::where('solution_id', $solution->id)->orderBy('id')->limit(50)->get()
            ->map(fn (Steps $s) => [
                'title' => Str::limit(self::text($s->solution_heading), 160, ''),
                'instructions' => Str::limit(self::text($s->solution_body), 2000, '') ?: null,
                'needs' => null, 'role' => null, 'due_days' => null, 'approval' => false,
            ])
            ->filter(fn (array $s) => $s['title'] !== '')
            ->values()->all();

        return $this->create($team, $user, [
            'name' => Str::limit(trim((string) $solution->solution_title), 120, ''),
            'purpose' => Str::limit(trim((string) $solution->solution_description), 1000, '') ?: null,
            'steps' => $steps ?: [['title' => 'First step', 'instructions' => null, 'needs' => null, 'role' => null, 'due_days' => null, 'approval' => false]],
        ], $solution);
    }

    /**
     * @param  array{name: string, purpose?: ?string, trigger?: ?string, expected_outcome?: ?string, measures?: ?string, steps: list<array<string, mixed>>, change_summary?: ?string, category?: ?string}  $data
     */
    public function saveDraft(BusinessProcessVersion $draft, User $user, array $data): BusinessProcessVersion
    {
        return DB::transaction(function () use ($draft, $user, $data) {
            $draft = BusinessProcessVersion::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            $this->mustBeDraft($draft);

            // Saving a draft that was waiting for approval takes it back: the approvers would otherwise approve words they never read.
            $draft->update([...$this->content($data), 'submitted_at' => null]);

            $process = $draft->process;
            if ($process->status === BusinessProcess::DRAFT) {
                $process->update(['name' => $draft->name, 'category' => $data['category'] ?? $process->category]);
            }

            BusinessProcessEvent::record($process, $user, 'draft_saved', ['version' => $draft->number]);

            return $draft;
        });
    }

    /** The next version of a process in use, starting as a copy of the one in use. Returns the draft already open, if there is one. */
    public function startVersion(BusinessProcess $process, User $user, ?string $level = null): BusinessProcessVersion
    {
        return DB::transaction(function () use ($process, $user, $level) {
            $process = BusinessProcess::whereKey($process->id)->lockForUpdate()->firstOrFail();

            // A draft already open is the one to change: asking for another level moves it there, and saving takes it back from approval.
            if ($existing = BusinessProcessVersion::draftOf($process)) {
                if ($level !== null && $existing->level !== ProcessShape::level($level)) {
                    $existing->update(['level' => ProcessShape::level($level), 'submitted_at' => null]);
                    BusinessProcessEvent::record($process, $user, 'level_changed', ['version' => $existing->number, 'level' => $existing->level]);
                }

                return $existing;
            }

            if (! $process->isApproved()) {
                throw ValidationException::withMessages(['process' => 'Only a process in use can have a new version.']);
            }

            $current = $process->currentVersion;
            $draft = $process->versions()->create([
                'number' => (int) $process->versions()->max('number') + 1,
                'status' => BusinessProcessVersion::DRAFT,
                'drafted_by' => $user->id,
                ...$current->only(BusinessProcessVersion::CARRIED),
                ...($level !== null ? ['level' => ProcessShape::level($level)] : []),
            ]);

            BusinessProcessEvent::record($process, $user, 'draft_started', ['version' => $draft->number]);

            return $draft;
        });
    }

    /** A draft thrown away. For a process never approved, the process goes with it: there was nothing else to it. */
    public function discardDraft(BusinessProcessVersion $draft, User $user): ?BusinessProcess
    {
        return DB::transaction(function () use ($draft, $user) {
            $draft = BusinessProcessVersion::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            $this->mustBeDraft($draft);
            $process = $draft->process;

            if ($process->status === BusinessProcess::DRAFT) {
                $process->delete();

                return null;
            }

            $draft->delete();
            BusinessProcessEvent::record($process, $user, 'draft_discarded', ['version' => $draft->number]);

            return $process;
        });
    }

    /** A manager asks the owner and administrators to approve the draft. */
    public function submit(BusinessProcessVersion $draft, User $user): void
    {
        DB::transaction(function () use ($draft, $user) {
            $draft = BusinessProcessVersion::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            $this->mustBeDraft($draft);

            if ($draft->submitted_at !== null) {
                return;
            }

            $draft->update(['submitted_at' => now()]);
            $process = $draft->process;
            BusinessProcessEvent::record($process, $user, 'submitted', ['version' => $draft->number]);

            foreach ($this->approvers($process->team) as $approver) {
                $this->notices->record(UserNotice::PROCESS_APPROVAL_WANTED, $approver, 'process', $process->id, "pa:{$draft->id}", $user);
            }
        });
    }

    /** The draft becomes the version in use; the one before it is kept as history. */
    public function approve(BusinessProcessVersion $draft, User $user): BusinessProcess
    {
        return DB::transaction(function () use ($draft, $user) {
            $process = BusinessProcess::whereKey($draft->process_id)->lockForUpdate()->firstOrFail();
            $draft = BusinessProcessVersion::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            $this->mustBeDraft($draft);

            if ($process->isRetired()) {
                throw ValidationException::withMessages(['process' => 'Bring the process back into use before approving a version of it.']);
            }

            if ($process->current_version_id !== null) {
                BusinessProcessVersion::whereKey($process->current_version_id)->update(['status' => BusinessProcessVersion::SUPERSEDED]);
            }

            $draft->update(['status' => BusinessProcessVersion::APPROVED, 'approved_by' => $user->id, 'approved_at' => now()]);

            $process->update([
                'status' => BusinessProcess::APPROVED,
                'current_version_id' => $draft->id,
                'name' => $draft->name,
                'next_review_on' => $process->review_months ? Rhythm::today()->addMonthsNoOverflow($process->review_months) : $process->next_review_on,
            ]);

            BusinessProcessEvent::record($process, $user, 'approved', ['version' => $draft->number]);
            $this->documents->queue($draft->setRelation('process', $process), $user);

            if ($draft->drafted_by !== null) {
                $this->notices->record(UserNotice::PROCESS_APPROVED, User::find($draft->drafted_by), 'process', $process->id, "pv:{$draft->id}", $user);
            }

            return $process;
        });
    }

    /** @return list<User> */
    private function approvers(Team $team): array
    {
        return $team->allUsers()->filter(fn (User $u) => $this->access->approves($u, $team))->values()->all();
    }

    private function mustBeDraft(BusinessProcessVersion $version): void
    {
        if (! $version->isDraft()) {
            throw ValidationException::withMessages(['version' => 'This version was approved, so it can no longer be changed. Start a new version instead.']);
        }
    }

    /**
     * The words of a version from validated input, with each step reduced to the fields a version keeps.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function content(array $data): array
    {
        $blank = fn ($v) => is_string($v) && trim($v) !== '' ? trim($v) : null;

        $content = ['name' => trim((string) $data['name']), 'level' => ProcessShape::level($data['level'] ?? null)];
        foreach (array_keys(ProcessShape::SECTIONS) as $field) {
            $content[$field] = $blank($data[$field] ?? null);
        }

        return $content + [
            'change_summary' => $blank($data['change_summary'] ?? null),
            'platforms' => ProcessShape::platforms($data['platforms'] ?? []) ?: null,
            'indicators' => ProcessShape::indicators($data['indicators'] ?? []) ?: null,
            'steps' => array_values(array_map(fn (array $s) => self::withTool([
                'title' => trim((string) $s['title']),
                'instructions' => $blank($s['instructions'] ?? null),
                'needs' => $blank($s['needs'] ?? null),
                'role' => in_array($s['role'] ?? null, [TeamRoles::OWNER, ...TeamRoles::ASSIGNABLE], true) ? $s['role'] : null,
                'due_days' => isset($s['due_days']) && $s['due_days'] !== '' ? (int) $s['due_days'] : null,
                'approval' => filter_var($s['approval'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'level' => ProcessShape::level($s['level'] ?? null),
            ] + self::withAction($s['action'] ?? null), $s['tool'] ?? null), $data['steps'])),
        ];
    }

    /**
     * Where a step is done: kept only when it names a Dot platform that takes process steps, so a step ticked in InfoDot
     * is stored as it was before Phase 3. An approval always stays in InfoDot.
     *
     * @param  array<string, mixed>  $step
     * @return array<string, mixed>
     */
    private static function withTool(array $step, mixed $tool): array
    {
        $choice = $step['approval'] ? null : StepWork::parseChoice($tool);

        if ($choice !== null) {
            $step['tool'] = $choice[0];

            if ($choice[1] !== null) {
                $step['tool_kind'] = $choice[1];
            }
        }

        return $step;
    }

    /**
     * Phase C3: the Dot platform page a step opens, kept only when it is in the register.
     *
     * @return array{action?: string}
     */
    public static function withAction(mixed $action): array
    {
        $key = PlatformActions::key($action);

        return $key !== null ? ['action' => $key] : [];
    }

    /** A solution step's heading or body: stored as text, though the old cast calls it an array. */
    private static function text(mixed $value): string
    {
        return trim(is_array($value) ? implode("\n", array_map('strval', $value)) : (string) $value);
    }
}
