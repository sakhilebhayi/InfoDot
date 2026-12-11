# Commercial readiness: final report

Commercial readiness brief (`~/Dot/briefs/INFODOT_COMMERCIAL_READINESS.md`), the final readiness report and deliverable 10 (security and compliance). Written 2026-12-11. Operating steps are in `COMMERCIAL_RUNBOOK.md`; the InfoDot and Dot.Finance calls are in `../COMMERCIAL_FINANCE_CONTRACT.md`.

**InfoDot takes no money today and cannot start to by accident.** The mode is preparation, Finance holds no Paystack key, and moving to live needs a platform administrator, a typed confirmation and a reason in the audit trail.

## 1. What was built, step by step

| Step | What | Where | State |
|---|---|---|---|
| Audit | Existing R-53 licence and R-50 platform-subscription code, gaps and plan | `~/Dot/commercial-readiness/ASSESSMENT.md` | Done |
| C1 | Contract written down; reconcile read signed over its path | InfoDot #454, Finance #92 | Live |
| C2 | Commercial mode: preparation, ready, live; emergency stop; Finance refuses a live key unless InfoDot is live | InfoDot #454, Finance #92 | Live, mode preparation |
| C3 | Prices, free seats, currency and grace saved by an administrator with an audit trail, not in env | InfoDot #459 | Live, nothing saved yet |
| C4 | Read-only billing page per business: plan, users, licences, payments with invoice numbers | InfoDot #510, Finance #98 | In the deploy queue; page switch off |
| C5 | Billing messages (paid, renewed, cancelled, reminders), held before live unless the recipient is on a test list | InfoDot #511 | In the deploy queue |
| C6 | Admin money view: test payments marked and kept out of totals, shortfalls, businesses in grace, refused events | InfoDot #512 | In the deploy queue |
| C7 | Full lifecycle rehearsal against Paystack's test environment | none | **Blocked**: needs the owner's `sk_test_` key on Finance |
| C8 | Buying and stopping a paid platform plan through Finance | InfoDot #513, Finance #99 | In the deploy queue (Finance last) |
| C9 | Runbook, settings guide, emergency stop, this report | this PR | Documentation |

## 2. Operational, tested only with fakes, not done

**Operational on production:**
- the mode switch and the emergency stop;
- the signed mode read;
- the audited settings page;
- the free seats;
- the signed confirmation channel from Finance.

None has handled real money.

**Tested only with a fake Paystack** (automated feature tests on both sides, no real network):
- checkout;
- webhooks, including signature checks, duplicates and out-of-order events;
- renewals, failed payments and grace;
- refunds and cancellations;
- invoices;
- the outbox and its retries;
- reconciliation;
- plan purchase and stop.

**Not done:**
- **C7**, the rehearsal against Paystack's test environment. Nothing in section 13 of the brief has yet run against Paystack itself.
- **Changing from one plan to another** (upgrade or downgrade): refused online until the owner decides how part-used periods are charged.
- **Licence reductions online**: Finance's cancel endpoint accepts `at_period_end` only.
- **Online cancellation** (`LICENCE_FINANCE_CANCEL_ENABLED`): off until C7 proves it.
- **Fees** are not recorded. Paystack's fee per payment is not stored, so the money view shows gross amounts.

## 3. The brief's test list (section 13)

"Automated" means a feature test with a fake Paystack. "C7" means it still needs the Paystack test environment.

| # | Scenario | State |
|---|---|---|
| 1, 2 | New user; free business | Automated; live today |
| 3, 4 | Choosing a paid plan; first payment | Automated; C7 |
| 5, 6 | Renewal; failed renewal | Automated; C7 (Paystack's own retry timing) |
| 7, 8, 9 | Duplicate, bad signature, delayed or out-of-order webhook | Automated |
| 10, 11, 12 | Cancellation, expiry, grace | Automated; C7 for cancellation through Paystack |
| 13 | Reactivation after a lapse | C7 |
| 14 | Upgrades and downgrades | Not built (owner decision) |
| 15 | Additional users | Automated (licence purchase); C7 |
| 16, 17 | Several businesses; access as status changes | Automated |
| 18, 19, 20 | Mode off; mode on in a test environment; emergency stop | Automated |

## 4. C7 results

To be filled in when C7 runs (runbook section 4): date, key used (test), each scenario above, and the reconcile output.

## 5. Security and compliance note

This note says what the code does and who is responsible for what. It is not a compliance certificate, and InfoDot holds none.

**Cards (PCI DSS).**
- Card details are typed on Paystack's own checkout page. Neither InfoDot nor Dot.Finance sees, sends or stores a card number.
- Finance stores Paystack's references (customer, plan, subscription, transaction codes) and amounts.
- Paystack is responsible for the card data it handles.
- The Dot ecosystem still has responsibilities:
  - keeping the hosts that start checkouts secure;
  - protecting the Paystack secret key;
  - keeping the redirect to Paystack from being tampered with;
  - completing whatever self-assessment Paystack asks of a merchant using its hosted checkout.

  Confirm with Paystack which assessment applies before launch. Do not state PCI compliance anywhere until that is done.

**Webhooks and signing.**
- Paystack's webhooks are checked with HMAC-SHA512 over the raw body, and each event is stored once.
- Every InfoDot and Finance call is HMAC-signed with a timestamp window. Reads are signed over their path.
- A webhook alone is not treated as proof of settlement: Finance confirms the transaction with Paystack before telling InfoDot.

**Secrets.**
- Held only in each host's `.env`, never in the repositories. The names are in the runbook.
- Rotating one means setting the new value on both hosts at the same moment. Confirmations fail closed while they differ.

**Access and audit.**
- Mode, settings, plans, prices and the test list can be changed only by platform administrators. Each change is in the append-only audit trail with a reason.
- The billing page is for the business's owner and admins only.
- The money view is for platform administrators only.

**Personal information (POPIA).**
- InfoDot sends Finance only the business, the payer's name and email, and the amount.
- Finance keeps invoices in its books. Billing messages use the payer's own address.
- Still needed:
  - name the payment processing in the privacy notice;
  - confirm the retention period for invoices and payment records (tax rules usually require several years);
  - record Paystack as an operator.

**Needs qualified review before launch:**
- consumer terms for subscriptions: automatic renewal, cancellation, cooling-off for electronic transactions (Finance's refund window defaults to 7 days);
- price display and VAT on invoices, depending on the seller's VAT registration;
- the tax treatment of licence and plan income;
- the privacy notice wording.

## 6. What must happen before selling starts

1. Merge and deploy the queued commercial PRs (C4, C5, C6, C8), with Finance last.
2. The owner sets a Paystack test key on Finance, and C7 runs and is recorded in section 4.
3. The owner decides how plan changes are charged, and that is built and tested.
4. Legal and tax review of section 5's list; terms and privacy notice published.
5. Paystack merchant onboarding complete, and its card-data assessment confirmed.
6. Final prices, free seats and paid plans saved and approved in the admin pages.
7. The owner's written launch approval, then the runbook's section 5, step by step.
