# R-76 Earn without an idea: what shipped and how to switch it on

Brief: `R76_EARN_WITHOUT_AN_IDEA_BRIEF.md`. Audit, plan and the owner's decisions: `R76_AUDIT_AND_PLAN.md`. Held-payment contract with
Dot.Finance: `R76_GIG_ESCROW_CONTRACT.md`. Built 2026-12-01.

## What shipped

| Part | Where | Feature row (`infodot`) | PR |
|---|---|---|---|
| 3. Gig board | `/gigs`, `/gigs/mine`, `/moderation/gigs` | `gigs` | #355 |
| 1. Idea finder | `/earn/idea-finder` (works signed out) | `idea_finder` | #356 |
| 2. Business packs (10) | `/earn/packs`, review queue `/moderation/packs` | `business_packs` | #356, #358 |
| 7. Starter kits | `/earn/packs/{pack}/kit` | `starter_kits` | #357 |
| 5. Sell what you know | `/earn/sell-what-you-know` | `sell_what_you_know` | #358 |
| 4. Become a Dot partner | `/earn/partners`, link `/p/{code}` | `partners` | #358 |
| 6. Copy a business that works | `/earn/models`, `/business/{team}/model`, `/moderation/models` | `copy_a_business` | #359 |
| 8. 30-day first-income challenge | `/earn/challenge` | `first_income_challenge` | #359 |
| Earn page and homepage journey | `/earn`, sixth homepage journey "Earn" | shown when any row above is available | #355 to #359 |
| Held payments and payouts | Dot.Finance `/api/gig-escrow/*` | `GIG_ESCROW_ENABLED` | Dot.Finance #55, #56 |

Every part ships **off**: each page is a 404 and the homepage journey is hidden until its feature row is moved to `available` in the
platform catalogue.

## Owner decisions applied (2026-12-01)

- Gig fee: 10%, paid by the business on top. The earner gets the whole posted price and never pays.
- Partner commission: 20% of a referred business's paid InfoDot licences for 12 months from its first payment, held 30 days, reversed
  on refund. Never on sign-ups or on other partners.
- Minimum age 18, by declaration. Auto-payout 7 days after an unanswered delivery.
- Packs drafted by the library account; every pack is reviewed before it is published.
- Earn is its own sixth homepage journey. Gig escrow lives in Dot.Finance.

## To switch it on (owner)

1. Deploy Dot.Finance (#55, #56), then InfoDot, one at a time after a verified backup.
2. Paystack: turn on Transfers and turn off the transfer OTP for API transfers. Confirm the Paystack webhook points at Finance.
3. Secrets: the same value in InfoDot `GIG_ESCROW_SECRET` and Finance `GIG_ESCROW_SECRET_INFODOT`. Then InfoDot
   `GIGS_PAYMENTS_ENABLED=true` and Finance `GIG_ESCROW_ENABLED=true`. `GIGS_FINANCE_URL` defaults to `LICENCE_FINANCE_URL`.
4. Review and publish the ten business packs at `/moderation/packs`.
5. Adviser review of the gig terms (`/gigs/start`) and the partner terms (`/earn/partners`) before opening those two.
6. Open each feature row in the platform catalogue when ready. Suggested order: business_packs, idea_finder, starter_kits, gigs (after
   step 2 and 3), sell_what_you_know, copy_a_business, first_income_challenge, partners (after step 5).

## Optional (owner)

- Essential cron: add `gigs:release-due` (InfoDot) and `gig-escrow:flush-outbox` (Finance) to pay on time even when nobody opens a gig
  and to retry events if InfoDot was unreachable. Without them, due payouts are made when a gig or a gig list is opened, and Finance
  delivers events at the moment they happen.
- Dot Points for completed gigs and challenge days need event types in Dot.Dopemine; nothing is sent until they exist. Points delivery
  is also paused by the essential-only cron.
- Paid seminars (for Sell what you know) are still off: `SEMINARS_PAID_ENABLED`, and Dot.Finance has no seminar marketplace yet.

## Rules kept

No income promises (every page and pack says so; a test checks the packs). Nobody pays to start. Money is held by Dot.Finance until the
work is accepted; InfoDot keeps only the last four digits of a bank account. POPIA: answers kept only when saved, export at
`/gigs/export` and `/earn/export`, erasure with the account, and deletion refused while held money still has to reach someone.
