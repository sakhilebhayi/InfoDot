# InfoDot refactoring: Phase 3 close-out report

Brief `INFODOT_CODEBASE_REFACTORING.md`, section 14, deliverables A to G. This report follows `PHASE_2_CLOSE_OUT.md` and uses the same tools and the same layout.

**This is an interim report, not the final one.** The brief's definition of done (section 15) asks for every relevant file to be reviewed. Phase 3 finished the riskiest work: every High-risk file has now been read, and no method in `app/` scores 30 or more. But 1,065 files are still "Not reviewed", so the initiative is not finished. Section F proposes what comes next.

**What was compared:**
- **Phase 1 baseline:** main `12383c45`, 2026-12-11.
- **End of Phase 2 (the "before" for this report):** `c9e9abd0`, the 2k branch (PR #535).
- **End of Phase 3 (the "after"):** `873338d9`, the 3e branch (PR #545). It is `c9e9abd0` plus the Phase 3 commits only: #536 (Phase 2 report), #537 (3a), #539 (3b), #540 (3c), #542 (3d) and #545 (3e). No feature work is in between, so unlike the Phase 2 report, every difference below comes from the refactoring.

**How it was measured:**
- with the Phase 1 tools: `tools/measure.php` and `tools/duplicates.py`;
- with PHPUnit, PHPStan, `composer audit` and `npm audit`.

All three points were measured again with the same tools on the same machine.

---

## A. Executive engineering report

**Condition at the start of Phase 3:**
- every test passed;
- line coverage was 94.56%;
- PHPStan and code style were clean.

The debt left from Phase 2 was concentrated in a few places:
- 11 files with a method scoring 30 or more, the highest 48 (`PointsClient`);
- the money and webhook controllers, each with one long method doing several jobs;
- 23 High-risk files marked "Improvement identified", and 11 High-risk files not yet read.

**Major problems found:**
- **Money and webhook entry points.** `GigEscrowEventsController`, `PaymentConfirmations` and `PointsController` each checked, decided and stored in one method. These are the paths that take money events and spend points.
- **Rules written twice.** The shape rules for platform and licence events in `PlatformSubscriptionEventsController` had the date check written out twice.
- **Wording mixed into logic.** The refusal pages (`PlatformRefusal`) and procedure documents (`ProcessDocuments`) built their wording in the middle of their logic.
- **Two real defects, found while reading,** both outside a refactoring's remit (section F):
  - process steps can stop being sent;
  - an identity stays protected after its business's verification ends.

**Improvements made** (each with tests written first, committed on their own, passing on the unchanged code):

| Step | PR | What changed |
|---|---|---|
| 3a | #537 | The three money and webhook entry points broken into named steps |
| 3b | #539 | `PointsClient`, `JourneyMailer` and `BusinessDirectory`: the three busiest services |
| 3c | #540 | `KnowledgeSeeder`, `PlatformSubscriptionEventsController`, `PlatformRefusal`, `PlatformActivityFeed` and `ProcessDocuments` |
| 3d | #542 | The last three methods scoring 30 or more (`NoticeWords`, `PlatformCatalogueController`, `MemoryRecommendationsClient`) |
| 3e | #545 | All 21 open High-risk files read. Five broken into steps; sixteen need no change. |

**Deliberately not done:**
- **The behaviour defects found while reading** (section F). Fixing them changes behaviour, and that needs the owner.
- **Splitting `LicenceBatchEvents`.** Its transaction is an ordered list of money steps, and reading it top to bottom is how that order is checked.
- **Lookup tables kept whole.** `historyText()`, `seminarWords()` and the `PlatformEntitlement` refusal still score in the 20s. They are one entry for each case, so the score counts entries, not tangled logic.
- **Earlier decisions, unchanged:** Cashier removal, `TrustHosts` and the major upgrades all still need the owner (Phase 2 report, section A).

**Remaining technical debt** (section F):
- **Files still to work on:** 91 marked "Improvement identified" (all Medium or Low risk) and 1,065 not read.
- **Phase 3 plan item 3, not done:** the four feature switches still have their own readers instead of using `InfoDotFeature`.

**Outstanding risks:**
- the two defects above;
- outside services still tested only with fakes;
- one flaky test, `SeminarVideoTest`'s "eyJ" check.

---

## B. File coverage report

The register (`REGISTER.csv`) lists 1,245 files, the same set as at the end of Phase 2. Statuses use the brief's own words (section 13).

| Status | End of Phase 2 | End of Phase 3 |
|---|---|---|
| Complete | 1 | 1 |
| Tests passed | 52 | 70 |
| Reviewed - no change required | 2 | 18 |
| Improvement identified | 114 | 91 |
| Not reviewed | 1,076 | 1,065 |

- **Files reviewed:** 89 of 1,245 (7%), counting Complete, Tests passed and Reviewed together, up from 55.
- **Files changed in Phase 3:** 19 in `app/`, all now "Tests passed". The list is in section C.
- **Files needing no change:** 16 more, all from 3e. The reason for each is in the register's `changes` column.
- **By risk:**
  - **High:** none left at "Not reviewed" or "Improvement identified".
  - **Medium:** 222 not reviewed, 88 improvement identified.
  - **Low:** 820 not reviewed, 3 improvement identified.
  - **Not yet rated:** 23 files added by feature work since the baseline.
- **Excluded, with reasons:** unchanged from Phase 2 (generated and third-party code; migrations, config, factories and seeders inventoried as groups).

The order was chosen by risk, not by count. The 89 files read hold every method that scored 30 or more.

---

## C. Refactoring report

**Measured before and after, per file.** The complexity score is the file's most complex method.

| File | Step | Lines | Highest complexity | Longest method (lines) |
|---|---|---|---|---|
| `Api/GigEscrowEventsController` | 3a | 60 → 91 | 27 → 11 | 34 → 21 |
| `Platforms/PaymentConfirmations` | 3a | 144 → 176 | 25 → 18 | 81 → 42 |
| `PointsController` | 3a | 211 → 230 | 24 → 14 | 61 → 46 |
| `Points/PointsClient` | 3b | 501 → 534 | 48 → 24 | 38 → 31 |
| `Journey/JourneyMailer` | 3b | 290 → 340 | 44 → 17 | 82 → 41 |
| `Directory/BusinessDirectory` | 3b | 344 → 400 | 41 → 13 | 98 → 35 |
| `Knowledge/KnowledgeSeeder` | 3c | 344 → 391 | 39 → 17 | 124 → 53 |
| `Api/PlatformSubscriptionEventsController` | 3c | 166 → 209 | 37 → 20 | 35 → 32 |
| `Platforms/PlatformRefusal` | 3c | 133 → 202 | 37 → 11 | 80 → 28 |
| `Workspace/PlatformActivityFeed` | 3c | 458 → 477 | 37 → 26 | 63 → 63 |
| `Processes/ProcessDocuments` | 3c | 351 → 409 | 34 → 18 | 78 → 68 |
| `Knowledge/NoticeWords` | 3d | method `words()` | 34 → 14 | |
| `PlatformCatalogueController` | 3d | method `history()` | 32 → under 10 | |
| `Library/MemoryRecommendationsClient` | 3d | method `item()` | 31 → 22 | |
| `TeamLicencesController` | 3e | 251 → 275 | 21 → 13 | 65 → 26 |
| `Identity/IdentityProtection` | 3e | 424 → 438 | 28 → 17 | 54 → 40 |
| `Processes/StepWork` | 3e | 537 → 547 | 20 → 20 | `send()` 75 → 53 |
| `Seminars/MeetingLinkCheck` | 3e | 201 → 214 | 27 → 18 | 55 → 50 |
| `Models/PlatformEntitlement` | 3e | 94 → 97 | 19 → 19 | 14 → 17 |

Where a figure did not fall, the step aimed at another method (`PlatformActivityFeed::receive`, `ProcessDocuments::send`) or only at reading (`PlatformEntitlement`). Each step's reasons and tests are in `PHASE_3_LOG.md`.

**Why the changes were needed:**
- **The money and webhook entry points (3a)** take payments, payouts and points spending from other platforms. One method each did the checking, deciding and storing. Now each step can be read and tested alone, and tests pin every refusal (422, duplicate, bad signature) before the split.
- **The busiest services (3b, 3c)** carried the highest scores left. Each long method now calls named steps in the same order. Two places where a rule was written twice now share one step.
- **Wording (3c, 3d)** is now built in its own step, and snapshot tests check that it is unchanged: 252 refusal pages, 480 notice sentences and two procedure documents, all compared word for word with snapshots taken from the unchanged code.
- **The High-risk sweep (3e)** read every High-risk file. The five changes each make one rule readable at a glance: the licence pages, the name match, the reading of a platform's answer, the redirect safety rule and the access refusal.

**Whole codebase** (`app/`):

| | Phase 1 | End of Phase 2 | End of Phase 3 |
|---|---|---|---|
| PHP files | 759 | 796 | 796 |
| Lines | 73,970 | 77,534 | 78,083 |
| Methods | 3,636 | 3,886 | 3,945 |
| Median of each file's highest complexity | 4 | 4 | 4 |
| 90th percentile | 16 | 16 | 16 |
| Files with a method scoring 20 or more | 53 | 51 | 40 |
| Files with a method scoring 30 or more | 17 | 11 | 0 |
| Files with a method scoring 40 or more | 8 | 3 | 0 |
| Highest score anywhere | 99 | 48 | 29 |
| Files with a method of 80 lines or more | 20 | 16 | 11 |
| Longest method anywhere (lines) | 248 | 124 | 103 |
| Repeated 8-line blocks across files | 61 | 33 | 33 |

- **What the code costs:** Phase 3 added 549 lines and 59 methods to `app/`. That is the cost of named steps, and line count was never the target.
- **Duplication:** unchanged. The 33 blocks left are all in files Phase 3 did not touch (section F).
- **No change outside `app/`:** no view, stylesheet or script changed in Phase 3.

---

## D. Regression report

**Full suite:**

| | End of Phase 2 (`c9e9abd0`) | End of Phase 3 (`873338d9`) |
|---|---|---|
| Passed | 4,254 | 4,484 |
| Failed | 0 | 0 |
| Skipped | 4 | 4 |
| Incomplete | 9 | 9 |
| Assertions | 93,450 | 94,389 |

The 230 extra tests are all Phase 3's: 3a 26, 3b 59, 3c 98, 3d 3, 3e 44. Each set was committed before its refactoring and passed on the unchanged code. Both runs used PHPUnit on the local SQLite test database.

**Coverage** (CI, pcov):
- End of Phase 2: lines 94.56%, methods 83.10%, classes 52.87%.
- End of Phase 3: lines 94.81% (24,893 of 26,254), methods 83.83%, classes 53.58%. Read from the coverage report of #548's CI run (48966008761), the close-out as it merged onto main; that run also counts what main gained meanwhile (the wording changes), so it is a little wider than Phase 3 alone.

**Checks on every Phase 3 PR:**
- the full suite;
- PHPStan, level 5;
- Pint.

CI (tests, MySQL migrations, the browser accessibility run and the build) runs on each PR when the ship queue merges main into it. Main has moved since these PRs were opened, so until then GitHub shows no CI run on #540 to #545.

**Defects, kept apart:**

| Kind | What | Where it stands |
|---|---|---|
| Already there | `SeminarVideoTest`'s "no eyJ" check fails now and then | Still open, reported in #530 |
| Already there, found in 3e | `StepWork::sendWaiting` stalls on steps of a switched-off platform | Reported, not changed (section F) |
| Already there, found in 3e | `VerificationService` leaves an identity protected after verification ends | Reported, not changed (section F) |
| Already there, found in 3a to 3e | Smaller ones: `HostDebtLedger`, `LicenceBatchEvents`, `GigPayments`, the licence page "(until )", and others | Listed in `PHASE_3_LOG.md`, section F |
| Caused by the refactoring | none found | |

**Mistakes in the new tests, caught before committing:**
- **3c:** a snapshot first held a random id and failed when tests ran together. It was written again from the unchanged code, with that one field masked.
- **3e:** a guessed wording and a guessed look-alike name were wrong. The tests were corrected to match the unchanged code, not the other way round.

**Tests edited, not just added:** none. Phase 3 changed no existing test.

---

## E. Security and performance report

**Security, measured:**

| Check | End of Phase 2 | End of Phase 3 |
|---|---|---|
| `composer audit` | no advisories | no advisories |
| `npm audit` | 0 vulnerabilities | 0 vulnerabilities |
| PHPStan level 5 | clean, 58 accepted errors | clean, 58 accepted errors |

- **No security rule changed.** Phase 3 changed no authorisation rule, middleware, route guard or validation.
- **Security paths pinned before they were touched:** webhook signatures and event shapes (3a, 3c), refusal pages (3c), the redirect safety rule against requests to private addresses (3e) and entitlement refusals (3e).
- **No security issue found in these files.** The 3e reviewers read `EnforceOidcRules`, `ResumeAuthorize`, `PlatformContext`, `LiveKit` and `SeminarRoomWebhookController` with security in mind.

**Security, unresolved:**
- **`TrustHosts`:** still undecided (Phase 2 report).
- **Verification protection:** an expired or suspended business keeps an active protected identity. Other businesses are still checked against it, so it can still flag them. This is a trust issue, not a data leak.
- **`LiveKit` webhooks:** a webhook token is accepted up to 300 seconds after it expires. That is safe because the room webhook records events idempotently; worth keeping in mind if that changes.

**Performance:**
- **No query changed.** No view, CSS or JS changed, so the built assets are the same as at the end of Phase 2.
- **Same claim as Phase 2:** "no measured regression". Query counts and response times were not measured.

---

## F. Remaining work register

Severity is my own judgement, from what each item would cost if left.

**P0, Critical:** none.

**P1, High:**
1. **`StepWork::sendWaiting` can stop sending process steps.**
   - **The defect:** steps for a platform that has been switched off for process steps stay "sending". `send()` skips them, so each one counts as unreachable. Three of them at the lowest ids end every minute's round before any other platform's steps are sent.
   - **Possible fix:** hand such steps back, or skip them when counting.
   - **Status:** checked in the code. Needs an owner decision because it changes behaviour.
2. **`TrustHosts` / host-header checking in production.** Needs the owner and the production proxy setup.
3. **`SeminarVideoTest`'s "eyJ" check fails now and then.** A flaky test on the video-token page can hide a real leak.

**P2, Medium:**
1. **Verification protection outlives verification.** `reconfirm()` protects the identity even when the result is expired, and `suspend()` and reinstating to expired never unprotect.
2. **`LicenceBatchEvents`: the partner share runs inside the paid-activation transaction.** A fault there rolls back a paid activation until Finance retries. Confirm this is intended.
3. **Coverage gaps named in 3e:**
   - `SsoPlatform`: 67%;
   - `GigPayments`: 76%, including the check that a checkout address is on Paystack;
   - `BrandingImages`: 84%.
4. **Laravel Cashier,** installed but unused (Phase 2 report).
5. **Real-time and outside services tested only with fakes** (Phase 2 report).

**P3, Low:**
1. **The four feature switches** (`GoalsFeature`, `InsightsFeature`, `RecommendationsFeature`, `BillingPageFeature`) onto `InfoDotFeature`. This was item 3 of the approved Phase 3 plan and is not yet done.
2. **The 91 "Improvement identified" files,** all at Medium or Low risk.
3. **Smaller defects listed in `PHASE_3_LOG.md`:**
   - **`HostDebtLedger`:** a malformed stamp is a 500, and a callback without `ticket_ref` clears the stored one.
   - **`GigPayments`:** a timeout wording says "nothing was moved" when the outcome is unknown.
   - **Licence page:** reads "(until )" for a purchase with no period end.
   - **`SsoPlatform`:** leaves an orphan OAuth client if the insert fails.
   - **`StepWork`:** a 2xx answer with an unknown status, and a 200 answer with no work.
   - **Smaller still:** the photo saved before the user row, and a palette PNG to WebP warning.
4. **Two em dashes in notice sentences** (3d), against the copy rules. A wording change for the owner.
5. **From the Phase 2 report, unchanged:**
   - **`welcome.blade.php`:** inline styles and size.
   - **The remaining duplication (33 blocks):** `solutions/index` with `topics/show`, `landing.js` with `tools.js`, and the backfill commands.
   - **Stylesheet:** grouping by area.
   - **Major upgrades:** each needs approval.

**Proposed Phase 4, for approval:**
1. **The P3 feature-switch item:** small and already approved.
2. **The 88 Medium-risk "Improvement identified" files,** tests first, by folder.
3. **The 1,065 "Not reviewed" files,** read by folder (Medium first, then Low). Most should end as "Reviewed - no change required". This is what the definition of done asks for.

The behaviour defects in P1 and P2 are separate from Phase 4. Each would be its own small fix, with a failing test first, once the owner decides.

---

## G. Final engineering assessment (interim)

Each verdict says what the evidence shows and where it stops. No scores are given: the brief forbids scores that are not measured.

| Area | Verdict | Evidence | Limit |
|---|---|---|---|
| **Maintainability** | Better, and no hotspots left | Highest method score: 99 (Phase 1) → 48 → 29. Files with a method scoring 30 or more: 17 → 11 → 0. Methods of 80 lines or more: 20 → 16 → 11 files. | 1,065 files not read; 91 known to need work; duplication unchanged at 33 blocks |
| **Security** | Not weakened | Audits clean; PHPStan accepted errors still 58; no access rule changed; security paths pinned before each change | `TrustHosts` undecided; verification protection outlives verification; no penetration test (out of scope) |
| **Performance** | No measured regression | No query, view, CSS or JS changed in Phase 3 | Query counts and response times not measured |
| **Reliability** | Holding, with one real risk found | 0 failures; 0 regressions found | Process steps can stop sending (P1); one flaky test; outside services tested with fakes |
| **Testability** | Better in the changed areas | 230 new tests, each written against the unchanged code; wording and documents pinned by snapshots | Lines 94.56% → 94.81%, methods 83.10% → 83.83% (CI); test count is not quality |
| **Architecture** | Same shape, clearer methods | Named steps inside existing classes; no new class, layer or framework in Phase 3 | Long files remain (`StepWork` 547 lines, `VerificationService` 543), though each method is now clear |
| **Scalability readiness** | Not assessed | | Needs load figures and query profiling, not refactoring |
