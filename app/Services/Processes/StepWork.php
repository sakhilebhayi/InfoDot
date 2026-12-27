<?php

namespace App\Services\Processes;

use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Connect\TokenIssuer;
use App\Services\Departments\JoinedDepartmentsFeature;
use App\Services\Platforms\PlatformAccess;
use App\Support\Departments;
use App\Support\EcosystemHandoff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Knowledge to execution, Phase 3: a run step done on a Dot platform (work contract 0.4).
 *
 * When a run starts, each step whose version says "done in Dot.Tasks" (or another platform on the work list) is marked
 * `sending`. InfoDot then asks the platform to make the record, for the person who started the run, in the run's
 * business. The work's source is `infodot:process-step:<step uuid>`, so a step sent twice still makes one record.
 *
 * The platform tells InfoDot when the record is finished (POST /api/connect/v1/work-updates), and the sync command asks
 * every minute about anything still open, so a missed message is caught. A finished record ticks the step; a record
 * opened again reopens it; a deleted record hands the step back to InfoDot.
 *
 * While the record is live on the platform the step is ticked there, not here. A refusal, a platform that cannot be
 * reached, or a platform taken off the work list returns the step to ticking in InfoDot, with what was recorded kept.
 */
class StepWork
{
    public const SENDING = 'sending';

    public const OPEN = 'open';

    public const STARTED = 'started';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    public const REFUSED = 'refused';

    public const UNREACHABLE = 'unreachable';

    public const SKIPPED = 'skipped';

    /** The statuses a platform reports. */
    public const REPORTED = [self::OPEN, self::STARTED, self::DONE, self::CANCELLED];

    /** While the record is in one of these, the step is ticked on the platform. */
    public const HELD = [self::OPEN, self::STARTED, self::DONE];

    /** Sending is tried once a minute this many times before the step is handed back. */
    public const MAX_TRIES = 30;

    public const SOURCE_PREFIX = 'infodot:process-step:';

    /** The records that are asked for only once the approvals before them are given. */
    private const AFTER_APPROVAL = ['bill'];

    public function __construct(private TokenIssuer $tokens, private PlatformAccess $platforms, private JoinedDepartmentsFeature $joined) {}

    /** Whether work can be sent to this platform at all: Connect is on and the platform is on the work list. */
    public function isOn(?string $platform): bool
    {
        return $platform !== null && (bool) config('connect.enabled')
            && in_array($platform, (array) config('connect.work_platforms', []), true)
            && in_array('work.create', (array) config("connect.connections.infodot.$platform", []), true);
    }

    public function label(?string $platform): string
    {
        return (string) config("connect.work_labels.$platform", $platform !== null ? 'Dot.'.Str::title($platform) : 'the platform');
    }

    /**
     * The sorts of record a platform makes for a step, when it makes more than one (Dot.HR: onboarding, offboarding).
     *
     * @return list<string>
     */
    public static function kinds(?string $platform): array
    {
        return $platform === null ? [] : array_values(array_map('strval', (array) config("connect.work_kinds.$platform", [])));
    }

    /** What a step becomes on the platform, in words: "a task", "an onboarding checklist", "an expense claim". */
    public static function record(?string $kind): string
    {
        if ($kind === null) {
            return 'a task';
        }

        return (string) (config("connect.work_kind_words.$kind.record")
            ?? (preg_match('/^[aeiou]/', $kind) === 1 ? 'an ' : 'a ').str_replace('_', ' ', $kind).' checklist');
    }

    /** The one word for it: "task", "checklist", "claim", "invoice", "bill". */
    public static function noun(?string $kind): string
    {
        return $kind === null ? 'task' : (string) config("connect.work_kind_words.$kind.noun", 'checklist');
    }

    /** Whether a step of this kind must be given to someone (onboarding is about one person; a document is not). */
    public static function needsPerson(?string $kind): bool
    {
        return $kind !== null && (bool) config("connect.work_kind_words.$kind.needs_person", true);
    }

    /** Who a step of this kind must be given to: "the person joining", "the person claiming". */
    public static function who(?string $kind): string
    {
        return (string) config("connect.work_kind_words.$kind.who", 'the person this step is about');
    }

    /**
     * Each way a step can be done on these platforms, as the editor offers it: "tasks", or "hr:onboarding" for a
     * platform with kinds.
     *
     * @param  array<string, string>  $platforms  key => label
     * @return array<string, string> choice => words
     */
    public static function choices(array $platforms): array
    {
        $choices = [];

        foreach ($platforms as $key => $label) {
            $kinds = self::kinds($key);

            foreach ($kinds === [] ? [null] : $kinds as $kind) {
                $choices[$kind === null ? $key : "$key:$kind"] = 'As '.self::record($kind).' in '.$label;
            }
        }

        return $choices;
    }

    /**
     * Every choice a draft may store, switched on or not.
     *
     * @return list<string>
     */
    public static function choiceKeys(): array
    {
        return array_keys(self::choices((array) config('connect.work_labels', [])));
    }

    /**
     * Read a choice back into platform and kind; null when it names no platform, or a platform with kinds without one.
     *
     * @return array{0: string, 1: string|null}|null
     */
    public static function parseChoice(mixed $choice): ?array
    {
        if (! is_string($choice) || ! in_array($choice, self::choiceKeys(), true)) {
            return null;
        }

        [$platform, $kind] = array_pad(explode(':', $choice, 2), 2, null);

        return [$platform, $kind];
    }

    /**
     * The editor's value for a step as stored (tool and tool_kind) or as typed back after a failed save ("hr:onboarding").
     *
     * @param  array<string, mixed>  $step
     */
    public static function choiceOf(array $step): string
    {
        $tool = (string) ($step['tool'] ?? '');

        if ($tool === '' || str_contains($tool, ':')) {
            return $tool;
        }

        return isset($step['tool_kind']) && $step['tool_kind'] !== '' ? $tool.':'.$step['tool_kind'] : $tool;
    }

    /**
     * The platforms a step in this business can be done on: switched on, and held by the business.
     *
     * @return array<string, string> key => label
     */
    public function offered(Team $team): array
    {
        $offered = [];

        foreach ((array) config('connect.work_platforms', []) as $key) {
            if ($this->isOn($key) && $this->platforms->companyHolds($team, $key)) {
                $offered[$key] = $this->label($key);
            }
        }

        return $offered;
    }

    /**
     * Every platform a step may name in the editor, held by this business or not (a draft can name it before the business
     * takes the platform; the run decides). Only platforms that are switched on.
     *
     * @return array<string, string>
     */
    public function choosable(): array
    {
        $choosable = [];

        foreach ((array) config('connect.work_platforms', []) as $key) {
            if ($this->isOn($key)) {
                $choosable[$key] = $this->label($key);
            }
        }

        return $choosable;
    }

    /** The step's record is live on a platform that is still switched on, so it is ticked there. */
    public function heldElsewhere(ProcessRunStep $step): bool
    {
        return $this->isOn($step->platform) && in_array($step->platform_status, self::HELD, true);
    }

    /** Waiting for its first answer from the platform. */
    public function isSending(ProcessRunStep $step): bool
    {
        return $this->isOn($step->platform) && $step->platform_status === self::SENDING;
    }

    public function source(ProcessRunStep $step): string
    {
        return self::SOURCE_PREFIX.$step->uuid;
    }

    /**
     * The approval a step waits for before its platform is asked (R6): a supplier bill is not asked for until every approval before it is
     * given. Null when it waits for none, and always while joined departments are switched off.
     */
    public function waitsFor(ProcessRunStep $step): ?ProcessRunStep
    {
        if ($step->platform_status !== self::SENDING || ! in_array($step->platform_kind, self::AFTER_APPROVAL, true) || ! $this->joined->available()) {
            return null;
        }

        return ProcessRunStep::where('run_id', $step->run_id)->where('position', '<', $step->position)->where('needs_approval', true)->whereNull('done_at')->orderBy('position')->first();
    }

    /** @return Builder<ProcessRunStep> this run's steps that can go to their platforms now */
    public function sendable(ProcessRun $run): Builder
    {
        return $this->pastApproval(ProcessRunStep::where('run_id', $run->id)->where('platform_status', self::SENDING));
    }

    /**
     * Leaves out the steps still waiting for an approval, so they neither go nor take up a round.
     *
     * @param  Builder<ProcessRunStep>  $query
     * @return Builder<ProcessRunStep>
     */
    private function pastApproval(Builder $query): Builder
    {
        if (! $this->joined->available()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->whereNull('platform_kind')->orWhereNotIn('platform_kind', self::AFTER_APPROVAL)
            ->orWhereNotExists(fn ($sub) => $sub->selectRaw('1')->from('process_run_steps as earlier')->whereColumn('earlier.run_id', 'process_run_steps.run_id')
                ->whereColumn('earlier.position', '<', 'process_run_steps.position')->where('earlier.needs_approval', true)->whereNull('earlier.done_at')));
    }

    /** Send this run's waiting steps straight after the response, so the records usually exist within a second. */
    public function sendSoon(ProcessRun $run): void
    {
        $ids = $this->sendable($run)->pluck('id')->all();

        if ($ids !== []) {
            dispatch(fn () => rescue(fn () => app(self::class)->sendIds($ids)))->afterResponse();
        }
    }

    /** @param  list<int>  $ids */
    public function sendIds(array $ids): int
    {
        $sent = 0;

        foreach (ProcessRunStep::whereIn('id', $ids)->get() as $step) {
            $sent += (int) $this->send($step);
        }

        return $sent;
    }

    /** Every step still waiting to be sent, oldest first. Returns how many the platform took. */
    public function sendWaiting(int $limit = 50): int
    {
        $sent = 0;
        $unreachable = 0;

        // Only steps for a platform switched on for process steps are picked up. A switched-off platform's steps keep waiting
        // for it to come back, and neither fill the round nor count as unreachable, so they cannot hold up the others.
        $on = array_values(array_filter((array) config('connect.work_platforms', []), fn ($platform) => is_string($platform) && $this->isOn($platform)));
        if ($on === []) {
            return 0;
        }

        $waiting = $this->pastApproval(ProcessRunStep::where('platform_status', self::SENDING))->whereIn('platform', $on)->whereNull('done_at')
            ->whereHas('run', fn ($q) => $q->where('status', ProcessRun::OPEN))
            ->orderBy('id')->limit($limit)->get();

        foreach ($waiting as $step) {
            $before = $step->platform_status;
            $sent += (int) $this->send($step);

            // A platform that is down stops this round after three tries, so one slow platform cannot hold up the minute.
            if ($before === self::SENDING && $step->fresh()?->platform_status === self::SENDING && ++$unreachable >= 3) {
                break;
            }
        }

        return $sent;
    }

    /**
     * Ask the platform to make the record for one step. Returns true when the platform has it. Safe to call twice: the
     * platform answers a repeated source with the record it already made.
     */
    public function send(ProcessRunStep $step): bool
    {
        $step->loadMissing('run.process.team', 'run.starter', 'assignee');
        $run = $step->run;
        $platform = (string) $step->platform;

        if ($step->platform_status !== self::SENDING || $step->isDone() || ! $run->isOpen() || ! $this->isOn($platform) || $this->waitsFor($step) !== null) {
            return false;
        }

        // Claim it, so two overlapping sends do not both ask (the platform would still make one record).
        $claimed = ProcessRunStep::whereKey($step->id)->where('platform_status', self::SENDING)
            ->where(fn ($q) => $q->whereNull('platform_synced_at')->orWhere('platform_synced_at', '<', now()->subSeconds(45)))
            ->update(['platform_synced_at' => now()]);

        if ($claimed === 0) {
            return false;
        }

        $team = $run->process->team;
        $starter = $run->starter;

        if ($starter === null || ! $starter->belongsToTeam($team)) {
            return $this->refuse($step, 'The person who started this run has left the business, so nothing was sent to '.$this->label($platform).'. Mark this step here when it is done.');
        }

        if (! $this->platforms->companyHolds($team, $platform)) {
            return $this->refuse($step, 'This business no longer has '.$this->label($platform).', so nothing was sent. Mark this step here when it is done.');
        }

        $url = EcosystemHandoff::apiUrlFor($platform, '/api/connect/v1/work');

        if ($url === null) {
            return $this->retry($step, 'no trusted address for this platform');
        }

        if ($step->uuid === null) {
            $step->forceFill(['uuid' => (string) Str::uuid()])->save();
        }

        try {
            $response = Http::withToken($this->tokens->onBehalf('infodot', $platform, ['work.create'], $starter, $team))
                ->acceptJson()->asJson()->timeout(5)->post($url, $this->order($step, $team));
        } catch (ConnectionException) {
            return $this->retry($step, 'unreachable');
        }

        return $this->settle($step, $platform, $response);
    }

    /**
     * What the platform's answer means for the step: a record made, a refusal (with its reason, a step it cannot read, or no
     * work route at all), or a try to repeat. A refused token is logged before it is retried.
     */
    private function settle(ProcessRunStep $step, string $platform, Response $response): bool
    {
        if ($response->successful() && is_array($response->json())) {
            $this->apply($step, $platform, $response->json());

            return true;
        }

        $error = (string) $response->json('error', '');

        if ($response->status() === 422 && $error === 'refused') {
            return $this->refuse($step, $this->refusal($platform, (string) $response->json('reason', ''), $step->platform_kind));
        }

        if ($response->status() === 422) {
            Log::warning('A platform did not accept a process step.', ['platform' => $platform, 'step' => $step->id, 'fields' => $response->json('fields')]);

            return $this->refuse($step, $this->label($platform).' could not take this step as it is written. Mark this step here when it is done.');
        }

        if (in_array($response->status(), [404, 501], true)) {
            return $this->refuse($step, $this->label($platform).' does not take process steps yet. Mark this step here when it is done.');
        }

        if (in_array($response->status(), [401, 403], true)) {
            Log::error('A platform refused InfoDot\'s token for a process step.', ['platform' => $platform, 'status' => $response->status()]);
        }

        return $this->retry($step, 'HTTP '.$response->status());
    }

    /**
     * Ask each platform about the records still open, one business at a time. A missed update is caught within a minute.
     * Returns how many steps changed.
     */
    public function reconcile(int $limit = 200): int
    {
        $changed = 0;

        foreach ((array) config('connect.work_platforms', []) as $platform) {
            if (! $this->isOn($platform)) {
                continue;
            }

            $url = EcosystemHandoff::apiUrlFor($platform, '/api/connect/v1/work/status');

            if ($url === null) {
                continue;
            }

            $steps = ProcessRunStep::where('platform', $platform)->whereIn('platform_status', [self::OPEN, self::STARTED])
                ->whereNotNull('uuid')
                ->whereHas('run', fn ($q) => $q->where('status', ProcessRun::OPEN))
                ->where(fn ($q) => $q->whereNull('platform_synced_at')->orWhere('platform_synced_at', '<', now()->subSeconds(50)))
                ->with('run.process.team')->orderBy('platform_synced_at')->limit($limit)->get();

            foreach ($steps->groupBy(fn (ProcessRunStep $s) => (string) $s->run->process->team->uuid) as $companyUuid => $group) {
                try {
                    $response = Http::withToken($this->tokens->service('infodot', $platform, ['work.read']))
                        ->acceptJson()->asJson()->timeout(5)
                        ->post($url, ['company' => $companyUuid, 'sources' => $group->map(fn ($s) => $this->source($s))->values()->all()]);
                } catch (ConnectionException) {
                    break;
                }

                if (! $response->successful()) {
                    Log::warning('A platform did not answer a work status check.', ['platform' => $platform, 'status' => $response->status()]);

                    break;
                }

                $work = (array) $response->json('work', []);

                foreach ($group as $step) {
                    $receipt = $work[$this->source($step)] ?? null;

                    if (is_array($receipt)) {
                        $changed += (int) $this->apply($step, $platform, $receipt);
                    } else {
                        // The platform has no record for it any more: treat it as removed there.
                        $changed += (int) $this->apply($step, $platform, ['status' => self::CANCELLED]);
                    }
                }
            }
        }

        return $changed;
    }

    /**
     * What the platform says about a step's record, from its answer to the send, its update or the status check. Returns
     * true when the step's status changed.
     *
     * @param  array<string, mixed>  $receipt
     */
    public function apply(ProcessRunStep $step, string $platform, array $receipt): bool
    {
        $status = $receipt['status'] ?? null;

        if (! is_string($status) || ! in_array($status, self::REPORTED, true) || $step->platform !== $platform) {
            return false;
        }

        return DB::transaction(function () use ($step, $platform, $receipt, $status) {
            $step = ProcessRunStep::whereKey($step->id)->lockForUpdate()->with('run.process.team')->firstOrFail();
            $before = $step->platform_status;

            if (in_array($before, [self::REFUSED, self::UNREACHABLE, self::SKIPPED], true)) {
                return false;
            }

            $url = $receipt['url'] ?? null;
            $step->forceFill([
                'platform_status' => $status,
                'platform_ref' => is_string($receipt['ref'] ?? null) && $receipt['ref'] !== '' ? mb_substr($receipt['ref'], 0, 64) : $step->platform_ref,
                'platform_url' => is_string($url) && strlen($url) <= 500 && preg_match('#^https?://#i', $url) ? $url : $step->platform_url,
                'platform_note' => $status === self::CANCELLED ? 'The record was removed in '.$this->label($platform).'. Mark this step here when it is done.' : null,
                'platform_tries' => 0,
                'platform_synced_at' => now(),
            ])->save();

            $service = app(ProcessService::class);
            $team = $step->run->process->team;

            if ($status === self::DONE && ! $step->isDone()) {
                $service->tick($step, $this->member($team, $receipt['done_by'] ?? null), null, $platform);
            } elseif (in_array($status, [self::OPEN, self::STARTED], true) && $before === self::DONE && $step->isDone()) {
                $service->reopen($step, null, $platform);
            }

            return $before !== $status;
        });
    }

    /** The step's work order, in the contract's words. @return array<string, mixed> */
    private function order(ProcessRunStep $step, Team $team): array
    {
        $run = $step->run;
        $instructions = trim(implode("\n\n", array_filter([$step->instructions])));

        return array_filter([
            'source' => $this->source($step),
            'title' => Str::limit($step->title, 255, ''),
            'instructions' => $instructions !== '' ? Str::limit($instructions, 5000, '') : null,
            'assignee' => $step->assignee?->uuid ? (string) $step->assignee->uuid : null,
            'due_on' => $step->due_on?->format('Y-m-d'),
            'checklist' => $step->needs !== null ? ['Have ready: '.Str::limit($step->needs, 240, '')] : [],
            'link' => route('business.processes.run', [$team, $run]).'#step-'.$step->position,
            'context' => $this->context($run, $step),
            'kind' => $step->platform_kind,
        ], fn ($value) => $value !== null && $value !== []);
    }

    /** Where the work comes from, in words. With joined departments on, a process placed in a department says which one. */
    private function context(ProcessRun $run, ProcessRunStep $step): string
    {
        $department = $this->joined->available() ? (Departments::all()[(string) $run->process->department]['name'] ?? null) : null;
        $where = ' (step '.$step->position.')'.($department !== null ? ', '.$department : '');

        return Str::limit($run->process->name, 255 - mb_strlen($where), '').$where;
    }

    private function refusal(string $platform, string $reason, ?string $kind = null): string
    {
        $name = $this->label($platform);
        $record = self::record($kind);

        return match ($reason) {
            'not_allowed' => "{$name} did not make the record: the person who started this run is not allowed to add work there. Mark this step here when it is done.",
            'company_not_here' => "This business is not set up in {$name} yet, so no record was made. Mark this step here when it is done.",
            'assignee_not_in_company' => "The person this step is given to is not in this business in {$name}, so no record was made. Mark this step here when it is done.",
            'assignee_needed' => "{$name} needs this step given to ".self::who($kind).", so {$record} was not started. Mark this step here when it is done.",
            'assignee_not_allowed' => "The person this step is given to may not make {$record} in {$name}, so nothing was made. Give the step to someone who can next time, and mark this step here when it is done.",
            'not_on_record' => "The person this step is given to has no current employee record in {$name}, so no checklist was started. Add them there first next time, and mark this step here when it is done.",
            'kind_unknown' => "{$name} could not tell what to make for this step, so nothing was made. Mark this step here when it is done.",
            default => "{$name} did not make the record. Mark this step here when it is done.",
        };
    }

    private function refuse(ProcessRunStep $step, string $note): bool
    {
        $step->forceFill(['platform_status' => self::REFUSED, 'platform_note' => Str::limit($note, 255, ''), 'platform_synced_at' => now()])->save();

        return false;
    }

    private function retry(ProcessRunStep $step, string $error): bool
    {
        $tries = $step->platform_tries + 1;

        if ($tries >= self::MAX_TRIES) {
            Log::warning('A process step could not be sent to its platform and was handed back.', ['platform' => $step->platform, 'step' => $step->id, 'error' => $error]);
            $step->forceFill([
                'platform_status' => self::UNREACHABLE, 'platform_tries' => $tries, 'platform_synced_at' => now(),
                'platform_note' => $this->label($step->platform).' could not be reached, so no record was made. Mark this step here when it is done.',
            ])->save();

            return false;
        }

        $step->forceFill([
            'platform_tries' => $tries, 'platform_synced_at' => now(),
            'platform_note' => $this->label($step->platform).' could not be reached yet. InfoDot tries again every minute.',
        ])->save();

        return false;
    }

    private function member(Team $team, mixed $uuid): ?User
    {
        if (! is_string($uuid) || ! Str::isUuid($uuid)) {
            return null;
        }

        $user = User::where('uuid', $uuid)->first();

        return $user !== null && $user->belongsToTeam($team) ? $user : null;
    }
}
