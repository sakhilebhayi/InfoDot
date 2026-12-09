<?php

namespace App\Services\Gigs;

use App\Services\Commercial\CommercialMode;
use App\Support\Knowledge\Signature;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * InfoDot's side of held gig payments (R-76 P1). Dot.Finance owns Paystack: it takes the business's payment into the platform balance, holds it,
 * pays the earner by transfer when the work is accepted and refunds the business when a gig ends without work. Every call is signed (the shared
 * scheme in App\Support\Knowledge\Signature) and every refusal is a GigRefused with a sentence that says nothing was charged or moved.
 * Nothing here ever logs a request body: the recipient call carries a bank account number.
 *
 * Contract: docs/programme/R76_GIG_ESCROW_CONTRACT.md.
 */
class GigPayments
{
    public function configured(): bool
    {
        return (bool) config('gigs.payments.enabled') && filled(config('gigs.payments.url')) && filled(config('gigs.payments.secret'));
    }

    /** @return list<array{name: string, code: string}> */
    public function banks(): array
    {
        try {
            return Cache::remember('gigs:banks', 3600, function () {
                $json = $this->send('GET', '/api/gig-escrow/banks');

                return collect($json['banks'] ?? [])->filter(fn ($b) => is_array($b) && isset($b['name'], $b['code']))
                    ->map(fn ($b) => ['name' => (string) $b['name'], 'code' => (string) $b['code']])->values()->all();
            });
        } catch (GigRefused) {
            return [];
        }
    }

    /** @return array{recipient_id: int, last4: string, bank_code: string} */
    public function createRecipient(string $earnerRef, string $name, string $bankCode, string $accountNumber): array
    {
        $json = $this->send('POST', '/api/gig-escrow/recipients', ['earner_ref' => $earnerRef, 'name' => $name, 'bank_code' => $bankCode, 'account_number' => $accountNumber]);

        if (! isset($json['recipient_id'])) {
            throw new GigRefused('The payment service did not save the account. Nothing was changed. Please try again.');
        }

        return ['recipient_id' => (int) $json['recipient_id'], 'last4' => substr((string) ($json['last4'] ?? ''), -4), 'bank_code' => (string) ($json['bank_code'] ?? $bankCode)];
    }

    /** @return array{reference: string, authorization_url: string} */
    public function charge(string $gigRef, string $businessRef, string $payerEmail, int $priceCents, int $feeCents, string $description, string $returnUrl): array
    {
        // Commercial readiness C2: no gig is paid for until an administrator puts InfoDot in live mode. Releases and refunds of money
        // already held carry on whatever the mode.
        if (! app(CommercialMode::class)->isLive()) {
            throw new GigRefused('Gig payments are not open yet. Nothing was charged.');
        }

        $json = $this->send('POST', '/api/gig-escrow/charges', [
            'gig_ref' => $gigRef, 'business_ref' => $businessRef, 'payer_email' => $payerEmail, 'price_cents' => $priceCents, 'fee_cents' => $feeCents,
            'total_cents' => $priceCents + $feeCents, 'currency' => (string) config('gigs.currency'), 'description' => mb_substr($description, 0, 140), 'return_url' => $returnUrl,
        ]);

        $url = (string) ($json['authorization_url'] ?? '');
        $host = (string) parse_url($url, PHP_URL_HOST);

        if (! str_starts_with($url, 'https://') || ! preg_match('/(^|\.)paystack\.(com|co)$/i', $host)) {
            throw new GigRefused('Payments are unavailable right now. Nothing was charged.');
        }

        return ['reference' => (string) ($json['reference'] ?? ''), 'authorization_url' => $url];
    }

    public function release(string $gigRef, int $recipientId, int $amountCents, string $releaseKey): void
    {
        $this->send('POST', '/api/gig-escrow/charges/'.rawurlencode($gigRef).'/release', ['recipient_id' => $recipientId, 'amount_cents' => $amountCents, 'release_key' => $releaseKey]);
    }

    public function refund(string $gigRef, int $amountCents, string $refundKey): void
    {
        $this->send('POST', '/api/gig-escrow/charges/'.rawurlencode($gigRef).'/refund', ['amount_cents' => $amountCents, 'refund_key' => $refundKey]);
    }

    /** A transfer from the platform balance that is not tied to a gig: Dot partner commission (R-76 P4). Idempotent on the payout ref. */
    public function payout(string $payoutRef, int $recipientId, int $amountCents, string $reason, string $description): void
    {
        $this->send('POST', '/api/gig-escrow/payouts', ['payout_ref' => $payoutRef, 'recipient_id' => $recipientId, 'amount_cents' => $amountCents,
            'reason' => $reason, 'description' => mb_substr($description, 0, 140)]);
    }

    public function cancel(string $gigRef): void
    {
        $this->send('POST', '/api/gig-escrow/charges/'.rawurlencode($gigRef).'/cancel', []);
    }

    /** @return array<string, mixed> */
    private function send(string $method, string $path, ?array $body = null): array
    {
        if (! $this->configured()) {
            throw new GigRefused('Gig payments are not connected yet. Nothing was charged.');
        }

        $raw = $method === 'GET' ? '' : (string) json_encode($body ?? [], JSON_UNESCAPED_SLASHES);
        $request = Http::acceptJson()->timeout((int) config('gigs.payments.timeout', 8))
            ->withHeaders(['X-InfoDot-Platform' => 'infodot'] + Signature::headers((string) config('gigs.payments.secret'), $raw));
        $url = rtrim((string) config('gigs.payments.url'), '/').$path;

        try {
            $response = $method === 'GET' ? $request->get($url) : $request->withBody($raw, 'application/json')->post($url);
        } catch (Throwable $e) {
            Log::warning('gigs.finance_unreachable', ['path' => preg_replace('/[0-9a-f-]{36}/', '{gig}', $path), 'reason' => class_basename($e)]);

            throw new GigRefused('Payments are unavailable right now. Nothing was charged or moved.');
        }

        if (! $response->successful()) {
            Log::warning('gigs.finance_refused', ['path' => preg_replace('/[0-9a-f-]{36}/', '{gig}', $path), 'status' => $response->status()]);

            throw new GigRefused($response->status() === 422
                ? 'The payment service did not accept those details. Check them and try again.'
                : 'Payments are unavailable right now. Nothing was charged or moved.');
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }
}
