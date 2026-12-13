# InfoDot refactoring: Phase 5 close-out report

This report covers deliverables A to G of the brief (`INFODOT_CODEBASE_REFACTORING.md`, section 14). It follows `PHASE_4_CLOSE_OUT.md` and the Phase 5 interim report (`PHASE_5_INTERIM.md`), and uses the same tools and the same layout.

Phase 5 did the plan the owner approved on 2026-12-12 (Phase 4 report, section F): read every file nobody had read yet, Medium-risk first, then Low-risk and the files not yet rated. **Every file in the register has now been read**, which is what the definition of done (section 15) asks for. What is left is the list of defects found while reading (section F), each of which changes behaviour and so needs the owner.

**What was compared:**
- **End of Phase 4, the "before":** `c3c5efcd`, the 4m branch (PR #567) with its log.
- **End of Phase 5, the "after":** the 5k branch (PR #581). It is `c3c5efcd` plus the Phase 5 commits only:
  - #568: the Phase 4 report;
  - #570 to #575: 5a to 5f, the Medium-risk files;
  - #576: the interim report;
  - #577 to #581: 5g to 5k, the Low-risk files.

  There are no merges and no feature work in that range, so every difference below comes from the refactoring.

**How it was measured:**
- **Code:** `tools/measure.php` and `tools/duplicates.py`, the Phase 1 tools.
- **Checks:** PHPUnit, PHPStan, `composer audit` and `npm audit`.
- **Views, scripts and routes (5j, 5k):** read as they stand on main (`54fd6b9e`), because main has wording changes the stacked branches do not.

---

## A. Executive engineering report

**Condition at the start of Phase 5:**
- every test passed; PHPStan and code style were clean;
- 1,061 files had never been read: 222 Medium-risk, 820 Low-risk and 19 not yet rated.

**Improvements made.** In every step that changed code, the tests were written first, committed on their own, and passed on the unchanged code.

| Step | PR | Files | New tests | What changed |
|---|---|---|---|---|
| 5a middleware | #570 | 25 | 26 | 7 class descriptions |
| 5b controllers | #571 | 38 | 106 | 4 long methods split; one duplicated check named once (`SsoPlatformSession::signedInRecently()`) |
| 5c Points and Licensing | #572 | 27 | 88 | 3 long methods split |
| 5d commands, Jetstream and Fortify actions | #573 | 27 | 71 | 10 descriptions; 1 command split |
| 5e models, mails, policies, listeners | #574 | 47 | 47 | 4 descriptions |
| 5f remaining Medium-risk services | #575 | 58 | 178 | 3 long methods split; 1 description |
| 5g HTTP and console (Low) | #577 | 130 | 21 | 2 long methods split; 12 descriptions |
| 5h services, support, rules (Low) | #578 | 143 | 127 | 4 long methods split; 1 description |
| 5i the rest of `app/` (Low) | #579 | 143 | 0 | 14 descriptions |
| 5j Blade views | #580 | 392 | 0 | none: read for wording and logic |
| 5k scripts, stylesheets, routes | #581 | 31 | 0 | none |
| **Total** | | **1,061** | **664** | 17 long methods split; 49 descriptions |

The four delivery loops (points, entitlements, Connect events, process reminders) now read the same way: claim a row, send it, settle the answer.

**Deliberately not done:**
- **The defects found while reading** (section F). Each changes behaviour, so each needs the owner.
- **Wording people see.** Long dashes, "team" in customer copy and awkward sentences were recorded, not changed.
- **Code left whole on purpose,** where the order of the lines is the rule: `EcosystemRedeemController` (the order of checks is the security logic), `ConsolidateOfficialAccount` (a one-off destructive transaction), `SendNoticeEmail` (ordered guards), `LicenceLifecycle::rebalance()` (one locked transaction).
- **Unused code** (six components, Jetstream's API tokens page, `WebsocketStrategy`, and the Phase 4 list): reported, not removed.
- **`TrustHosts`:** not approved to change.

**Remaining technical debt** (section F):
- 4 files marked "Improvement identified": `TrustHosts` and three Low-risk files with one long method each;
- 31 repeated 8-line blocks, unchanged;
- logic in four templates.

**Outstanding risks:**
- **Behaviour defects** found while reading (section F), the most serious carried from Phase 3: process steps can stop sending.
- **Two flaky tests** (`SeminarVideoTest`, `AdminInfrastructureTest`).
- **Outside services tested only with fakes.**
- **Deploys.** One deploy (#539) lost SSH to the host during Phase 5 and stopped before changing anything; the next deploy carries it.

---

## B. File coverage report

The register (`REGISTER.csv`) lists 1,245 files, the same set as at the end of Phase 4. Statuses use the brief's own words (section 13).

| Status | End of Phase 4 | End of Phase 5 |
|---|---|---|
| Complete | 7 | 7 |
| Tests passed | 105 | 125 |
| Reviewed - no change required | 68 | 1,109 |
| Improvement identified | 4 | 4 |
| Not reviewed | 1,061 | **0** |

**Files reviewed:** 1,241 of 1,245 (99.7%), counting Complete, Tests passed and Reviewed together, up from 180. The other 4 have been read too; they stay "Improvement identified" (section F, P3.5 and P1.2).

**By risk:**

| Risk | Tests passed or Complete | Reviewed, no change | Improvement identified |
|---|---|---|---|
| High (41) | 25 | 16 | 0 |
| Medium (322) | 63 | 258 | 1 (`TrustHosts`) |
| Low (845) | 23 | 819 | 3 |
| Not yet rated (37) | 21 | 16 | 0 |

- **Why no change:** the register's `changes` column gives the reason for each file. Most read "none: described, readable, covered".
- **One view is gone from main:** `partials/home-hero-panel` was removed by a later homepage change; its row records that.
- **Excluded, with reasons:** unchanged from Phase 2 (generated and third-party code; migrations, config, factories and seeders inventoried as groups).
- **A correction:** the interim report's draft said 314 Medium-risk files; the register has 322. Corrected in #576.

---

## C. Refactoring report

**Measured before and after, per file.** The complexity score is the file's most complex method. The reasons and tests for each are in `PHASE_5_LOG.md`.

| File | Step | Highest complexity | Longest method (lines) |
|---|---|---|---|
| `AttachmentController` | 5b | 17 → 9 | 66 → 37 |
| `Api/Connect/PersonContextController` | 5b | 15 → 11 | 70 → 54 |
| `Admin/Platforms/InfrastructureController` | 5b | 19 → 14 | 60 → 48 |
| `BusinessProfileController` | 5b | 13 → 13 | 68 → 60 |
| `Points/RewardOutbox` | 5c | 11 → 8 | 54 → 39 |
| `Licensing/LicenceLifecycle` | 5c | 11 → 11 | 66 → 53 |
| `Licensing/LicenceReminders` | 5c | 14 → 9 | 62 → 48 |
| `Console/Commands/JourneyMailCheck` | 5d | 17 → 8 | 58 → 31 |
| `Platforms/EntitlementOutbox` | 5f | 14 → 9 | 71 → 44 |
| `Processes/StepNotices` | 5f | 18 → 10 | 79 → 53 |
| `Ops/OpsCheck` | 5f | 16 → 5 | 74 → 31 |
| `ContactController` | 5g | 7 → 7 | 63 → 39 |
| `Console/Commands/CaptureStoredReport` | 5g | 14 → 9 | 56 → 31 |
| `Connect/EventOutbox` | 5h | 14 → 14 | 64 → 51 |
| `Participation/ParticipationOutbox` | 5h | 12 → 11 | 58 → 49 |
| `Journey/ProcessInsights` | 5h | 26 → 12 | 89 → 45 |
| `Journey/ProcessRecommendations` | 5h | 18 → 16 | 68 → 54 |

**Across `app/` (796 files, both ends):**

| Measure | End of Phase 4 | End of Phase 5 |
|---|---|---|
| Files with a method scoring 20 or more | 26 | 25 |
| Files with a method scoring 15 or more | 85 | 78 |
| Files with a method of 80 lines or more | 7 | 6 |
| Files with a method of 60 lines or more | 36 | 24 |
| Files with a method of 50 lines or more | 71 | 60 |
| Classes with no description | 54 | 5 |
| Highest method score | 28 | 28 |
| Repeated 8-line blocks (app, views, scripts) | 31 | 31 |
| Lines of PHP | 78,403 | 78,999 |

- **Lines grew by 596**, almost all of it method signatures and descriptions for the new named steps and the 49 class descriptions.
- **The highest score (28) and the longest method (103 lines)** belong to code left whole on purpose: `ConsolidateOfficialAccount` and `EcosystemRedeemController`.
- **The six files with a method of 80 lines or more:** those two, `PagesController` (91, one ordered page table), and the three Low-risk files still marked "Improvement identified": `AnalyticsController` (94), `ImprovementService` (100) and `Console/Kernel` (85, the schedule).
- **The five classes still without a description:** `AppServiceProvider`, `Models/Steps`, `TrustHosts`, `UpdateUserProfileInformation` and `Console/Kernel`. All were read in earlier phases, and their code says what they do.
- **Repeated blocks:** unchanged at 31. The one duplicate removed in 5b was shorter than the tool's 8-line window.

---

## D. Regression report

**Full suite:**

| | End of Phase 4 (4m) | End of Phase 5 (5k) |
|---|---|---|
| Passed | 4,886 | 5,550 |
| Failed | 0 | 0 |
| Skipped | 4 | 4 |
| Incomplete | 9 | 9 |
| Assertions | 96,359 | 99,512 |

**The 664 extra tests** are all Phase 5's: 5a 26, 5b 106, 5c 88, 5d 71, 5e 47, 5f 178, 5g 21, 5h 127. Each set was written by an agent from a written brief, then run here against the unchanged code and committed on its own before anything changed. Where a first draft expected something the code does not do, the expectation was corrected to match the code, never the other way round.

**Tests edited, not just added:** none in the Phase 5 branches. While rebuilding the older stacked PR #540 on main (see "Shipping the stack" below), its wording snapshot was updated to main's newer wording; that is recorded on #540, not here.

**Coverage** (CI, pcov). No local coverage driver is installed, so the figures come from CI's coverage job:
- **End of Phase 3 and end of Phase 4:** still to be read from CI, as noted in those reports.
- **End of Phase 5:** COVERAGE_AFTER, from CI when the ship queue runs the stacked PRs.

**Checks on every Phase 5 PR that changed code:**
- the full suite;
- PHPStan level 5, staying at the 58 accepted errors (`tools/check-phpstan-baseline.sh`);
- Pint.

**Defects, kept apart:**

| Kind | What | Where it stands |
|---|---|---|
| Already there | `SeminarVideoTest`'s "no eyJ" check fails now and then | Still open |
| Already there | `AdminInfrastructureTest` minute boundary | Still open |
| Already there, found in Phase 5 | About sixty behaviour defects and wording issues | Section F; none fixed |
| Caused by the refactoring | None found | |

**Shipping the stack during Phase 5:**
- **Squash merges.** Main squash-merges each PR, so a stacked PR's old merge base goes stale. The ship queue's restack step now rebuilds such a PR as main plus its own commits, runs the suite, and records the result as a merge, so nothing is force-pushed. It did this for #536, #537 and #539 without help.
- **#540 needed a hand.** Phase 3c had split `PlatformRefusal`, and main had since changed two of its sentences (#556, #566, the owner's "no free" wording). The split was kept with main's sentences, and the wording snapshot was updated to match; its suite passed (4,454).
- **One deploy failed.** #539's deploy timed out reaching the host by SSH, after a good backup and before changing anything. The live site stayed on #537 and answered normally. The next deploy (#540, backup first) carries #539.

---

## E. Security and performance report

**Security, measured:**

| Check | End of Phase 4 | End of Phase 5 |
|---|---|---|
| `composer audit` | no advisories | no advisories |
| `npm audit` | 0 vulnerabilities | 0 vulnerabilities |
| PHPStan level 5 | clean, 58 accepted errors | clean, 58 accepted errors |

**What did not change:**
- No authorisation rule, middleware or route guard changed. Splits kept every check in the same order, and the pin tests cover the orders that matter (the contact form's refusals, the outboxes' claims and answers, the team policy for every role).
- No validation rule changed. The contact form's rules moved into `rules()` unchanged.

**Security paths pinned in Phase 5:**
- every team ability for every role, and the personal workspace (5e);
- the middleware: the exact CSRF exceptions, sign-in redirects, platform entitlement warnings, no proxy trusted and no cookie left unencrypted (5a);
- the attachment stream's range and headers (5b);
- the contact form's spam, rate-limit and duplicate checks, in order (5g);
- how a platform sign-in is recorded (5e).

**Read in 5k:** the eight API routes with no auth middleware are callbacks from Dot.Finance, LiveKit and the platforms; each checks a signature or a shared secret in its controller. The private broadcast channel lets a person listen only to their own; the old `question` channel authorises nobody. All 50 unescaped outputs in the views were checked: none prints a person's own text unescaped.

**Security-relevant findings, not fixed:**
- **No proxy is trusted** (5a). That is right while the site is served straight by its own web server; if a proxy or CDN is ever put in front, rate limits and logs would see the proxy's address.
- **Process reminders to Dot.Notify are signed with an empty key** when the secret is missing (5f).
- **A platform sign-in is recorded** for an account that does not exist or a switched-off platform (5e).
- **Queued Connect events still go out** after Connect is switched off (5h).
- **The participation outbox does not claim rows,** so two overlapping runs can send an event twice; Dot.Memory removes repeats (5h).
- **Still undecided:** `TrustHosts`, the review-queue order (4c) and the verification-protection item (Phase 3).

**Performance:**
- **No query changed.** Splits moved code into methods without adding queries; the outbox claims and reads are the same statements.
- **No asset change for visitors:** no view, script or stylesheet changed in Phase 5.
- **Not measured:** query counts and response times, as in earlier phases. The claim stays "no measured regression".

---

## F. Remaining work register

Severity is my own judgement, from what each item would cost if left. Items found in Phase 5 are marked with their step; the rest carry over. The full list, with every detail, is in `PHASE_5_LOG.md`.

**P0, Critical:** none.

**P1, High:**
1. **Process steps can stop sending** (Phase 3). Needs an owner decision.
2. **`TrustHosts`.** Host-header checking in production is off. Needs the owner and the production setup. Related: no proxy is trusted (5a), which is right only while nothing sits in front of the site.
3. **Two flaky tests:** `SeminarVideoTest` and `AdminInfrastructureTest`.
4. **Deploy reliability.** One SSH timeout to the host in Phase 5. Watch whether it recurs.

**P2, Medium (new in Phase 5):**
1. **Things that quietly go wrong:**
   - a licence reminder to an owner with no email is recorded as sent (5c);
   - an unknown security notice kind sends the "two-factor turned off" email (5e);
   - the account-closed email skips its name clean-up (5e; Blade still escapes it);
   - process reminders are sent with an empty secret, and a step due today gets neither reminder (5f);
   - a support enquiry with no mailbox is never retried once a mailbox is set (5f);
   - Dot.Forms forms could never be linked if Dot.Forms sends real uuids (5f);
   - a bad mention fails part-way, after earlier mentions were already told (5f);
   - queued Connect events go out after Connect is switched off (5h);
   - the participation outbox can send twice, and three busy answers from Memory stop the run (5h);
   - `licence:report` creates rows though it is a report (5d).
2. **Checks in the wrong order or missing:**
   - the gig board validates before its visibility check (5b);
   - ending a business relationship does not check its status (5b);
   - the invite "already in company" check is case-sensitive (5d);
   - a failed invite leaves its onboarding step behind, and a dead join link fires `AddingTeamMember` (5d);
   - a platform sign-in is recorded for a missing account or switched-off platform (5e).
3. **From Phase 4, unchanged:** the review-queue order, `PartnerCommission` without a status, the misspelt foreign keys, `DemoRemover` leftovers, `SafeFetcher` mistakes, the "Active for selected people" label.
4. **From Phase 3, unchanged:** verification protection outlives verification; the partner share inside the paid-activation transaction; the coverage gaps; Laravel Cashier installed but unused; outside services tested only with fakes.

**P3, Low (new in Phase 5 unless marked):**
1. **Wording people see** (the owner's writing rules):
   - long dashes in visible text in 22 views (5j) and four messages from controllers (5b);
   - "team" in customer copy: the contact form ("Choose a team"), three booking pages ("Only your team sees this"), the business inbox and the About page (5j);
   - "renew with 1 licences" (5c); "Step 2, vAT return filed" and gaps such as "is in  and sells  to" in the journey (5h); security notices that end "...stopped working on 12 December 2026." (5e);
   - "Manage your notifications" under emails that cannot be switched off (5e);
   - the contact form gives one message for "too quick" and "too many links", and its length errors use Laravel's wording (5g);
   - `ops:check` joins three long names to their counts (5f);
   - banner and reminder dates in UTC (5c).
2. **Logic in templates** (5j): a database query in `solutions/view`; `@php` blocks of 83 lines in the navigation menu, 45 in business tools and 35 in the FAQs.
3. **Unused code:** six components and Jetstream's `api/index` (5j), `WebsocketStrategy` (5h), the sample `inspire` command (5k), and the Phase 4 list.
4. **Three Low-risk files with one long method each,** unchanged: `AnalyticsController` (94), `ImprovementService` (100), `Console/Kernel` (85).
5. **Repeated blocks (31),** unchanged.
6. **`tests/Js` is not run by CI** (4l), unchanged.
7. **Smaller logic issues:** `Money` with an empty or lower-case currency, `PlatformCategories::primary()` with a collection, `participation.enabled` needing exactly `true`, a rule with an empty reason claiming a process, and the rest in the log.

**Proposed next, for approval:**
1. **Fix the defects, smallest first, each with a failing test.** The brief keeps behaviour unchanged while refactoring, so this is a separate run of small fixes once the owner decides. The quickest to settle are the wording items (P3.1), which need only the owner's words, and the quiet failures in P2.1.
2. **The remaining refactoring, alongside:** the three long methods (P3.4); moving the solution view's query and the navigation menu's `@php` block into their controllers, tests first (P3.2); and the repeated blocks where a shared piece is clearly the same rule.
3. **Removing unused code** (P3.3), once the owner agrees nothing outside the app relies on it.

---

## G. Final engineering assessment

Each verdict says what the evidence shows and where it stops. No scores are given: the brief forbids scores that are not measured.

| Area | Verdict | Evidence | Limit |
|---|---|---|---|
| **Maintainability** | Better, and fully read | Not reviewed: 1,061 → 0. Classes with no description: 54 → 5. Files with a method of 60 lines or more: 36 → 24. 17 long methods split into named steps; the four delivery loops read alike. | 4 files still "Improvement identified"; 31 repeated blocks; logic in four templates |
| **Security** | Not weakened | Audits clean. PHPStan accepted errors still 58. No guard, rule or middleware changed. Team abilities, middleware, the contact form's checks and the attachment stream pinned. Unguarded API routes each verify a signature. | `TrustHosts` undecided; reminders signed with an empty key; no penetration test (out of scope) |
| **Performance** | No measured regression | No query changed; no asset changed | Query counts and response times not measured |
| **Reliability** | Holding | 0 failures; 0 regressions found; every split covered by tests written first | Process steps can stop sending (P1); quiet failures in P2.1; two flaky tests; outside services tested with fakes |
| **Testability** | Better | 664 new tests against the unchanged code: 4,886 → 5,550 passing | Coverage figure still to come from CI; `tests/Js` not in CI; test count is not quality |
| **Architecture** | Same shape, smaller pieces | Named steps inside existing classes; one shared check (`signedInRecently`); no new layer or framework | Templates that query the database |
| **Scalability readiness** | Not assessed | | Needs load figures and query profiling, not refactoring |

The refactoring brief's reading work is complete: every file in the register has been read and has a recorded outcome. What remains is decisions for the owner: the defects in section F, and whether to remove the unused code.
