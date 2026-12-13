<?php

namespace App\Services\Points;

use App\Services\Demo\DemoRegistry;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Durable delivery of contribution events to the points ledger.
 *
 * A row is written when the event happens and sent later, so an outage of the ledger or of the queue loses nothing.
 * Failure handling: connection errors, 5xx and 429 are retried with growing delays (30 s, 2 min, 10 min, 30 min,
 * 1 h, then every 6 h, 25 attempts at most); 401/403 mean the shared secret is wrong, an operator problem, and are
 * retried slowly and logged as errors; 409 and 425 ("too early": the ledger has not seen what the event builds on yet)
 * are retried like an outage; any other 4xx is a bad event and is parked as failed, never retried.
 *
 * Order per contribution: an event waits while an earlier event about the same contribution is still undelivered, so an
 * approval or a reversal can never overtake the publication it refers to.
 */
class RewardOutbox
{
    private const DELAYS = [30, 120, 600, 1800, 3600];

    private const MAX_ATTEMPTS = 25;

    public function __construct(private readonly PointsClient $client) {}

    /** @param array<string, mixed> $envelope */
    public function enqueue(array $envelope): void
    {
        // A demonstration account (R-49) earns nothing: Dot Points can be redeemed, and nothing is paid out for fictional work.
        if (app(DemoRegistry::class)->isDemoUserUuid($envelope['user_uuid'] ?? null)) {
            return;
        }

        DB::table('reward_outbox')->insertOrIgnore([
            'event_id' => $envelope['event_id'],
            'type' => $envelope['type'],
            'payload' => json_encode($envelope, JSON_UNESCAPED_SLASHES),
            'contribution_ref' => is_string($envelope['contribution_ref'] ?? null) ? mb_substr($envelope['contribution_ref'], 0, 191) : null,
            'next_attempt_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Sends what is due. Returns how many were delivered. Stops early when the service is unreachable. */
    public function flush(int $limit = 50): int
    {
        if (! $this->client->enabled()) {
            return 0;
        }

        $sent = 0;
        $unreachable = 0;

        $due = DB::table('reward_outbox')->whereNull('sent_at')->whereNull('failed_at')->where('next_attempt_at', '<=', now())
            ->orderBy('id')->limit($limit)->get();

        foreach ($due as $row) {
            if ($this->waitsForEarlierEvent($row)) {
                continue;
            }

            if (! $this->claim($row)) {
                continue;
            }

            try {
                $response = $this->client->send(json_decode($row->payload, true));
            } catch (ConnectionException $e) {
                $this->retryLater($row, 'unreachable');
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

    /**
     * Claims the row before sending. The scheduler and the after-response flushes can overlap; without a claim two of
     * them could send the same event (the ledger de-duplicates by event id, but a duplicate should not be sent at all).
     * A claim lasts five minutes: if this process dies mid-send the row comes back, which is the at-least-once guarantee.
     */
    private function claim(object $row): bool
    {
        return DB::table('reward_outbox')->where('id', $row->id)->whereNull('sent_at')->whereNull('failed_at')->where('next_attempt_at', '<=', now())
            ->update(['next_attempt_at' => now()->addMinutes(5)]) > 0;
    }

    /**
     * Records the ledger's answer: delivered (true); tried again later on a server error, a conflict or a rate limit;
     * tried again in an hour, loudly, when the signature is refused; parked for good on any other refusal.
     */
    private function settle(object $row, Response $response): bool
    {
        if ($response->successful()) {
            DB::table('reward_outbox')->where('id', $row->id)->update(['sent_at' => now(), 'last_error' => null, 'updated_at' => now()]);

            return true;
        }

        if ($response->serverError() || in_array($response->status(), [409, 425, 429], true)) {
            $this->retryLater($row, 'HTTP '.$response->status());
        } elseif (in_array($response->status(), [401, 403], true)) {
            Log::error('Points ledger refused our signature: the shared secret is wrong or missing on one side.', ['status' => $response->status()]);
            $this->retryLater($row, 'HTTP '.$response->status().' (check the shared secret)', 3600);
        } else {
            DB::table('reward_outbox')->where('id', $row->id)->update(['failed_at' => now(), 'last_error' => 'HTTP '.$response->status(), 'updated_at' => now()]);
            Log::warning('A contribution event was refused by the points ledger and parked.', ['status' => $response->status(), 'type' => $row->type]);
        }

        return false;
    }

    /** True while an earlier event about the same contribution has neither been delivered nor been parked. */
    private function waitsForEarlierEvent(object $row): bool
    {
        $ref = $row->contribution_ref ?? json_decode($row->payload, true)['contribution_ref'] ?? null;

        if (! is_string($ref)) {
            return false;
        }

        return DB::table('reward_outbox')->where('contribution_ref', mb_substr($ref, 0, 191))->where('id', '<', $row->id)->whereNull('sent_at')->whereNull('failed_at')->exists();
    }

    private function retryLater(object $row, string $error, ?int $minimumDelay = null): void
    {
        $attempts = $row->attempts + 1;

        if ($attempts >= self::MAX_ATTEMPTS) {
            DB::table('reward_outbox')->where('id', $row->id)->update(['attempts' => $attempts, 'failed_at' => now(), 'last_error' => 'gave up: '.$error, 'updated_at' => now()]);

            return;
        }

        $delay = max($minimumDelay ?? 0, self::DELAYS[$attempts - 1] ?? 21600);

        DB::table('reward_outbox')->where('id', $row->id)->update([
            'attempts' => $attempts, 'next_attempt_at' => now()->addSeconds($delay), 'last_error' => $error, 'updated_at' => now(),
        ]);
    }
}
