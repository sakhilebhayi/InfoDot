# InfoDot refactoring: Phase 4 close-out report

This report covers deliverables A to G of the brief (`INFODOT_CODEBASE_REFACTORING.md`, section 14). It follows `PHASE_3_CLOSE_OUT.md` and uses the same tools and the same layout.

**This is an interim report, not the final one.** Phase 4 did the plan the owner approved on 2026-12-12 (Phase 3 report, section F):
- the four feature switches now use `InfoDotFeature`;
- every Medium-risk file marked "Improvement identified" was worked through, apart from `TrustHosts`, which is not approved to change;
- the four large shared files were split: the web routes, the header stylesheet, the form controls script and the homepage view.

The definition of done (section 15) still asks for every relevant file to be read, and 1,061 files are "Not reviewed". Section F proposes what comes next.

**What was compared:**
- **End of Phase 3, the "before":** `873338d9`, the 3e branch (PR #545). Measured again for this report, the figures match the Phase 3 report exactly, so both ends were measured the same way.
- **End of Phase 4, the "after":** the 4m branch (PR #567) with its log. It is `873338d9` plus the Phase 4 commits only:
  - #548: the Phase 3 report;
  - #550 to #555: 4a to 4e;
  - #557: 4f;
  - #559: 4g;
  - #561: 4h;
  - #562 to #565: 4i to 4l;
  - #567: 4m.

  There are no merges and no feature work in that range, so every difference below comes from the refactoring.

**How it was measured:**
- **Code:** `tools/measure.php` and `tools/duplicates.py`, the Phase 1 tools.
- **Checks:** PHPUnit, PHPStan, `composer audit` and `npm audit`.
- **The four file splits:** new checks, each committed before its split (section D).

---

## A. Executive engineering report

**Condition at the start of Phase 4:**
- every test passed;
- PHPStan and code style were clean;
- no method in `app/` scored 30 or more.

The work left was breadth rather than hotspots:
- 88 Medium-risk files marked "Improvement identified", most of them for low coverage rather than tangled code;
- four large shared files (`routes/web.php` 801 lines, `controls.js` 559, `shell.css` 351, `welcome.blade.php` 258);
- the four feature switches that still read their own row.

**Improvements made.** Each step's tests were written first, committed on their own, and passed on the unchanged code.

| Step | PR | What changed |
|---|---|---|
| 4a | #550 | The four feature switches extend `InfoDotFeature` (36 → 20 lines each) |
| 4b | #551 | Eleven console commands the scheduler runs, at 0% coverage, now tested; one ordered one-off command left whole |
| 4c | #552 | Four long controller methods split into named steps; four controllers reviewed |
| 4d | #554 | Platform services: a check written twice named once; the catalogue row's decisions named |
| 4e | #555 | Booking: one day of opening hours and the waiting-requests cap get their own methods |
| 4f | #557 | `app/Support`: four long methods split (web addresses, branding colours, template drafts, platform search) |
| 4g | #559 | Eight single services: six split, the address-safety guard and the platform registry left whole |
| 4h | #561 | 37 small models, a model trait and four mails: relations, casts, defaults and wording now tested |
| 4i | #562 | `FortifyServiceProvider`'s 83-line setup split into three; `SolutionImprovements` tested (it was 30%) |
| 4j | #563 | `routes/web.php` split into seven topic files, route table identical |
| 4k | #564 | `shell.css` split into six section files, built stylesheet identical |
| 4l | #565 | `controls.js` split into one module per control, what Alpine receives identical |
| 4m | #567 | The homepage's seven sections into partials, rendered page identical apart from indentation |

**Deliberately not done:**
- **The behaviour defects found while reading** (section F). Each one changes behaviour, so it needs the owner.
- **Code left whole on purpose.** Each of these is an ordered list where reading top to bottom is how the order is checked:
  - `ConsolidateOfficialAccount`, a one-off destructive transaction;
  - `EcosystemRedeemController`, where the order of checks is the security logic;
  - `SafeFetcher::vet()`, the guard against private addresses;
  - `Connect/Registry::all()`, the contract other platforms read;
  - the wording tables (`CompanyCatalogue::why()`, `PlatformNotices::describe()`).
- **`TrustHosts`:** not approved to change.
- **The homepage's own database queries:** moving them into a class is more than a split.

**Remaining technical debt** (section F):
- 4 files marked "Improvement identified": `TrustHosts` plus three Low-risk files with one long method each;
- 1,061 files not read;
- 31 repeated blocks.

**Outstanding risks:**
- **Behaviour defects found while reading:** the most serious is from Phase 3 (process steps can stop sending).
- **Two flaky tests** (`SeminarVideoTest`, `AdminInfrastructureTest`).
- **Outside services still tested only with fakes.**
- **Wording on the live homepage:** it says InfoDot is free, against the owner's rule.

---

## B. File coverage report

The register (`REGISTER.csv`) lists 1,245 files, the same set as at the end of Phase 3. Statuses use the brief's own words (section 13).

| Status | End of Phase 3 | End of Phase 4 |
|---|---|---|
| Complete | 1 | 7 |
| Tests passed | 70 | 105 |
| Reviewed - no change required | 18 | 68 |
| Improvement identified | 91 | 4 |
| Not reviewed | 1,065 | 1,061 |

**Files reviewed:** 180 of 1,245 (14%), counting Complete, Tests passed and Reviewed together. That is up from 89.

**By risk:**

| Risk | Not reviewed | Improvement identified | Reviewed |
|---|---|---|---|
| High | 0 | 0 | 41 (unchanged) |
| Medium | 222 (unchanged) | 1, from 88 | 99, from 12 |
| Low | 820 | 3 | 22 |
| Not yet rated | 19 (from 23) | 0 | 18 (from 14) |

- **The 87 Medium files that left "Improvement identified":**
  - 31 changed and now "Tests passed";
  - 50 read and found to need no change, most of them small models and services that needed tests, not changes;
  - 6 "Complete".
- **Why no change:** the register's `changes` column gives the reason for each file.
- **Excluded, with reasons:** unchanged from Phase 2 (generated and third-party code; migrations, config, factories and seeders inventoried as groups).

Phase 4 finished the "Improvement identified" list at Medium risk. It did not start on the 222 Medium-risk files nobody has read yet.

---

## C. Refactoring report

**Measured before and after, per file.** The complexity score is the file's most complex method. The reasons and tests for each are in `PHASE_4_LOG.md`.

| File | Step | Highest complexity | Longest method (lines) |
|---|---|---|---|
| `TemplateReviewController` | 4c | 28 → 18 | 64 → 23 |
| `BusinessAppointmentsController` | 4c | 23 → 13 | 57 → 37 |
| `Onboarding/BusinessController` | 4c | 16 → 13 | 80 → 78 |
| `PagesController` | 4c | 24 → 21 | 88 → 91 |
| `Platforms/CompanyCatalogue` | 4d | `row()` 25 → 13 | |
| `Booking/BookingSchedule` | 4e | 20 → 15 | 58 → 42 |
| `Booking/Bookings` | 4e | 20 → 17 | 85 → 75 |
| `Capture/WebAddress` | 4f | 21 → 10 | 35 → 28 |
| `Branding/PlatformBrandingView` | 4f | 27 → 15 | 39 → 32 |
| `Processes/TemplateDrafts` | 4f | 27 → 11 | 47 → 31 |
| `PlatformSearch` | 4f | 27 → 12 | 81 → 26 |
| `Onboarding/WebsiteExtractor` | 4g | 29 → 18 | 56 → 38 |
| `Participation/ParticipationClient` | 4g | 25 → 14 | 33 → 33 |
| `Library/CandidateFeed` | 4g | 25 → 18 | 34 → 34 |
| `Journey/Journey` | 4g | 22 → 14 | 62 → 39 |
| `Growth/Acquisition` | 4g | 21 → 12 | 26 → 25 |
| `Demo/DemoRemover` | 4g | 21 → 17 | 70 → 49 |
| `FortifyServiceProvider` | 4i | 6 → 4 | 83 → 21 |

Two figures went up a little:
- **`PagesController`:** its longest method grew by three lines, a named value and its comment, so that a condition written twice is written once.
- **`Onboarding/BusinessController`:** its longest method barely moved. The change there was a guard written four times and a step written six times, each now written once.

**The four large files:**

| File | Before | After | How it was checked |
|---|---|---|---|
| `routes/web.php` | 801 lines | 26, loading 7 files from `routes/web/` | All 556 routes compared in order: same methods, addresses, names, actions, middleware and patterns |
| `resources/css/shell.css` | 351 lines | 16, importing 6 files from `resources/css/shell/` | The built stylesheet is the same file, byte for byte |
| `resources/js/controls.js` | 559 lines | 15, registering 3 modules from `resources/js/controls/` | What Alpine receives is the same; 14 browser tests pass |
| `resources/views/welcome.blade.php` | 258 lines | 81, including 7 partials from `resources/views/partials/home/` | The rendered page is the same 649 lines, for a visitor and a signed-in person, apart from indentation |

**Why the changes were needed:**
- **Coverage.** Most of the 88 files were flagged for low coverage, not tangled code: models, mails and commands that nothing tested. 4b, 4h and 4i fixed that with tests and almost no code change.
- **Named steps.** The long methods (4c to 4g, 4i) now call named steps in the same order, as in Phase 3. Where a rule was written twice, it is now written once.
- **The four large files** were each edited by many changes at once, so every change touched the same long file. Each is now split by topic, in the order it always had. A change to the booking routes or the date picker no longer touches the rest.

**Whole codebase** (`app/`):

| | End of Phase 3 | End of Phase 4 |
|---|---|---|
| PHP files | 796 | 796 |
| Lines | 78,083 | 78,403 |
| Methods | 3,945 | 3,980 |
| Median of each file's highest complexity | 4 | 4 |
| 90th percentile | 16 | 15 |
| Files with a method scoring 20 or more | 40 | 26 |
| Files with a method scoring 30 or more | 0 | 0 |
| Highest score anywhere | 29 | 28 |
| Files with a method of 80 lines or more | 11 | 7 |
| Longest method anywhere (lines) | 103 | 103 |
| Repeated 8-line blocks across files (with views and scripts) | 33 | 31 |

**What the numbers show:**
- **Size:** Phase 4 added 320 lines and 35 methods to `app/`. That is the cost of named steps.
- **Longest method:** still 103 lines, `EcosystemRedeemController::redeem`. It was left whole on purpose: the order of its checks is the security logic.
- **Duplication:** 4a removed two blocks, the feature switches' readers. The 31 left are listed in section F.

---

## D. Regression report

**Full suite:**

| | End of Phase 3 (`873338d9`) | End of Phase 4 (4m) |
|---|---|---|
| Passed | 4,484 | 4,886 |
| Failed | 0 | 0 |
| Skipped | 4 | 4 |
| Incomplete | 9 | 9 |
| Assertions | 94,389 | 96,359 |

**The 402 extra tests** are all Phase 4's, and each set was committed before its change and passed on the unchanged code:
- 4a: 8; 4b: 9; 4c: 50; 4d: 6; 4e: 4;
- 4f: 29; 4g: 195, counting their data sets; 4h: 66; 4i: 35.

Eight sets were written by separate agents from a written brief, then run here against the unchanged code before anything else changed.

**The four file splits were checked by comparing outputs, not by new tests.** Each check was committed on its own before its split:

| Split | Check | Result |
|---|---|---|
| 4j | `tools/route_table.php`: every route in order, closures named by their own code | Identical, 556 routes. `route:cache` still works as the deploy runs it. |
| 4k | `vite build` before and after | The same stylesheet, byte for byte (`app-DaKKuFW1.css`) |
| 4l | `tools/alpine_controls_dump.mjs`: what Alpine receives | Identical. `tests/Js` 7 passed. Browser specs F, H and I in Chromium: 14 passed. |
| 4m | `tools/render_homepage.php`: `/` on an in-memory database | The same 649 lines, differing only in leading indentation. The page has no `<pre>` or `<textarea>`. |

**Tests edited, not just added: four.** Each reads a file's text, so each now reads it through a helper that rejoins the split. Each edit was committed on its own and passed on the unsplit file:
- `R52ShellTest` and `MotionTokensTest` read `shell.css` (`Tests\Support\ShellCss`);
- `HomepageStoryTest` and `PublicDesignR57Test` read the homepage view (`Tests\Support\HomepageSource`).

`PublicDesignR57Test` was found only by the full suite after the split, because it scans top-level views only. Its fix was then committed ahead of the split like the others.

**Coverage** (CI, pcov). No local coverage driver is installed, so both figures come from CI's coverage job:
- **End of Phase 3:** still to be read from CI, as noted in `PHASE_3_CLOSE_OUT.md`.
- **End of Phase 4:** COVERAGE_AFTER.

The stacked Phase 4 PRs get their CI run when the ship queue merges main into them.

**Checks on every Phase 4 PR:**
- the full suite;
- PHPStan level 5, staying at the 58 accepted errors;
- Pint.

**Defects, kept apart:**

| Kind | What | Where it stands |
|---|---|---|
| Already there | `SeminarVideoTest`'s "no eyJ" check fails now and then | Still open |
| Already there | `AdminInfrastructureTest` fails when a minute boundary falls between two `now()` calls | Seen on #530's CI and passed on re-run. Fix: freeze the clock in the test. |
| Already there, found in 4c to 4m | About forty behaviour defects and wording issues | Listed in section F; none fixed |
| Caused by the refactoring | None found | |

**Mistakes made and caught during the work:**
- **An outside request (4g).** A test agent's first draft of the `SafeFetcher` pins sent one real request to a documentation address (203.0.114.10). It made no DNS lookup and timed out, and nothing reached a real service. The file now blocks any request that is not faked.
- **A truncated register (4g).** A register edit with Python's `DictWriter` cut the file short, because some rows have more fields than the header. It was restored from git, and all edits since use plain rows.
- **Wrong expectations (4c to 4i).** Several first-draft expectations were wrong. Each was corrected to match the unchanged code, never the other way round.

---

## E. Security and performance report

**Security, measured:**

| Check | End of Phase 3 | End of Phase 4 |
|---|---|---|
| `composer audit` | no advisories | no advisories |
| `npm audit` | 0 vulnerabilities | 0 vulnerabilities |
| PHPStan level 5 | clean, 58 accepted errors | clean, 58 accepted errors |

**What did not change:**
- No authorisation rule, middleware or route guard changed. The route table comparison in 4j shows every route kept its middleware.
- No validation rule changed.

**Security paths pinned before they were touched:**
- the sign-in check: a wrong password never mentions a suspension (4i);
- both sign-in rate limits (4i);
- the address-safety guard, every refusal in order (4g);
- the ecosystem sign-in redeem (4c, reviewed);
- web-address cleaning (4f).

**Security-relevant findings, not fixed:**
- **`SafeFetcher` and ports:** it does not tie the port to the scheme, for example `https://host:80/`. It still only reaches ports 80 and 443 on a checked public address.
- **`SafeFetcherTest` and real requests:** this existing test did not block requests that were not faked. The new pin test does.
- **Review queues:** they check the form before checking that the person is a reviewer, so a non-reviewer can tell the page exists (4c).
- **Solution improvements:** the review actions do not re-check that the person can still see the solution (4i). They rely on the proposal belonging to it and on the service's own checks.
- **Still undecided:** `TrustHosts` and the Phase 3 verification-protection item.

**Performance:**
- **No query changed.** The homepage still runs the same six queries, now from a smaller view.
- **No asset change for visitors:**
  - the built stylesheet is byte-identical (4k);
  - the form controls are the same code, bundled as before (4l).
- **Not measured:** query counts and response times, the same as in Phases 2 and 3. The claim stays "no measured regression".

---

## F. Remaining work register

Severity is my own judgement, from what each item would cost if left. Items found in Phase 4 are new; the rest carry over.

**P0, Critical:** none.

**P1, High:**
1. **Process steps can stop sending** (Phase 3, P1.1). `StepWork::sendWaiting` can stall on steps of a switched-off platform. It needs an owner decision.
2. **`TrustHosts`, host-header checking in production.** It needs the owner and the production proxy setup.
3. **Two flaky tests:** `SeminarVideoTest`'s "eyJ" check, and `AdminInfrastructureTest`'s minute boundary.

**P2, Medium (new in Phase 4 unless marked):**
1. **The homepage says InfoDot is free**, against the owner's rule. It does so in the hero ("Free for now. Paid plans are on the way, so set your business up while it costs nothing.") and in the phone join bar ("Free for now"). Wording for the owner.
2. **Review queues check the form before checking the reviewer** (4c). A non-reviewer learns the page exists.
3. **`PartnerCommission::create()` without a status** returns a model with no status, so `isPayable()` reads false until it is reloaded (4h).
4. **Missing foreign keys.** The `files`, `objects` and `folders` migrations spell `constrained` as `contrained`, so those columns have no foreign key (4h). A fix is a new migration.
5. **`DemoRemover` leaves rows behind** (4g):
   - it clears `password_reset_tokens`, a table this app does not have, so reset tokens are left;
   - a record registered under two spellings, or by its morph alias, leaves polymorphic rows behind;
   - a real person's mention on demo content is deleted without being reported.
6. **`SafeFetcher` mistakes** (4g):
   - it refuses real domains such as `cafe.de` as "not a web address";
   - it reports every failure as "did not answer in time".
7. **A platform being got ready can read "Active for selected people"** (4d).
8. **From Phase 3, unchanged:**
   - verification protection outlives verification;
   - the partner share runs inside the paid-activation transaction;
   - the `SsoPlatform`, `GigPayments` and `BrandingImages` coverage gaps;
   - Laravel Cashier, installed but unused;
   - outside services tested only with fakes.

**P3, Low (new in Phase 4 unless marked):**
1. **Visible wording and display:**
   - **Error messages that name a field by its code,** such as "The selected form.target is invalid." (4i).
   - **"Saved" with nothing saved** (4c).
   - **"Blocked 00:00 to 00:00"** in the calendar (4c).
   - **An enquiry with no subject** gets a subject like "Billing and payments: Billing and payments" (4h).
   - **A website in another script** is shown back in its `xn--` form (4f).
   - **Typed email addresses in staff emails** carry a hidden character after `@` (4h).
   - **The "Manage your notifications" link** appears twice in the journey email (4h).
2. **Smaller logic issues:**
   - **Calendar:** the month view at the two-year edges (4c).
   - **Onboarding:** draft imports left behind (4c).
   - **Search:** `%` and `_` act as wildcards (4c).
   - **The catalogue:** long slugs, and the "from" price across currencies (4d).
   - **`WebsiteExtractor`:** spacing, numeric postal codes and `0` values (4g).
   - **Platform search:** takes five rows, then drops the bad ones (4f).
   - **`SolutionImprovements`:** closed proposals take places in the author's list of 20 (4i).
   - **`BusinessPack::lines()`:** drops a line that is exactly `0` (4h).
   - **`SolutionRecommendation` and `SolutionConfirmation`:** they disagree on visibility (4h).
3. **Dead or broken code that nothing calls** (4h):
   - `Associates::user()` points at a table that does not exist;
   - `RelatesToTeams::forCurrentTeam()`;
   - `File::sizeForHumans()`;
   - about 30 relations listed in the 4h log.
4. **`tests/Js` is not run by CI** (4l). It runs only by hand.
5. **Three Low-risk files with one long method each:**
   - `AnalyticsController` (94 lines);
   - `ImprovementService` (100);
   - `Console/Kernel` (85).
6. **Repeated blocks (31):**
   - `solutions/index` with `topics/show`;
   - `AddTeamMember` with `InviteTeamMember`;
   - `Moderators` with `PlatformAdministrators`;
   - `landing.js` with `tools.js`;
   - the backfill and points-digest commands;
   - the question and solution views.
7. **The homepage's own queries.** They could move from the view into a class the route calls, so they can be tested on their own.
8. **From earlier phases, unchanged:**
   - two em dashes in notice sentences (3d);
   - the smaller Phase 3 defects;
   - major upgrades, each needing approval.

**Proposed Phase 5, for approval:**
1. **Read the 222 Medium-risk "Not reviewed" files, by folder.**
   - Tests go first wherever a change is made, as in Phase 4.
   - Most should end as "Reviewed - no change required".
2. **Then the 820 Low-risk files, and the 19 not yet rated, by folder.**
   - Many are views, models and small classes, and can be read in large batches.
   - This is what the definition of done asks for.
3. **Alongside, the three Low-risk long methods and the repeated blocks**, where a shared piece is clearly the same rule.

The behaviour defects in P1 to P3 are separate from Phase 5. Each would be its own small fix, with a failing test first, once the owner decides. The homepage wording (P2.1) and the review-queue order (P2.2) are the quickest to settle.

---

## G. Final engineering assessment (interim)

Each verdict says what the evidence shows and where it stops. No scores are given: the brief forbids scores that are not measured.

| Area | Verdict | Evidence | Limit |
|---|---|---|---|
| **Maintainability** | Better, and the known list is finished at Medium risk | Medium "Improvement identified": 88 → 1 (`TrustHosts`). Files with a method scoring 20 or more: 40 → 26. Methods of 80 lines or more: 11 → 7 files. The four largest shared files split by topic. | 1,061 files not read; 31 repeated blocks |
| **Security** | Not weakened | Audits clean. PHPStan accepted errors still 58. Route table identical, middleware included. Sign-in, rate limits and the address guard pinned before change. | `TrustHosts` undecided; review-queue order; no penetration test (out of scope) |
| **Performance** | No measured regression | No query changed; built stylesheet byte-identical; same control code | Query counts and response times not measured |
| **Reliability** | Holding | 0 failures; 0 regressions found; the four splits checked by comparing outputs | Process steps can stop sending (P1); two flaky tests; outside services tested with fakes |
| **Testability** | Better | 402 new tests against the unchanged code. 41 models and mails tested for the first time. Four reusable output checks (`route_table`, `alpine_controls_dump`, `render_homepage`, the CSS split tools). | Coverage figure still to come from CI; `tests/Js` not in CI; test count is not quality |
| **Architecture** | Same shape, smaller pieces | Named steps inside existing classes. Routes, header styles, form controls and homepage split by topic. No new layer or framework. | The homepage still queries the database from its view |
| **Scalability readiness** | Not assessed | | Needs load figures and query profiling, not refactoring |
