<?php

namespace App\Services\Connect;

use App\Models\Team;
use App\Models\User;
use App\Services\Demo\DemoRegistry;
use App\Services\Platforms\PlatformAccess;
use App\Support\EcosystemHandoff;
use App\Support\Platforms;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Durable delivery of identity and business events to the platforms (R-81), in the shape of the entitlement outbox
 * (App\Services\Platforms\EntitlementOutbox): a row per platform is written in the same transaction as the change
 * and sent afterwards, so an unreachable platform loses nothing and never delays the screen that caused the change.
 *
 * One envelope for every event: id, type, version, sequence, company_uuid, person_uuid, occurred_at, data. People
 * and companies are named by uuid, never by email. `id` is the same for every platform, so a receiver stores it and
 * ignores a repeat; `sequence` only grows, so a receiver ignores an older event about the same record.
 *
 * Delivery is a POST to {platform}/api/connect/v1/events carrying a Connect service token (InfoDot as the caller,
 * the platform as the receiver, scope `events.deliver`), which the platform checks offline with InfoDot's public
 * keys. No secret is shared for it.
 *
 * Who is told: the platforms named in CONNECT_EVENT_PLATFORMS (none by default; a platform is added when it can
 * receive), and for an event about a company only those the company holds. Failure handling and ordering are the
 * entitlement outbox's: growing delays (30 s to 6 h, 25 attempts), 401/403 retried slowly and logged as errors,
 * three 404s recorded as delivered-not-implemented, other 4xx parked; an event waits while an earlier one for the
 * same platform and company (or person) is still undelivered.
 */
class EventOutbox
{
    public const MEMBER_ADDED = 'member.added';

    public const MEMBER_REMOVED = 'member.removed';

    public const MEMBER_ROLE_CHANGED = 'member.role_changed';

    public const COMPANY_CREATED = 'company.created';

    public const COMPANY_UPDATED = 'company.updated';

    public const COMPANY_CLOSED = 'company.closed';

    public const ACTIVE_BUSINESS_CHANGED = 'person.active_business_changed';

    public const SCOPE = 'events.deliver';

    public const NOT_IMPLEMENTED = 'not implemented by the platform (HTTP 404)';

    private const DELAYS = [30, 120, 600, 1800, 3600];

    private const MAX_ATTEMPTS = 25;

    private const NOT_IMPLEMENTED_AFTER = 3;

    public function __construct(private TokenIssuer $tokens, private PlatformAccess $access) {}

    /**
     * Record one event for every platform that should hear it. Returns the event id, or null when nobody is told
     * (Connect is off, the company is a personal workspace or a demonstration, or no platform subscribes).
     *
     * @param  array<string, mixed>  $data
     * @param  bool  $toAll  tell every subscribed platform, whatever the company holds (a closed company no longer holds anything)
     */
    public function record(string $type, ?Team $company, ?User $person, array $data = [], bool $toAll = false): ?string
    {
        if (! (bool) config('connect.enabled')) {
            return null;
        }

        if ($company !== null && ($company->personal_team || blank($company->uuid) || app(DemoRegistry::class)->isDemoTeam($company))) {
            return null;
        }

        $orderKey = (string) ($company !== null ? $company->uuid : ($person !== null ? $person->uuid : ''));

        if ($orderKey === '') {
            return null;
        }

        $platforms = array_values(array_filter(
            $this->subscribers(),
            fn (string $key) => $toAll || $company === null || $this->access->companyHolds($company, $key)
        ));

        if ($platforms === []) {
            return null;
        }

        $envelope = [
            'id' => (string) Str::uuid(),
            'type' => $type,
            'version' => (int) config('connect.version', 1),
            'sequence' => (int) now()->getPreciseTimestamp(6),
            'company_uuid' => $company === null ? null : (string) $company->uuid,
            'person_uuid' => $person === null ? null : (string) $person->uuid,
            'occurred_at' => now()->toIso8601String(),
            'data' => (object) $data,
        ];

        $payload = (string) json_encode($envelope, JSON_UNESCAPED_SLASHES);

        DB::table('connect_outbox')->insert(array_map(fn (string $key) => [
            'event_id' => $envelope['id'],
            'platform_key' => $key,
            'type' => $type,
            'order_key' => $orderKey,
            'payload' => $payload,
            'next_attempt_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $platforms));

        return $envelope['id'];
    }

    /**
     * The platforms that receive events: named in the setting, live, on the central sign-in, with a trusted address.
     *
     * @return list<string>
     */
    public function subscribers(): array
    {
        return array_values(array_filter(array_unique((array) config('connect.event_platforms', [])), function ($key) {
            $entry = is_string($key) ? config('ecosystem.platforms.'.$key) : null;

            return is_array($entry) && $key !== 'infodot' && ! Platforms::isInternal($key, $entry)
                && ($entry['sso'] ?? true) !== false
                && EcosystemHandoff::apiUrlFor($key, '/api/connect/v1/events') !== null;
        }));
    }

    /** Sends what is due. Returns how many were delivered. Stops early when platforms are unreachable. */
    public function flush(int $limit = 50): int
    {
        // While Connect is off nothing goes out. Queued events are held, not dropped, and go once it is on again.
        if (! (bool) config('connect.enabled')) {
            return 0;
        }

        $listed = array_values(array_filter((array) config('connect.event_platforms', []), 'is_string'));
        $sent = 0;
        $unreachable = 0;

        $due = DB::table('connect_outbox')->whereNull('sent_at')->whereNull('failed_at')->where('next_attempt_at', '<=', now())
            ->orderBy('id')->limit($limit)->get();

        foreach ($due as $row) {
            // A platform taken off the list is not sent to; its events wait in case it is listed again.
            if (! in_array($row->platform_key, $listed, true)) {
                continue;
            }

            if ($this->waitsForEarlierEvent($row)) {
                continue;
            }

            if (! $this->claim($row)) {
                continue;
            }

            $url = EcosystemHandoff::apiUrlFor((string) $row->platform_key, '/api/connect/v1/events');

            if ($url === null) {
                $this->retryLater($row, 'no trusted address for this platform', 3600);

                continue;
            }

            try {
                $response = Http::withToken($this->tokens->service('infodot', (string) $row->platform_key, [self::SCOPE]))
                    ->acceptJson()->timeout(4)->withBody((string) $row->payload, 'application/json')->post($url);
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

    /** Put an undelivered event back at the front of the queue. A delivered event is left alone. */
    public function retry(int $id): bool
    {
        return DB::table('connect_outbox')->where('id', $id)->whereNull('sent_at')
            ->update(['failed_at' => null, 'attempts' => 0, 'next_attempt_at' => now(), 'updated_at' => now()]) === 1;
    }

    /**
     * Claims the row before sending: overlapping flushes must not both send it, and a process that dies mid-send gives the
     * row back after five minutes (at least once; the receiver ignores a repeated id).
     */
    private function claim(object $row): bool
    {
        return DB::table('connect_outbox')->where('id', $row->id)->whereNull('sent_at')->whereNull('failed_at')->where('next_attempt_at', '<=', now())
            ->update(['next_attempt_at' => now()->addMinutes(5)]) > 0;
    }

    /**
     * Records the platform's answer: delivered (true); a missing receiver tried three times, then written down as not
     * implemented; tried again later on a server error, a conflict or a rate limit; tried again in an hour, loudly, when
     * the token is refused; parked for good on any other refusal.
     */
    private function settle(object $row, Response $response): bool
    {
        if ($response->successful()) {
            DB::table('connect_outbox')->where('id', $row->id)->update(['sent_at' => now(), 'last_error' => null, 'updated_at' => now()]);

            return true;
        }

        if ($response->status() === 404) {
            if ($row->attempts + 1 >= self::NOT_IMPLEMENTED_AFTER) {
                DB::table('connect_outbox')->where('id', $row->id)->update(['attempts' => $row->attempts + 1, 'sent_at' => now(), 'last_error' => self::NOT_IMPLEMENTED, 'updated_at' => now()]);
            } else {
                $this->retryLater($row, 'HTTP 404');
            }
        } elseif ($response->serverError() || in_array($response->status(), [409, 425, 429], true)) {
            $this->retryLater($row, 'HTTP '.$response->status());
        } elseif (in_array($response->status(), [401, 403], true)) {
            Log::error('A platform refused a Connect event: it does not accept our token.', ['platform' => $row->platform_key, 'status' => $response->status()]);
            $this->retryLater($row, 'HTTP '.$response->status().' (the platform refused the token)', 3600);
        } else {
            DB::table('connect_outbox')->where('id', $row->id)->update(['failed_at' => now(), 'last_error' => 'HTTP '.$response->status(), 'updated_at' => now()]);
            Log::warning('A Connect event was refused by its platform and parked.', ['platform' => $row->platform_key, 'type' => $row->type, 'status' => $response->status()]);
        }

        return false;
    }

    /** Try once straight after the response that caused the events, so a platform usually hears within a second. */
    public function flushAfterResponse(): void
    {
        dispatch(fn () => rescue(fn () => app(self::class)->flush()))->afterResponse();
    }

    private function waitsForEarlierEvent(object $row): bool
    {
        return DB::table('connect_outbox')->where('platform_key', $row->platform_key)->where('order_key', $row->order_key)
            ->where('id', '<', $row->id)->whereNull('sent_at')->whereNull('failed_at')->exists();
    }

    private function retryLater(object $row, string $error, ?int $minimumDelay = null): void
    {
        $attempts = $row->attempts + 1;

        if ($attempts >= self::MAX_ATTEMPTS) {
            DB::table('connect_outbox')->where('id', $row->id)->update(['attempts' => $attempts, 'failed_at' => now(), 'last_error' => 'gave up: '.$error, 'updated_at' => now()]);

            return;
        }

        $delay = max($minimumDelay ?? 0, self::DELAYS[$attempts - 1] ?? 21600);

        DB::table('connect_outbox')->where('id', $row->id)->update([
            'attempts' => $attempts, 'next_attempt_at' => now()->addSeconds($delay), 'last_error' => $error, 'updated_at' => now(),
        ]);
    }
}
