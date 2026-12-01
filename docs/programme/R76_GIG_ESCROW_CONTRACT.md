# Gig escrow contract: InfoDot <-> Dot.Finance (R-76 P1)

Money is held until the work is accepted. Dot.Finance is the only Paystack owner. All amounts are integer minor units (cents), currency ZAR.

## Signing (both directions)
HMAC-SHA256 over "{timestamp}.{raw body}" (a GET signs the empty body), headers X-InfoDot-Timestamp (unix seconds) and
X-InfoDot-Signature ("sha256=" + hex). Window 300 s. Same scheme as InfoDot's App\Support\Knowledge\Signature and Finance's licence API.
InfoDot also sends X-InfoDot-Platform: infodot. Secret: InfoDot GIG_ESCROW_SECRET == Finance GIG_ESCROW_SECRET_INFODOT.
Unset secret = every call refused (fail closed). Feature off on Finance unless GIG_ESCROW_ENABLED=true.

## InfoDot -> Finance
1. GET  /api/gig-escrow/banks -> {"banks":[{"name":"...","code":"..."}]}   (Paystack bank list, ZAR, cached)
2. POST /api/gig-escrow/recipients {"earner_ref":"uuid","name":"...","bank_code":"...","account_number":"..."}
   -> {"recipient_id":123,"last4":"6789","bank_code":"..."}   Creates a Paystack transfer recipient (type nuban/basa).
   Finance stores only recipient_code, last4, bank_code, earner_ref. Never logs or stores the account number. Idempotent per earner_ref+account
   (a new account for the same earner_ref creates a new recipient and marks older ones inactive).
3. POST /api/gig-escrow/charges {"gig_ref":"uuid","business_ref":"team uuid","payer_email":"...","price_cents":50000,"fee_cents":5000,
   "total_cents":55000,"currency":"ZAR","description":"<=140 chars","return_url":"https://..."}
   -> {"reference":"...","authorization_url":"https://checkout.paystack.com/...","status":"pending"}
   Idempotent on gig_ref (same pending charge returned). total_cents must equal price_cents+fee_cents (422 otherwise).
   Paystack transaction/initialize into the PLATFORM balance (no subaccount, no split), metadata gig_ref.
4. POST /api/gig-escrow/charges/{gig_ref}/release {"recipient_id":123,"amount_cents":50000,"release_key":"uuid"}
   -> {"status":"releasing"}  Only on a paid charge; amount <= price_cents minus amounts already released/refunded. Paystack transfer to
   the recipient. Idempotent on release_key. The fee (fee_cents) stays with the platform.
5. POST /api/gig-escrow/charges/{gig_ref}/refund {"amount_cents":55000,"refund_key":"uuid"} -> {"status":"refunding"}
   Paystack refund to the payer. Idempotent on refund_key. Sum of releases + refunds never exceeds total_cents.
6. POST /api/gig-escrow/charges/{gig_ref}/cancel {} -> {"status":"cancelled"}  Only while unpaid.
Errors: 401 bad signature, 404 unknown gig_ref, 409 wrong state, 422 invalid, 503 not configured/Paystack down.

## Finance -> InfoDot (events, durable outbox with retries)
POST {GIG_ESCROW_INFODOT_URL default https://infodot.co.za/api/finance/gig-escrow-events}
{"event_id":"uuid","type":"charge.paid|charge.failed|release.succeeded|release.failed|refund.succeeded|refund.failed",
 "gig_ref":"uuid","amount_cents":55000,"key":"release_key or refund_key or null","occurred_at":"ISO8601"}
charge.paid only after Finance verifies (Paystack webhook charge.success, re-verified with transaction/verify) that the amount paid equals
total_cents and currency matches. Transfer events from Paystack transfer.success / transfer.failed / transfer.reversed webhooks.
InfoDot answers 2xx when stored (idempotent on event_id).
