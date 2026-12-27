<?php

namespace App\Services\Brains;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessVersion;
use App\Models\Solutions;
use App\Models\Steps;
use App\Models\Team;
use App\Services\Connect\TokenIssuer;
use App\Services\Departments\DepartmentAccess;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * What Dot.Brains may read as a business's own knowledge: the procedures it adopted and the solutions it verified, both marked
 * "established" there because the business itself approved them. Nothing in draft, nothing public from other businesses.
 *
 * Changes wait in `brains_outbox` and are sent by connect:flush-events (already in the essential cron), so the screen that made
 * the change never waits for Brains. Only for a company on the Brains pilot list while Brains is switched on; with Brains off,
 * nothing is recorded and nothing is sent. Closing a company asks Brains to erase everything it holds about it.
 */
class BrainsKnowledge
{
    public const SCOPE = 'brain.knowledge';

    private const DELAYS = [30, 120, 600, 1800, 3600, 21600];

    private const MAX_ATTEMPTS = 25;

    public function __construct(private TokenIssuer $tokens, private DepartmentAccess $departments) {}

    public function process(BusinessProcess $process): void
    {
        if (! Brains::enabled()) {
            return;
        }

        $team = Team::find($process->team_id);

        if ($team === null || ! Brains::servesCompany($team)) {
            return;
        }

        $ref = 'process:'.$process->uuid;
        $version = $process->current_version_id ? BusinessProcessVersion::find($process->current_version_id) : null;

        // The whole business can ask Brains, so a private department's procedures are never given to it.
        if ($process->status !== BusinessProcess::APPROVED || $version === null || $this->departments->isPrivate($team, $process->department)) {
            $this->forget((string) $team->uuid, $ref);

            return;
        }

        $this->queue($team->uuid, 'upsert', $ref, [
            'title' => mb_substr('Procedure: '.$version->name, 0, 255),
            'text' => $this->procedureText($version),
            'trust' => 'established',
            'version' => (string) $version->number,
        ]);
    }

    public function solution(Solutions $solution): void
    {
        if (! Brains::enabled()) {
            return;
        }

        $team = $solution->team_id ? Team::find($solution->team_id) : null;

        if ($team === null || ! Brains::servesCompany($team)) {
            return;
        }

        $ref = 'solution:'.$solution->id;

        if (! $solution->exists || $solution->verified_at === null) {
            $this->forget((string) $team->uuid, $ref);

            return;
        }

        $text = trim(implode("\n\n", array_filter([
            strip_tags((string) $solution->solution_description),
            $solution->steps()->orderBy('id')->get(['solution_heading', 'solution_body'])->values()
                ->map(fn ($step, $i) => ($i + 1).'. '.trim($step->solution_heading.(filled($step->solution_body) ? ': '.strip_tags((string) $step->solution_body) : '')))->implode("\n"),
        ])));

        if ($text === '') {
            return;
        }

        $this->queue($team->uuid, 'upsert', $ref, [
            'title' => mb_substr('Solution: '.$solution->solution_title, 0, 255),
            'text' => $text,
            'trust' => 'established',
            'version' => (string) $solution->updated_at?->getTimestamp(),
        ]);
    }

    /**
     * Everything a pilot company has adopted and verified, queued again: for the first switch-on, after a company joins the
     * pilot, or to retry what was parked. Safe to run twice: a waiting change is replaced, and Brains replaces a reference
     * it already holds. Returns how many were queued.
     */
    public function backfill(Team $team): int
    {
        if (! Brains::servesCompany($team)) {
            return 0;
        }

        DB::table('brains_outbox')->where('company_uuid', $team->uuid)->whereNotNull('failed_at')->delete();
        $count = 0;

        foreach (BusinessProcess::where('team_id', $team->id)->where('status', BusinessProcess::APPROVED)->get() as $process) {
            $this->process($process);
            $count++;
        }

        foreach (Solutions::where('team_id', $team->id)->whereNotNull('verified_at')->get() as $solution) {
            $this->solution($solution);
            $count++;
        }

        return $count;
    }

    /** A step of a solution changed on its own. */
    public function solutionStep(Steps $step): void
    {
        if (! Brains::enabled()) {
            return;
        }

        $solution = Solutions::find($step->solution_id);

        if ($solution !== null && $solution->team_id !== null && $solution->verified_at !== null) {
            $this->solution($solution);
        }
    }

    /** A closed company: Brains forgets everything about it except its audit ledger. */
    public function erase(Team $team): void
    {
        if (! Brains::enabled() || $team->personal_team || blank($team->uuid)) {
            return;
        }

        DB::table('brains_outbox')->where('company_uuid', $team->uuid)->whereNull('sent_at')->delete();
        $this->queue((string) $team->uuid, 'erase', 'business:'.$team->uuid);
    }

    /**
     * Sends what is due. Returns how many went through. Stops early when Brains cannot be reached or the time budget is spent:
     * embedding a long procedure on a CPU server can take seconds, and this runs in the same minute as the identity events.
     */
    public function flush(int $limit = 10, int $budgetSeconds = 20): int
    {
        if (! Brains::enabled()) {
            return 0;
        }

        $sent = 0;
        $stopAt = microtime(true) + $budgetSeconds;
        $due = DB::table('brains_outbox')->whereNull('sent_at')->whereNull('failed_at')->where('next_attempt_at', '<=', now())->orderBy('id')->limit($limit)->get();

        foreach ($due as $row) {
            if (microtime(true) >= $stopAt) {
                break;
            }

            $claimed = DB::table('brains_outbox')->where('id', $row->id)->whereNull('sent_at')->where('next_attempt_at', '<=', now())
                ->update(['next_attempt_at' => now()->addMinutes(5)]);

            if ($claimed === 0) {
                continue;
            }

            [$path, $body] = match ($row->op) {
                'upsert' => ['/v1/knowledge/upsert', ['company_uuid' => $row->company_uuid, 'ref' => $row->ref] + (array) json_decode((string) $row->payload, true)],
                'remove' => ['/v1/knowledge/remove', ['company_uuid' => $row->company_uuid, 'ref' => $row->ref]],
                default => ['/v1/businesses/'.$row->company_uuid.'/erase', []],
            };

            try {
                $response = Http::withToken($this->tokens->service('infodot', Brains::KEY, [self::SCOPE]))
                    ->acceptJson()->timeout(20)->post(Brains::url().$path, $body);
            } catch (ConnectionException) {
                $this->retryLater($row, 'unreachable');

                break;
            }

            if ($response->successful()) {
                DB::table('brains_outbox')->where('id', $row->id)->update(['sent_at' => now(), 'last_error' => null, 'updated_at' => now()]);
                $sent++;
            } elseif ($response->serverError() || $response->status() === 429) {
                $this->retryLater($row, 'HTTP '.$response->status());
            } elseif (in_array($response->status(), [401, 403], true)) {
                // Most likely a setting at switch-on (Brains does not trust InfoDot's keys or scope yet): keep it and try hourly.
                Log::error('Dot.Brains refused InfoDot\'s token for a knowledge change.', ['status' => $response->status()]);
                $this->retryLater($row, 'HTTP '.$response->status().' (Brains refused the token)', 3600);
            } else {
                DB::table('brains_outbox')->where('id', $row->id)->update(['failed_at' => now(), 'attempts' => $row->attempts + 1, 'last_error' => 'HTTP '.$response->status(), 'updated_at' => now()]);
                Log::warning('Dot.Brains refused a knowledge change; it is parked.', ['op' => $row->op, 'status' => $response->status()]);
            }
        }

        return $sent;
    }

    /** Asks Brains to drop a reference, only if it was ever sent or is waiting to be: a draft never reached it. */
    private function forget(string $companyUuid, string $ref): void
    {
        $known = DB::table('brains_outbox')->where('company_uuid', $companyUuid)->where('ref', $ref)->where('op', 'upsert')->exists();

        if ($known) {
            $this->queue($companyUuid, 'remove', $ref);
        }
    }

    /** @param  array<string, string>|null  $payload */
    private function queue(string $companyUuid, string $op, string $ref, ?array $payload = null): void
    {
        $values = ['op' => $op, 'payload' => $payload === null ? null : json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'attempts' => 0, 'next_attempt_at' => now(), 'failed_at' => null, 'last_error' => null, 'updated_at' => now()];

        $waiting = DB::table('brains_outbox')->where('company_uuid', $companyUuid)->where('ref', $ref)->whereNull('sent_at')->value('id');

        if ($waiting !== null) {
            DB::table('brains_outbox')->where('id', $waiting)->update($values);

            return;
        }

        DB::table('brains_outbox')->insert($values + ['company_uuid' => $companyUuid, 'ref' => $ref, 'created_at' => now()]);
    }

    private function retryLater(object $row, string $error, ?int $delay = null): void
    {
        $attempts = $row->attempts + 1;
        $failed = $attempts >= self::MAX_ATTEMPTS;
        DB::table('brains_outbox')->where('id', $row->id)->update([
            'attempts' => $attempts, 'last_error' => $error, 'updated_at' => now(),
            'next_attempt_at' => now()->addSeconds($delay ?? self::DELAYS[min($attempts - 1, count(self::DELAYS) - 1)]),
            'failed_at' => $failed ? now() : null,
        ]);
    }

    private function procedureText(BusinessProcessVersion $version): string
    {
        $parts = [];
        foreach (['Purpose' => $version->purpose, 'Starts when' => $version->trigger, 'Expected outcome' => $version->expected_outcome, 'Done when' => $version->completion_criteria, 'Common mistakes' => $version->common_mistakes] as $label => $value) {
            if (filled($value)) {
                $parts[] = $label.': '.trim((string) $value);
            }
        }

        $steps = [];
        foreach ($version->stepsForLevel() as $i => $step) {
            $steps[] = ($i + 1).'. '.$step['title'].(filled($step['instructions'] ?? null) ? ': '.trim((string) $step['instructions']) : '').(filled($step['role'] ?? null) ? ' (by '.$step['role'].')' : '');
        }

        if ($steps !== []) {
            $parts[] = "Steps:\n".implode("\n", $steps);
        }

        return mb_substr(implode("\n\n", $parts) ?: (string) $version->name, 0, 200000);
    }
}
