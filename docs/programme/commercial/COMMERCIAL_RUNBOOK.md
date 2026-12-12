# Commercial runbook: switching selling on, stopping it, and the settings it needs

Commercial readiness brief, deliverables 12, 14 and 15. Written 2026-12-11 against InfoDot main plus the queued commercial PRs (C4 #510, C5 #511, C6 #512, C8 #513; Dot.Finance #98 and #99). Read with `docs/programme/COMMERCIAL_FINANCE_CONTRACT.md`, which describes every call between InfoDot and Dot.Finance.

Nobody runs these steps on their own initiative. Every step that changes what InfoDot or Dot.Finance does with money is the owner's call.

## 1. How it fits together

- **InfoDot decides whether money may be taken.** The commercial mode is preparation, ready or live. It is the latest `commercial` entry in the admin audit trail, changed only at `/admin/platforms/commercial` by a platform administrator. The administrator must give a reason and type the mode's name to confirm. A deploy, a migration or an environment value never switches it on.
- **Dot.Finance takes the money.** It holds the Paystack key, starts the checkout, receives Paystack's webhooks, issues the tax invoice in its own books, and pushes signed confirmations back to InfoDot. InfoDot never sees a card, and never calls Paystack itself.
- **Both sides check the mode.**
  - InfoDot refuses to start any purchase unless the mode is live.
  - Finance accepts a test key (`sk_test_`) whatever the mode. It refuses a live key (`sk_live_`) unless InfoDot's signed mode read answers live.
  - If Finance cannot read the mode, it refuses. It fails closed.

## 2. Where things stand (2026-12-11)

| Item | State |
|---|---|
| Commercial mode | Preparation. Nothing can be bought. |
| Emergency stop `COMMERCIAL_FORCE_OFF` | Not set. |
| Finance `PAYSTACK_SECRET_KEY` | Not set: Finance answers every checkout with 503 `payments_unavailable`. |
| Finance `COMMERCIAL_MODE_URL` | Not set: a live key would be refused. |
| InfoDot `LICENCE_FINANCE_CONNECTED` | true |
| Licence settings saved at `/admin/platforms/commercial` | None saved. The code defaults apply: 3 free users, no price, 14 days' grace, ZAR. |
| Paid platform plans | None approved in the catalogue. |
| Billing page (`billing_page` switch) | Off. |
| Billing messages before live | Held unless the recipient is on the test list (C5). |

## 3. Settings guide

Secrets are set on the host only, never committed and never pasted into chat or tickets. Names only below.

### InfoDot host (`.env`)

| Setting | What it does |
|---|---|
| `COMMERCIAL_FORCE_OFF` | `true` holds InfoDot in preparation whatever the administrator chose. This is the emergency stop. It can only switch selling off. |
| `LICENCE_FINANCE_CONNECTED` | Whether InfoDot reads seats and starts purchases through Finance. |
| `LICENCE_FINANCE_URL` | Finance's base address. |
| `FINANCE_ENTITLEMENT_SECRET` | The shared secret that signs InfoDot's calls to Finance and Finance's mode read. |
| `PLATFORM_SUBSCRIPTION_CALLBACK_SECRET` | The secret Finance signs payment confirmations with. |
| `LICENCE_FINANCE_CANCEL_ENABLED` | Lets owners stop renewals online (licences and platform plans). Off until tested with C7. |
| `LICENCE_SUPPORT_EMAIL` | The address billing messages tell people to write to. |
| `LICENCE_INCLUDED_SEATS`, `LICENCE_SEAT_PRICE_MINOR`, `LICENCE_SEAT_PRICE_ANNUAL_MINOR`, `LICENCE_CURRENCY`, `LICENCE_GRACE_DAYS` | Fallbacks only. The values saved at `/admin/platforms/commercial` win, and that page keeps an audit trail. Prefer the page. |

### Dot.Finance host (`.env`)

| Setting | What it does |
|---|---|
| `PAYSTACK_SECRET_KEY` | The Paystack key. `sk_test_` for C7 and rehearsals; `sk_live_` only at launch (section 5). |
| `COMMERCIAL_MODE_URL` | `https://infodot.co.za/api/commercial/mode`. Required for a live key. |
| `LICENCE_INFODOT_SECRET` (or `FINANCE_ENTITLEMENT_SECRET`) | Same value as InfoDot's `FINANCE_ENTITLEMENT_SECRET`. |
| `LICENCE_PUSH_URL`, `LICENCE_PUSH_SECRET` | InfoDot's confirmation address (`/api/finance/platform-subscription-events`) and the same value as InfoDot's `PLATFORM_SUBSCRIPTION_CALLBACK_SECRET`. |
| `LICENCE_CHECKOUT_RETURN_URL` | InfoDot's licence return page. Platform plan returns are forwarded from there. |
| `LICENCE_SELLER_TEAM_UUID`, `LICENCE_SELLER_USER_EMAIL`, `LICENCE_CASH_ACCOUNT_ID` | Which ledger issues the tax invoices, who issues them, and the Paystack clearing account. Without the cash account, invoices stay open. |
| `LICENCE_RECONCILE_INFODOT_URL` | Where `licences:reconcile` reads InfoDot's records. |
| `LICENCE_REFUND_WINDOW_DAYS`, `LICENCE_PUSH_MAX_ATTEMPTS` | Defaults are 7 days and 12 attempts. |

### Paystack dashboard

- The webhook address is Finance's `/api/paystack/webhook`. Set it separately in test and live.
- The callback is set per payment by Finance. Nothing to set in the dashboard.

## 4. Before anything is switched on: the C7 rehearsal

Run in Paystack's test environment, with a test key on Finance and the mode moved to live on a **test** InfoDot (never production) or with production held at ready.

1. Set `PAYSTACK_SECRET_KEY=sk_test_…` on Finance.
2. Put the people who will receive test billing messages on the test list at `/admin/platforms/commercial`.
3. Walk the brief's section 13 list against Paystack test cards. In particular:
   - buy licences, then a platform plan;
   - a renewal, using Paystack's test subscription tools;
   - a failed renewal, which should open grace;
   - a duplicate webhook;
   - a bad signature;
   - cancellation;
   - a refund;
   - the emergency stop mid-checkout.
4. Run `php artisan licences:reconcile` on Finance and check that both sides agree.
5. Record the result in `READINESS_REPORT.md`, section 4.

## 5. Switching selling on (launch day)

Only with the owner's written go, after sections 4 and 6 of `READINESS_REPORT.md` are complete.

1. **Back up both databases and verify the backups**, as for any deploy.
2. At `/admin/platforms/commercial`:
   - save the final prices, free seats, currency and grace days, with a reason;
   - in the platform catalogue, approve each paid platform plan and its price.
3. Move the mode from preparation to **ready**: type `ready`, with the reason "launch preparation". Nothing can be bought yet.
4. On Finance, set:
   - `COMMERCIAL_MODE_URL`;
   - then `PAYSTACK_SECRET_KEY=sk_live_…`.

   Finance still refuses, because InfoDot answers ready.
5. In Paystack's live dashboard, set the webhook address (section 3).
6. Clear the test list of billing recipients. In live, messages go to the real owners.
7. Switch on the billing page: the `billing_page` feature on InfoDot's own entry in the platform catalogue, at `/admin/platforms`.
8. Move the mode to **live**: type `live`, with the reason, naming who approved the launch.
9. **Check straight away:**
   - the owner of a test business the owner controls buys one licence with a real card;
   - the confirmation arrives and the seat opens;
   - the invoice appears in Finance;
   - the payment shows on the money view without the Test mark;
   - refund it from Finance, and check that the refund reaches InfoDot: the licence moves to refunded, keeps the grace period, then closes.
10. Watch the money view's health panel (refused events, shortfalls, businesses in grace) daily for the first two weeks.

## 6. Emergency stop

Use it when payments are going wrong: wrong amounts, money taken without access, a Paystack incident, a suspected compromise.

**Fastest, from the browser.** At `/admin/platforms/commercial`, move the mode to **preparation**. It takes effect at once:
- InfoDot starts no new purchase;
- Finance refuses a live key within one mode read.

**If the admin page cannot be reached,** set `COMMERCIAL_FORCE_OFF=true` on InfoDot's host. It holds preparation whatever was chosen. Remember the opcache: allow about 60 seconds, or reload PHP.

**To stop Finance on its own,** remove `PAYSTACK_SECRET_KEY` from Finance's host. Every checkout then answers 503.

**What a stop does not do:**
- It does not take away what people already paid for. Licences, plans and grace periods carry on, and nobody is locked out.
- It does not stop Paystack renewing subscriptions that already exist. To stop those, disable them in Paystack's dashboard, or cancel them from Finance one by one. Decide this only once you know what went wrong.

**Afterwards:**
- Write what happened in the reason field.
- Reconcile with `licences:reconcile`.
- Check the money view's refused events.

## 7. Rolling back

- **A mode change:** step back at `/admin/platforms/commercial`. Live can go to ready or preparation, and ready to preparation. Every change is in the audit trail.
- **A settings change:** save the previous values again, with a reason. The audit trail on the same page shows them.
- **A deploy:** the normal deploy rollback. The commercial migrations only add columns and tables, and none removes data. A rollback leaves the new tables unused, and they are safe to keep.
- **A wrong charge:** refund from Finance. The refund reaches InfoDot as a signed event. The licence it paid for moves to refunded, keeps the grace period so nobody is cut off mid-task, then closes. Never edit payment rows by hand.
