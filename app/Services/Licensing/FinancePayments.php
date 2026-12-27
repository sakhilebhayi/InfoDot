<?php

namespace App\Services\Licensing;

use App\Models\Team;
use App\Support\Knowledge\Signature;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Commercial readiness C4: a company's licence payments and their invoices, read from Dot.Finance (GET /api/licences/payments/{uuid},
 * signed with this platform's secret over the path, like the entitlement read). For the billing page only: nothing here changes a seat.
 *
 * The answer says which of three things happened, so the page never shows an empty list as "no payments" when Finance simply did not
 * answer: `not_connected` (Finance is not configured here), `unavailable` (no readable answer just now), or `ok` with the payments.
 */
class FinancePayments
{
    public function __construct(private FinanceEntitlements $entitlements) {}

    /**
     * @return array{state: 'ok'|'not_connected'|'unavailable', payments: list<array{paid_at: string, kind: string, amount_minor: int, refunded_minor: int, currency: string, status: string, period_start: ?string, period_end: ?string, quantity: ?int, interval: ?string, invoice: ?array{number: string, status: string}}>}
     */
    public function for(Team $team): array
    {
        if (! $this->entitlements->configured() || $team->personal_team || blank($team->uuid)) {
            return ['state' => 'not_connected', 'payments' => []];
        }

        $key = 'licence:finance:payments:'.$team->uuid;
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return ['state' => 'ok', 'payments' => $cached];
        }
        if (Cache::has($key.':failed')) {
            return ['state' => 'unavailable', 'payments' => []];
        }

        $payments = $this->fetch((string) $team->uuid);

        if ($payments === null) {
            Cache::put($key.':failed', true, (int) config('licensing.finance.failure_backoff_seconds', 30));

            return ['state' => 'unavailable', 'payments' => []];
        }

        Cache::put($key, $payments, (int) config('licensing.finance.cache_seconds', 300));

        return ['state' => 'ok', 'payments' => $payments];
    }

    /** @return list<array<string, mixed>>|null */
    private function fetch(string $uuid): ?array
    {
        $base = rtrim((string) config('licensing.finance.url'), '/');
        $path = '/api/licences/payments/'.$uuid;

        try {
            $response = Http::acceptJson()
                ->timeout((int) config('licensing.finance.timeout_seconds', 3))
                ->withHeaders(['X-InfoDot-Platform' => (string) config('licensing.finance.platform', 'infodot')]
                    + Signature::readHeaders((string) config('licensing.finance.secret'), 'GET', $path))
                ->get($base.$path);
        } catch (Throwable $e) {
            Log::warning('Finance licence payments unreachable.', ['reason' => class_basename($e)]);

            return null;
        }

        $rows = $response->successful() ? $response->json('payments') : null;

        if (! is_array($rows) || $response->json('team_uuid') !== strtolower($uuid)) {
            return null;
        }

        return array_values(array_filter(array_map(fn ($r) => $this->row($r), $rows)));
    }

    /**
     * One payment as the page shows it, or null when it cannot be read. Only these fields are kept.
     *
     * @return array<string, mixed>|null
     */
    private function row(mixed $r): ?array
    {
        if (! is_array($r) || ! is_string($r['paid_at'] ?? null) || ! is_int($r['amount_minor'] ?? null) || ! is_string($r['currency'] ?? null)) {
            return null;
        }
        $invoice = $r['invoice'] ?? null;

        return [
            'paid_at' => $r['paid_at'],
            'kind' => (string) ($r['kind'] ?? ''),
            'amount_minor' => $r['amount_minor'],
            'refunded_minor' => is_int($r['refunded_minor'] ?? null) ? $r['refunded_minor'] : 0,
            'currency' => strtoupper(substr($r['currency'], 0, 3)),
            'status' => (string) ($r['status'] ?? ''),
            'period_start' => is_string($r['period_start'] ?? null) ? $r['period_start'] : null,
            'period_end' => is_string($r['period_end'] ?? null) ? $r['period_end'] : null,
            'quantity' => is_int($r['quantity'] ?? null) ? $r['quantity'] : null,
            'interval' => is_string($r['interval'] ?? null) ? $r['interval'] : null,
            'invoice' => is_array($invoice) && is_string($invoice['number'] ?? null) ? ['number' => $invoice['number'], 'status' => (string) ($invoice['status'] ?? '')] : null,
        ];
    }
}
