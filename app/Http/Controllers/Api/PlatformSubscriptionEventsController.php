<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PaymentEventRefusal;
use App\Models\PlatformPaymentConfirmation;
use App\Services\Licensing\LicenceBatchEvents;
use App\Services\Platforms\PaymentConfirmations;
use App\Services\Platforms\PaymentEventRefused;
use App\Support\Knowledge\Signature;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Dot.Finance tells InfoDot that a company's platform subscription was paid, renewed, failed, refunded or cancelled
 * (R-50). Server to server, in the same scheme as the seminar ticket events: HMAC-SHA256 over "{timestamp}.{raw body}"
 * with its own secret, compared in constant time, inside a five minute window, and applied once per event id.
 *
 * This is the only thing that makes a platform paid. While the secret is unset every request is refused; there is no
 * switch that accepts an unsigned or simulated event. The three refusals say as little as possible: 401 for anything
 * about the signature, 400 for a body that is not an event, 422 for an event that names something unknown, with no
 * hint of which part.
 */
class PlatformSubscriptionEventsController extends Controller
{
    public function __invoke(Request $request, PaymentConfirmations $confirmations, LicenceBatchEvents $licences): JsonResponse
    {
        $secret = (string) config('platform_subscriptions.confirmation_secret');

        if (! Signature::valid($secret, $request->header(Signature::TIMESTAMP_HEADER), $request->header(Signature::SIGNATURE_HEADER), $request->getContent(), (int) config('platform_subscriptions.signature_window', 300))) {
            return response()->json(['error' => 'invalid_request'], 401);
        }

        $body = json_decode($request->getContent(), true);

        // R-53: the same signed channel carries confirmations for paid user licences (`kind: licence_batch`). An event with any other `kind`
        // is refused; an event with no `kind` is a platform subscription event, exactly as before.
        if (is_array($body) && array_key_exists('kind', $body)) {
            return $this->licenceEvent($body, $licences);
        }

        if (! is_array($body) || ! $this->wellFormed($body)) {
            PaymentEventRefusal::note(is_array($body) ? self::text($body['event_id'] ?? null) : null, 'platform', is_array($body) ? self::text($body['event'] ?? null) : null, 'The event was not in the agreed shape.');

            return response()->json(['error' => 'bad_request'], 400);
        }

        try {
            return response()->json(['status' => $confirmations->apply($body)]);
        } catch (PaymentEventRefused $e) {
            // Why it was refused is for the operator, never for the caller.
            Log::warning('A signed platform subscription event was refused.', ['event_id' => $body['event_id'], 'event' => $body['event'], 'why' => $e->getMessage()]);
            PaymentEventRefusal::note((string) $body['event_id'], 'platform', (string) $body['event'], $e->getMessage());

            return response()->json(['error' => 'unprocessable'], 422);
        }
    }

    /** @param  array<mixed>  $body */
    private function licenceEvent(array $body, LicenceBatchEvents $licences): JsonResponse
    {
        if ($body['kind'] !== 'licence_batch' || ! $this->wellFormedLicence($body)) {
            PaymentEventRefusal::note(self::text($body['event_id'] ?? null), 'licence', self::text($body['type'] ?? null), 'The event was not in the agreed shape.');

            return response()->json(['error' => 'bad_request'], 400);
        }

        try {
            return response()->json(['status' => $licences->apply($body)]);
        } catch (PaymentEventRefused $e) {
            Log::warning('A signed licence event was refused.', ['event_id' => $body['event_id'], 'type' => $body['type'], 'why' => $e->getMessage()]);
            PaymentEventRefusal::note((string) $body['event_id'], 'licence', (string) $body['type'], $e->getMessage());

            return response()->json(['error' => 'unprocessable'], 422);
        }
    }

    /**
     * The R-53 contract: event_id, type, batch_uuid, team_uuid, quantity, interval, paystack_reference always; period_start, period_end,
     * amount_minor and currency on the two events that say money was received; occurred_at when Finance has it.
     *
     * @param  array<mixed>  $body
     */
    private function wellFormedLicence(array $body): bool
    {
        $type = $body['type'] ?? null;

        if (! is_string($type) || ! in_array($type, PlatformPaymentConfirmation::EVENTS, true)) {
            return false;
        }

        $received = in_array($type, [PlatformPaymentConfirmation::PAID, PlatformPaymentConfirmation::RENEWED], true);

        return self::eventId($body)
            && self::uuid($body, 'batch_uuid') && self::uuid($body, 'team_uuid') && self::string($body, 'paystack_reference', 120)
            && is_int($body['quantity'] ?? null) && $body['quantity'] >= 1 && $body['quantity'] <= 1000
            && in_array($body['interval'] ?? null, ['month', 'year'], true)
            && self::money($body, $received, $received ? 1 : 0)
            && self::date($body, 'period_start', $received) && self::date($body, 'period_end', $received) && self::date($body, 'occurred_at', false)
            && (! $received || self::periodAhead($body));
    }

    /** @param  array<mixed>  $body */
    private function wellFormed(array $body): bool
    {
        $event = $body['event'] ?? null;

        if (! is_string($event) || ! in_array($event, PlatformPaymentConfirmation::EVENTS, true)) {
            return false;
        }

        $money = in_array($event, [PlatformPaymentConfirmation::PAID, PlatformPaymentConfirmation::RENEWED, PlatformPaymentConfirmation::REFUNDED], true);
        $confirms = $money && $event !== PlatformPaymentConfirmation::REFUNDED;

        return self::eventId($body)
            && self::string($body, 'company_uuid', 36) && self::string($body, 'platform', 40) && self::string($body, 'reference', 120)
            && self::optionalString($body, 'plan', 60) && self::optionalString($body, 'bundle', 60)
            && self::money($body, $money, $confirms ? 1 : 0)
            && self::date($body, 'occurred_at', true) && self::date($body, 'period_end', $confirms) && self::date($body, 'grace_until', false)
            && (! $confirms || CarbonImmutable::parse($body['period_end'])->isFuture());
    }

    /**
     * The event's own id: up to 100 characters of letters, digits and . _ : -
     *
     * @param  array<mixed>  $body
     */
    private static function eventId(array $body): bool
    {
        return self::string($body, 'event_id', 100) && preg_match('/\A[A-Za-z0-9._:-]+\z/', $body['event_id']) === 1;
    }

    /** @param  array<mixed>  $body */
    private static function string(array $body, string $field, int $max): bool
    {
        return is_string($body[$field] ?? null) && $body[$field] !== '' && strlen($body[$field]) <= $max;
    }

    /**
     * Left out, or a string as string() requires.
     *
     * @param  array<mixed>  $body
     */
    private static function optionalString(array $body, string $field, int $max): bool
    {
        return ! array_key_exists($field, $body) || (is_string($body[$field]) && $body[$field] !== '' && strlen($body[$field]) <= $max);
    }

    /** @param  array<mixed>  $body */
    private static function uuid(array $body, string $field): bool
    {
        return is_string($body[$field] ?? null) && preg_match('/\A[0-9a-fA-F-]{36}\z/', $body[$field]) === 1;
    }

    /**
     * The amount in minor units and its currency: an amount must be there when the event moves money, is a whole number
     * of at least $min, and comes with a three-letter currency; a currency without an amount is allowed.
     *
     * @param  array<mixed>  $body
     */
    private static function money(array $body, bool $required, int $min): bool
    {
        $amount = $body['amount_minor'] ?? null;

        return ($amount === null ? ! $required : is_int($amount) && $amount >= $min)
            && (array_key_exists('currency', $body) ? is_string($body['currency']) && preg_match('/\A[A-Z]{3}\z/', $body['currency']) === 1 : $amount === null);
    }

    /**
     * An ISO 8601 date and time before the year 2200, or left out when it is not required.
     *
     * @param  array<mixed>  $body
     */
    private static function date(array $body, string $field, bool $required): bool
    {
        if (! array_key_exists($field, $body)) {
            return ! $required;
        }

        try {
            return is_string($body[$field]) && preg_match('/\A\d{4}-\d{2}-\d{2}T/', $body[$field]) === 1 && CarbonImmutable::parse($body[$field])->year < 2200;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * A paid licence period still running, and ending after it starts.
     *
     * @param  array<mixed>  $body
     */
    private static function periodAhead(array $body): bool
    {
        $end = CarbonImmutable::parse($body['period_end']);

        return $end->isFuture() && $end->gt(CarbonImmutable::parse($body['period_start']));
    }

    /** A short plain value from an untrusted body, or null. */
    private static function text(mixed $value): ?string
    {
        return is_string($value) || is_int($value) ? mb_substr((string) $value, 0, 100) : null;
    }
}
