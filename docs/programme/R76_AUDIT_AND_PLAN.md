# R-76 Earn without an idea: P0 audit and phased plan

Brief: `R76_EARN_WITHOUT_AN_IDEA_BRIEF.md` (PR #351). Audit done 2026-12-01 against `main` at 0735d72, before any R-76 code.
The brief's six rules (no income promises, nobody pays to start, money held in Paystack until the work is accepted, POPIA, 18+,
every pack reviewed before publishing) bind every phase below.

## 1. What already exists, and what R-76 reuses

| Piece | Where it lives | State on main | What R-76 takes from it |
|---|---|---|---|
| Special Platforms journey (R-74) | `config/business_tools.php` (`opportunity` lines), homepage journeys | Live. Lists Mines, Tutor, Design, Auction, Emall, Ehail, Charts with "a start, not a promise of income" copy | The entry point and the no-promise wording. R-76 adds a first step to it (owner decision 6) |
| Feature switches (R-61) | `PlatformFeature` (`platform_key`, `key`, `state`), admin catalogue; `App\Services\Booking\BookingFeature` | Live. `bookings` is the model: a missing row means **off** | Every R-76 part gets its own `infodot` feature row (`gigs`, `idea_finder`, `business_packs`, `starter_kits`, `partners`, `sell_what_you_know`, `copy_a_business`, `first_income_challenge`), off until the owner opens it |
| Business pages, verification, directory (R-29, R-33) | `Team`, `TeamProfile`, `Team::isVerified()`, `Team::isRestricted()`, `BusinessTrustService` | Live | Only a verified, unrestricted business may post a gig. Reports reuse the trust desk pattern |
| Bookings (R-63) | `App\Services\Booking\*`, `BookingNotifier`, `BookingDataExporter`/`Eraser` | Live, behind `bookings` | The notifier, export and erase patterns. A gig's due date is a date, not a booked slot, so the booking engine itself is not needed for P1 |
| Reputation, badges, seminars (R-13) | `ReputationEngine::compute()`, `AchievementService`, `SeminarService`, `config/seminars.php` | Reputation off by default; seminars live and free | Gig ratings become a new signal; Sell what you know (P4) routes to seminars and Dot.Tutor |
| Paid seminars (R-13) | `App\Services\Seminars\FinanceMarketplace` → Dot.Finance `/api/payout-accounts`, `/api/seminar-tickets` | **InfoDot side only.** Dot.Finance `main` has no marketplace endpoints (checked: only licence checkout and the Paystack webhook exist). `SEMINARS_PAID_ENABLED=false` | The signed InfoDot→Finance call pattern (`Signature::headers`, fail-closed `MarketplaceUnavailable`) |
| Paystack licensing (R-53) | `App\Services\Licensing\FinanceCheckout`, Dot.Finance `LicenceCheckout`, `PaystackGateway` | Live | Partner commission (P4) is earned only on these real, paid licences |
| Referrals (R-59 1C) | `Referral`, `ReferralCode`, `ReferralReward`, `ReferralTier`, `config/referrals.php` (30-day hold, daily cap) | Live; rewards held, points sending off | The partner link reuses referral codes and the 30-day hold, but pays on paid licences only, never on sign-ups |
| Dot Points (Dopemine) | `RewardOutbox`, `PointsClient`, `points:flush-outbox` | Outbox live; **`points:flush-outbox` is not on the essential cron list**, so nothing is delivered while cron is essential-only | Gig completion and challenge days queue points through the outbox. They are recorded now and delivered when the owner restarts full cron |
| Notifications | Laravel database + mail notifications, Reverb (`BookingNotifier` style); `config/notifications.php` | Live | Gig alerts use the same channels. **Dot.Notify is not wired into InfoDot** (only listed in `config/ecosystem.php`), so R-76 does not depend on it |
| Knowledge library (R-14, R-23) | `Solutions`, `LibraryEntry`, `KnowledgeSeeder`, the library account | Live | Business packs are their own reviewed content type (they need price ranges, scripts, legal and tax notes), seeded by the library account like R-14 |
| Privacy (POPIA) | `App\Services\Privacy\*Exporter` / `*Eraser`, account deletion hooks | Live for bookings and seminars | Each R-76 part adds an exporter and eraser on the same pattern |
| Cron | `config/dot_cron.php`, essential-only by owner order | On | See section 3 |
| Age | No date of birth or age field anywhere | None | An earner confirms they are 18 or over when they first take part (a recorded declaration, no ID document) |

## 2. Gaps the audit found

1. **No held-payment service.** The brief needs money held until the work is accepted. Paystack split payments settle straight to the
   seller, so they cannot hold. Holding means charging into the platform balance and paying the earner by Paystack Transfer when the
   work is accepted. Dot.Finance owns Paystack for the ecosystem but has no marketplace or transfer endpoints today. P1 therefore has
   two parts: the gig board in InfoDot, talking to a `GigPayments` contract, and the gig escrow endpoints in Dot.Finance (charge,
   verify by webhook, release by transfer, refund). Gig payments stay off until the owner sets the Paystack keys and turns on Paystack
   Transfers for the account.
2. **Dot Points delivery is paused by the essential-only cron.** Points are queued, not lost.
3. **Dot.Notify is not integrated.** InfoDot's own notifications are used instead.
4. **No age record.** Added as a declaration at first participation.

## 3. Cron (owner order, essential-only)

Nothing in R-76 depends on a new scheduled job:

- **Gig auto-payout** runs without cron. A gig's release is checked whenever the gig, the earner's gig list or the business's gig list is
  opened, and when Finance's webhook arrives: if the work was delivered and the business has not answered within the auto-payout window,
  the release happens there and then. A `gigs:release-due` command also exists for when full cron is restarted; it is **not** added to the
  essential list. Owner note: if you want payouts on time even when nobody opens InfoDot, add `gigs:release-due` to the essential list.
- **Challenge reminders** (P5) are in-app only until full cron returns.

## 4. Phased plan, one PR per phase

Every phase: PHPUnit tests, Pint, CI green, merged with the owner's go-ahead, then a manual deploy (`deploy.yml` confirm=deploy) after a
verified backup (`backups.yml` mode=run then mode=verify), never overlapping another Dot deploy, then `/up` and the live pages checked.
New UI goes through hallmark, then the impeccable finish pass and the Impeccable check, inside InfoDot's identity with the yellow-and-white
logo only. Scroll reveals use `arrive()`/`arriveEach()` (R-68). Each feature ships **off**.

| Phase | Builds | Feature row(s) | Notes |
|---|---|---|---|
| P1 | Gig board: post (verified businesses), browse, apply, accept, deliver, accept work or ask for changes, auto-payout window, dispute queue for moderators, two-way ratings, report and block, 18+ declaration, export and erase. Dot.Finance gig escrow endpoints in a companion Dot.Finance PR | `gigs` | Payment off until Finance and the owner's Paystack settings are in place; without payments a gig cannot be accepted |
| P2 | Idea finder (signed-out questionnaire, 3–5 matches, save with an account) and the first five business packs, with an admin review step before a pack is published | `idea_finder`, `business_packs` | Answers kept only when saved; deleted with the account |
| P3 | Starter kits: one step from a pack to a business page, a booking page, an enquiry form and links into Dot.Finance, Dot.Forms and Dot.Design | `starter_kits` | InfoDot sets up its own parts; Dot platforms open through SSO with a checklist, nothing is created there without the person |
| P4 | Remaining five packs, Sell what you know (reputation level → paid seminar / Dot.Tutor path), Become a Dot partner (setup checklists, partner link, commission on paid licences only) | `partners`, `sell_what_you_know` | No commission on sign-ups or on other partners |
| P5 | Copy a business that works (opt-in published models, figures as reported, credit), 30-day first-income challenge | `copy_a_business`, `first_income_challenge` | Opt-in, faceless, consent for any content use |

## 5. Owner decisions (asked before P1)

1. Gig fee. 2. Partner commission rate and duration. 3. Minimum age. 4. Auto-payout days. 5. Who writes the packs. 6. Homepage placement.
The answers are recorded in section 6 when given.

## 6. Decisions recorded

Owner answers, 2026-12-01:

1. **Gig fee:** 10%, paid by the business on top of the gig price. The earner receives the full posted price. The earner never pays.
2. **Partner commission:** 20% of a referred business's paid InfoDot licence payments, for 12 months from its first paid payment, after
   the 30-day referral hold. Never on sign-ups, never on other partners.
3. **Minimum age:** 18. Earners declare it when they first take part.
4. **Auto-payout:** 7 days after delivery with no answer from the business.
5. **Packs:** drafted by the InfoDot library account (as in R-14); each is reviewed and approved in an admin queue before it is published.
6. **Homepage:** its own sixth journey, "Earn", beside Start, Manage, Connect, Grow and Special Platforms.
7. **Escrow (audit finding):** built in Dot.Finance, which stays the only Paystack owner. Companion Dot.Finance PR in P1.

## 7. Owner-only items (not done by the build)

- Paystack keys in Dot.Finance's host `.env`, and Paystack Transfers enabled on the account (with transfer OTP off for API transfers).
- Gig escrow shared secret on both hosts (`GIGS_FINANCE_SECRET` / Finance's matching value).
- Opening each feature row in the admin catalogue when ready.
- Whether to add `gigs:release-due` and `points:flush-outbox` to the essential cron list.
- Legal review of the gig terms and the partner agreement wording before either opens.
