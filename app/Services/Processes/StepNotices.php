<?php

namespace App\Services\Processes;

use App\Models\ProcessRun;
use App\Models\ProcessRunStep;
use App\Models\Team;
use App\Models\User;
use App\Services\Platforms\PlatformAccess;
use App\Support\EcosystemHandoff;
use App\Support\Processes\Rhythm;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Knowledge to execution Phase 3 (Dot.Notify): email reminders for process steps, sent through Dot.Notify's ingest door
 * (POST /api/ingest/events, signed "{timestamp}.{body}" with InfoDot's ingest secret).
 *
 * Three reminders, each asked for once (the row's key is Dot.Notify's idempotency key):
 *  - process.step_assigned: a step was given to someone;
 *  - process.step_due_soon: a step is due tomorrow and is not done;
 *  - process.step_overdue: a step passed its due date and is not done (to the person who has it, else the process
 *    owner, else the business owner).
 *
 * Only for a business that holds Dot.Notify, and never for a step whose work lives on Dot.Tasks (Tasks sends its own
 * reminders for the task). Rows are sent by `processes:sync-work` every minute; a failure is tried again with growing
 * delays, and a refusal is recorded. Dot.Notify sends only the reminders the business switched on there.
 */
class StepNotices
{
    public const ASSIGNED = 'process.step_assigned';

    public const DUE_SOON = 'process.step_due_soon';

    public const OVERDUE = 'process.step_overdue';

    public const PENDING = 'pending';

    public const SENT = 'sent';

    public const REFUSED = 'refused';

    public const FAILED = 'failed';

    public const SKIPPED = 'skipped';

    public const MAX_ATTEMPTS = 10;

    public function __construct(private PlatformAccess $platforms, private StepWork $work) {}

    /** Reminders are switched on here and the business holds Dot.Notify. */
    public function isOn(Team $team): bool
    {
        return (bool) config('connect.process_notices.enabled')
            && (string) config('connect.process_notices.secret', '') !== ''
            && $this->platforms->companyHolds($team, 'notify');
    }

    /** A step was given to someone. */
    public function assigned(ProcessRunStep $step, User $assignee, ?User $by): void
    {
        $step->loadMissing('run.process.team');

        if (! $this->wants($step)) {
            return;
        }

        $this->queue($step, self::ASSIGNED, $assignee, "process-step:{$step->uuid}:assigned:{$assignee->id}", [
            'assigned_by' => $by?->name,
        ]);
    }

    /**
     * The morning scan: steps due tomorrow, and steps past their due date, in open runs, not done. Returns how many
     * reminders were queued.
     */
    public function queueDue(): int
    {
        $queued = 0;
        $tomorrow = Rhythm::today()->addDay();

        ProcessRunStep::whereNull('done_at')->whereNotNull('due_on')->whereDate('due_on', '<=', $tomorrow)
            ->whereHas('run', fn ($q) => $q->where('status', ProcessRun::OPEN))
            ->with(['run.process.team', 'assignee'])
            ->chunkById(200, function ($steps) use (&$queued, $tomorrow) {
                foreach ($steps as $step) {
                    if (! $this->wants($step)) {
                        continue;
                    }

                    if ($step->due_on->isSameDay($tomorrow)) {
                        if ($step->assignee !== null) {
                            $queued += (int) $this->queue($step, self::DUE_SOON, $step->assignee,
                                "process-step:{$step->uuid}:due_soon:{$step->due_on->format('Y-m-d')}:{$step->assignee->id}");
                        }

                        continue;
                    }

                    if ($step->due_on->lt(Rhythm::today())) {
                        $to = $step->assignee ?? $this->owner($step);

                        if ($to !== null) {
                            $queued += (int) $this->queue($step, self::OVERDUE, $to,
                                "process-step:{$step->uuid}:overdue:{$step->due_on->format('Y-m-d')}:{$to->id}",
                                ['assignee_name' => $step->assignee->name ?? 'Nobody yet']);
                        }
                    }
                }
            });

        return $queued;
    }

    /** Send what is waiting. Returns how many Dot.Notify took. */
    public function flush(int $limit = 50): int
    {
        // Owner decision 2026-12-12: nothing goes to Dot.Notify unsigned. Without the shared secret the reminders wait, untouched, and
        // go once it is set.
        if (! (bool) config('connect.process_notices.enabled') || (string) config('connect.process_notices.secret', '') === '') {
            return 0;
        }

        $url = EcosystemHandoff::apiUrlFor('notify', '/api/ingest/events');
        $sent = 0;
        $unreachable = 0;

        $due = DB::table('process_notices')->where('status', self::PENDING)
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('id')->limit($limit)->get();

        foreach ($due as $row) {
            if (! $this->claim($row)) {
                continue;
            }

            $step = ProcessRunStep::with(['run.process.team', 'assignee'])->find($row->step_id);
            $recipient = $row->recipient_id !== null ? User::find($row->recipient_id) : null;

            if (! $this->stillWanted($step, $recipient)) {
                $this->mark($row->id, self::SKIPPED, null);

                continue;
            }

            if ($url === null) {
                $this->retry($row, 'no trusted address for Dot.Notify');

                continue;
            }

            try {
                $response = $this->send($row, $step, $recipient, $url);
            } catch (ConnectionException) {
                $this->retry($row, 'unreachable');

                if (++$unreachable >= 3) {
                    break;
                }

                continue;
            }

            if ($this->settle($row, $response)) {
                $sent++;
            }
        }

        return $sent;
    }

    /** Claims the row, so two overlapping flushes do not both send it (Dot.Notify would still keep one). */
    private function claim(object $row): bool
    {
        return DB::table('process_notices')->where('id', $row->id)->where('status', self::PENDING)
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->update(['next_attempt_at' => now()->addMinutes(5)]) > 0;
    }

    /** False when the step was finished, its run closed, or the person left before the reminder went: nothing to remind. */
    private function stillWanted(?ProcessRunStep $step, ?User $recipient): bool
    {
        return ! ($step === null || $recipient === null || $step->isDone() || ! $step->run->isOpen() || ! $recipient->belongsToTeam($step->run->process->team));
    }

    /** Posts the reminder to Dot.Notify's ingest, signed with the shared secret. */
    private function send(object $row, ProcessRunStep $step, User $recipient, string $url): Response
    {
        $raw = (string) json_encode([
            'platform' => 'infodot',
            'company_uuid' => (string) $step->run->process->team->uuid,
            'event' => $row->event,
            'recipient' => ['email' => $recipient->email, 'user_uuid' => (string) $recipient->uuid],
            'data' => json_decode((string) $row->data, true),
            'idempotency_key' => $row->idempotency_key,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = now()->timestamp;
        $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$raw, (string) config('connect.process_notices.secret'));

        return Http::withHeaders(['X-InfoDot-Timestamp' => (string) $timestamp, 'X-InfoDot-Signature' => $signature])
            ->acceptJson()->timeout(5)->withBody($raw, 'application/json')->post($url);
    }

    /**
     * Records Dot.Notify's answer: taken (true); tried again later when busy or failing; tried again in an hour, loudly,
     * when the signature is refused; refused for good, with its reason, on any other answer.
     */
    private function settle(object $row, Response $response): bool
    {
        if ($response->successful()) {
            $this->mark($row->id, self::SENT, null, ['sent_at' => now()]);

            return true;
        }

        if ($response->status() === 429 || $response->status() === 503 || $response->serverError()) {
            $this->retry($row, 'HTTP '.$response->status());
        } elseif ($response->status() === 401) {
            Log::error('Dot.Notify refused InfoDot\'s ingest signature for a process reminder.');
            $this->retry($row, 'HTTP 401 (signature refused)', 3600);
        } else {
            $this->mark($row->id, self::REFUSED, Str::limit('HTTP '.$response->status().' '.(string) $response->json('error', ''), 255, ''));
        }

        return false;
    }

    /** Reminders for this step go through Dot.Notify: switched on, held, and the work is not on Dot.Tasks. */
    private function wants(ProcessRunStep $step): bool
    {
        if ($step->uuid === null || $this->work->heldElsewhere($step) || $this->work->isSending($step)) {
            return false;
        }

        return $this->isOn($step->run->process->team);
    }

    /** @param  array<string, string|null>  $extra */
    private function queue(ProcessRunStep $step, string $event, User $to, string $key, array $extra = []): bool
    {
        $run = $step->run;
        $team = $run->process->team;

        return DB::table('process_notices')->insertOrIgnore([
            'step_id' => $step->id,
            'event' => $event,
            'recipient_id' => $to->id,
            'idempotency_key' => Str::limit($key, 120, ''),
            'data' => json_encode(array_filter([
                'process_name' => $run->process->name,
                'step_title' => $step->title,
                'run_label' => $run->label ?? 'Run of '.$run->created_at->format('j M Y'),
                'due_date' => $step->due_on?->format('j M Y'),
                'url' => route('business.processes.run', [$team, $run]).'#step-'.$step->position,
                ...$extra,
            ], fn ($value) => $value !== null && $value !== '')),
            'status' => self::PENDING,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    private function owner(ProcessRunStep $step): ?User
    {
        $process = $step->run->process;
        $owner = $process->owner_id !== null ? User::find($process->owner_id) : null;

        return $owner !== null && $owner->belongsToTeam($process->team) ? $owner : User::find($process->team->user_id);
    }

    /** @param  array<string, mixed>  $extra */
    private function mark(int $id, string $status, ?string $error, array $extra = []): void
    {
        DB::table('process_notices')->where('id', $id)->update(['status' => $status, 'last_error' => $error, 'updated_at' => now(), ...$extra]);
    }

    private function retry(object $row, string $error, ?int $minimumDelay = null): void
    {
        $attempts = $row->attempts + 1;

        if ($attempts >= self::MAX_ATTEMPTS) {
            Log::warning('A process reminder could not be delivered to Dot.Notify and was given up.', ['notice' => $row->id, 'error' => $error]);
            DB::table('process_notices')->where('id', $row->id)->update(['status' => self::FAILED, 'attempts' => $attempts, 'last_error' => 'gave up: '.$error, 'updated_at' => now()]);

            return;
        }

        // 1, 2, 4, 8 ... minutes, at most an hour.
        $delay = max($minimumDelay ?? 0, min(3600, 60 * (2 ** ($attempts - 1))));
        DB::table('process_notices')->where('id', $row->id)
            ->update(['attempts' => $attempts, 'next_attempt_at' => now()->addSeconds($delay), 'last_error' => $error, 'updated_at' => now()]);
    }
}
