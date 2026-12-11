# InfoDot refactoring, Phase 3 log

Phase 3 follows the order proposed in `PHASE_2_CLOSE_OUT.md`, section F, approved by the owner on 2026-12-11. The rules are those of Phase 2: tests first, behaviour unchanged, one PR per step.

## 3a: the money and webhook entry points

These three files take money events from Dot.Finance and redeem Dot Points. Each one is broken into named steps. The order of every check is unchanged, so are the responses and the stored rows, and nothing new is added.

| File | Lines | Highest complexity | Longest method (lines) | Steps now |
|---|---|---|---|---|
| `Api/GigEscrowEventsController` | 60 → 91 | 27 → 11 | 34 → 21 | `signed()`, `payout()`, `isGigEvent()`, `isUuid()`, `invalid()` |
| `Platforms/PaymentConfirmations` | 144 → 176 | 25 → 18 | 81 → 42 | `subject()`: company, platform, plan or bundle, what was sold. `store()`: the transaction. `grace()`: the capped grace date. |
| `PointsController` | 211 → 230 | 24 → 14 | 61 → 46 | `fetch()`: the three reads, each allowed to fail. `catalogue()`: the rewards by kind, with Redeem keys. |

**Tests first.** These ran against the unchanged code before any refactoring. All 26 passed.

- **`Gigs/GigEscrowEventShapesTest`** (20 tests):
  - a wrong signature is refused, and so is every event while no secret is set;
  - eleven badly formed gig events and five badly formed payout events are each refused with 422, and nothing is passed on;
  - references reach the board in lower case, and a missing amount or key arrives as 0 or null;
  - a payout goes to the partner programme once, a resend is answered `duplicate`, and a payout ignores any gig fields sent with it.

  Before this, the 422 answers for badly formed events and the duplicate payout were not covered.
- **`Points/PointsScreenGapsTest`** (4 tests, plus checks within them):
  - **Catalogue down when paying:** if the catalogue cannot be checked just before paying, nothing is spent and the same form still works afterwards. Before this, this path was not covered.
  - **Summary without a whole-number balance:** treated as unavailable, not as zero.
  - **Everything fails:** the page shows the unavailable state.
  - **Catalogue order:** grouped by kind, in the order of the kinds.

**The one change of order, and why it is safe.** In `PaymentConfirmations`, the event's dates are now read inside the transaction instead of just before it. The controller (`PlatformSubscriptionEventsController`) refuses any malformed date before calling this class, so no date that could fail reaches it. If one ever did, the transaction would roll back, so still nothing would be stored.

**Not covered, as before.** `insertOrIgnore` returning 0, a second delivery racing the first inside the transaction, still has no test. It needs two processes. The MySQL concurrency job in CI is where such races are proved; this branch is not in it yet.

**Checks:**
- the related suites passed: gigs and partners (81), platforms, commercial and licensing (493), points (177);
- full suite: 4,280 passed;
- PHPStan: clean;
- Pint: clean.
