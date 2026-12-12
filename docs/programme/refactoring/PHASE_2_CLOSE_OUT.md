# InfoDot refactoring: Phase 2 close-out report

Brief `INFODOT_CODEBASE_REFACTORING.md`, section 14, deliverables A to G.

**This is an interim report, not the final one.** The brief's definition of done (section 15) asks for every relevant file to be reviewed. Phase 2 worked through the riskiest files in the order the owner approved, and 1,076 files in the register are still "Not reviewed". The initiative is therefore not finished. Section F proposes what comes next.

**What was compared:**
- **Before:** the Phase 1 baseline, main `12383c45`, 2026-12-11.
- **After:** `c9e9abd0`, the head of the 2k branch (PR #535). It holds every Phase 2 PR (#520 to #535), merged with main as of 2026-12-11 evening.
- **Feature work in between:** main also took feature work in that time: commercial readiness C4 to C9, data capture phases 5 to 7, journey phases E and F, and the homepage (#528, #532). So whole-codebase figures mix refactoring with growth. The per-file table in section C shows the refactoring on its own.

**How it was measured:**
- with the Phase 1 tools: `tools/measure.php` and `tools/duplicates.py`;
- with PHPUnit, PHPStan, `composer audit`, `npm audit` and the Vite build.

Both sides were re-measured with the same tools on the same machine. The Phase 1 document gives a median complexity of 5 and a 90th percentile of 17; measured again the same way they are 4 and 16. This report uses the re-measured pair for both sides.

---

## A. Executive engineering report

**Initial condition** (Phase 1):
- every test passed;
- line coverage was 93.4%;
- code style and PHPStan were clean;
- no package had a known vulnerability;
- duplication was low.

The debt sat in about 40 files:
- a navigation class whose decision method scored 99;
- six services of 500 to 1,100 lines, with methods scoring 30 to 50;
- a 248-line `AppServiceProvider::boot()`;
- 61 repeated 8-line blocks;
- a 15,067-line stylesheet;
- six views over 330 lines;
- inline styles in 11 views.

A rewrite was neither needed nor justified.

**Major problems found:**
- The navigation area and breadcrumbs were one 99-branch method. Adding a page meant editing a long `match` in two places.
- Money and access logic (seminars, entitlements, gigs, attachments) sat in long methods with several jobs each. These are the riskiest places to change.
- Notice wording for every in-app notice lived inside the class that delivers notices.
- Four copies of the same feature-switch reader, and two copies of the points delivery loop.
- An unused MySQL full-text trait (`app/Models/Search.php`).

**Improvements made** (PRs #520 to #535, one per step, each with tests first where coverage was thin):

| Step | PR | What changed |
|---|---|---|
| 2a | #520 | Removed the unused trait; one shared feature-switch reader (`InfoDotFeature`) and one mail helper (`DeliverableMail`); a flaky workspace test fixed |
| 2b | #521 | `NavSection` as route-to-area and breadcrumb tables (complexity 99 to 4) |
| 2c | #522 | `AppServiceProvider::boot()` split into named steps, in the same order (248-line method to 41) |
| 2d | #523 | `ProcessService` split into drafts, runs and upkeep |
| 2e | #524 | `GigBoard` split into rules, money and disputes |
| 2f | #525 | Notice wording moved out of `InAppNotices` into `NoticeWords` |
| 2g | #526, #527 | `AttachmentService` access rules and `TeamMediaService` broken into steps |
| 2h | #529, #530 | `SeminarService` split into five classes; `Entitlements` broken into steps |
| 2i | #531 | Every inline style out of 11 views |
| 2j | #533 | Six long views into 61 partials |
| 2k | #535 | The 15,067-line stylesheet into 43 section files, built byte-identical |

**Deliberately not done:**
- **Laravel Cashier removal:** it is a dependency change, and production likely holds Cashier's tables. Needs the owner's approval.
- **`TrustHosts`:** host-header checking needs the production host and proxy setup read first. Needs a decision.
- **Major upgrades:** Laravel 13, Livewire 4, Scout 11, Guzzle 8, openid-connect 4. The brief forbids them without approval.
- **Jetstream's `AddTeamMember` and `InviteTeamMember`:** kept close to upstream.
- **`Moderators` and `PlatformAdministrators`:** reviewed and left as they are. They differ in the column, the audit wording and the last-moderator guard.
- **The stylesheet:** grouped by section, not regrouped by area. Regrouping would move rules past each other.
- **`welcome.blade.php` (the homepage):** waited for #528. #528 has now merged, so it can be done.

**Remaining technical debt** (section F): 114 files still marked "Improvement identified", including 23 at High risk. The most complex methods left are:
- `PointsClient`: 48;
- `JourneyMailer`: 44;
- `BusinessDirectory`: 41.

**Outstanding risks:**
- Real-time features (Reverb, the seminar rooms) and outside services (Finance, Points, LiveKit) are tested only with fakes.
- One test, `SeminarVideoTest`'s "eyJ" check, fails now and then.
- 1,076 files have not been read.

---

## B. File coverage report

The register (`REGISTER.csv`) now lists 1,245 files: the 1,208 from Phase 1 and 2k, plus 37 added in this report. Statuses use the brief's own words (section 13).

| Status | Files | Meaning |
|---|---|---|
| Complete | 1 | `app/Models/Search.php`, removed after confirming nothing calls it |
| Tests passed | 52 | Changed in Phase 2, with the full suite and CI passing. Not marked Complete until deployed and checked live. |
| Reviewed - no change required | 2 | `Moderators`, `PlatformAdministrators` |
| Improvement identified | 114 | Measured as needing work, not yet worked on |
| Not reviewed | 1,076 | Not yet read |

**Rows added in this report:**
- **13 classes the refactoring created**, now "Tests passed": `ProcessDrafts`, `ProcessRuns`, `ProcessUpkeep`, `GigRules`, `GigMoney`, `GigDisputes`, `NoticeWords`, `AttachmentAccess` and the five `Seminar*` classes.
- **`resources/css/utilities.css`** (2i), also "Tests passed".
- **23 PHP files that feature work added since the baseline**, as "Not reviewed".

**Covered by a parent row, not listed one by one:**
- the 61 view partials (2j), by their view's row;
- the 43 stylesheet sections (2k), by the `infodot.css` row.

**Reviewed so far:** 55 of 1,245 files (4%), counting Complete, Tests passed and Reviewed together. Phase 2 was chosen by risk, not by count: those 55 hold most of the measured complexity.

**Excluded, with reasons** (as in Phase 1):
- **Generated or third-party code:** `vendor/`, `node_modules/`, `public/build` and compiled views.
- **Inventoried by count, reviewed as groups:** migrations, config, factories and seeders. Their risk is data change, not code quality.

**"Improvement identified" fell from 141 to 114.** The 27 that moved are the files changed in Phase 2, now "Tests passed", plus the two reviewed with no change.

---

## C. Refactoring report

What changed in each file, measured before and after. The complexity score is that of the file's most complex method.

| File | Lines | Highest complexity | Longest method (lines) |
|---|---|---|---|
| `Support/NavSection` | 208 → 315 | 99 → 4 | 93 → 79 |
| `Seminars/SeminarService` | 1,092 → 339 | 50 → 14 | 105 → 37 |
| `Providers/AppServiceProvider` | 361 → 433 | 49 → 15 | 248 → 41 |
| `Knowledge/InAppNotices` | 819 → 269 | 45 → 9 | 111 → 28 |
| `Attachments/AttachmentService` | 509 → 405 | 41 → 13 | 84 → 46 |
| `Attachments/TeamMediaService` | 310 → 356 | 34 → 16 | 112 → 43 |
| `Platforms/Entitlements` | 572 → 625 | 30 → 19 | 79 → 41 |
| `Processes/ProcessService` | 662 → 195 | 22 → 1 | 60 → 4 |
| `Gigs/GigBoard` | 747 → 426 | 14 → 11 | 73 → 33 |
| `Booking`, `Gigs`, `Journey`, `Workspace` feature switches | 36-43 → 15-22 | 2-3 → 0-3 | 9 → 0-4 |

**Why each change was needed:**
- **`NavSection`:** each new page meant finding the right arm of a 99-branch method twice. Now it is one row in a table, and a test checks that every named route still lands on the same area and breadcrumbs.
- **`SeminarService`, `Entitlements` and `GigBoard`:** they handle money and access. Long methods with several jobs were the riskiest code to change. Each part now has one job and its own tests.
- **`InAppNotices`:** the wording of every notice sat inside the delivery code, so changing a sentence meant editing delivery logic.
- **`AppServiceProvider::boot()`:** 248 lines of rate limits, gates and listeners in one method. They are now named steps, in the same order.
- **Views and CSS:**
  - Inline styles could not be reused and slipped past the design system.
  - Views over 330 lines and a 15,067-line stylesheet were hard to navigate.
  - The view and CSS changes were proved with identical rendered HTML, an element-by-element browser comparison, and a byte-identical build.

**Some files grew:** `NavSection`, `AppServiceProvider`, `TeamMediaService` and `Entitlements` are longer than before. The tables and named steps take more lines than the code they replaced, but each part is simple. Line count was never the target.

**Whole codebase** (`app/`), with feature work included:

| | Before | After |
|---|---|---|
| PHP files | 759 | 796 |
| Lines | 73,970 | 77,534 |
| Methods | 3,636 | 3,886 |
| Median of each file's highest complexity | 4 | 4 |
| 90th percentile | 16 | 16 |
| Files with a method scoring 20 or more | 53 | 51 |
| Files with a method scoring 40 or more | 8 | 3 |
| Highest score anywhere | 99 | 48 |
| Files with a method of 80 lines or more | 20 | 16 |
| Repeated 8-line blocks across files | 61 | 33 |

- **Duplication:** 2a brought the repeated blocks down from 61 to 29. Feature work added since then brings the count to 33.
- **Views:** 411 to 482 files, 24,548 to 24,866 lines (+61 partials from 2j).
- **CSS:** 5 to 48 files (+43 sections from 2k, + `utilities.css`), 15,808 to 16,048 lines.

---

## D. Regression report

**Full suite:**

| | Before (`12383c45`) | After (`c9e9abd0`) |
|---|---|---|
| Passed | 4,071 | 4,254 |
| Failed | 0 | 0 |
| Skipped | 4 | 4 |
| Incomplete | 9 | 9 |
| Assertions | 90,297 | 93,450 |

Both runs used PHPUnit on the local SQLite test database. The extra tests come partly from Phase 2 and partly from feature work. A higher count is not, by itself, evidence of better quality.

**Coverage** (CI, pcov):
- Before: lines 93.44%, methods 80.61%, classes 51.77%.
- After: lines 94.56% (24,746 of 26,167), methods 83.10%, classes 52.87%. Measured on `c9e9abd0` itself, CI run 48882357924.
- The new code, feature work included, is better covered than what was there before.

**Checks on every Phase 2 PR:**
- the full suite;
- PHPStan, level 5;
- Pint;
- for view and CSS steps, the Impeccable detector;
- CI: tests, the MySQL migrations, the browser accessibility run and the build.

**How the view and CSS steps were proved:**
- **2i:** 32 pages captured before and after; 0 differences across 25,062 elements, in light and dark, at 1,280 and 375 px.
- **2j:** 89 page captures. 67 were byte-identical; 22 differed only in whitespace and showed 0 differences in the browser comparison.
- **2k:** the built stylesheet is byte-identical, with the same asset hash.

**Defects, kept apart:**

| Kind | What | Where it stands |
|---|---|---|
| Already there | `SeminarVideoTest`: the room page "no eyJ" check fails now and then (`tests/Feature/Seminars/SeminarVideoTest.php:267`) | Reported in #530, not fixed. Passed on 3 re-runs. |
| Already there, fixed | `OfficeHomeTest` failed now and then because of the session lottery | Fixed in 2a (#520) |
| Found by CI, not by the refactoring | #513 (commercial C8) created `platform_plan_orders.created_by` as a big integer pointing at `users.id`, which is a plain integer. Production runs MySQL, which refuses that key, so the deploy's migration would have failed. CI's MySQL job caught it before merge. | Fixed in #513 before it merged and deployed |
| Caused by the refactoring, caught by CI | 2f removed four accepted PHPStan errors, and CI requires the recorded ceiling to drop with them. The tests job failed until it did. | Ceiling lowered to 58 in #524 |
| Newly introduced, still open | none found | |

**Tests edited, not just added.** A reviewer should see each of these:
- **2b, `NavSectionTest`:** a test this phase added. Its labels follow main's rename of "Businesses" to "Business Network" (#528) and "Sell what you do as a service" (#532).
- **2f:** `BookingNotificationsTest`, `EnquiryInboxTest` and `SupportNotificationsTest` each gained a test of the notice wording. No existing assertion changed.
- **2j, `FeedbackStatesTest`:** it reads a view's source to check the page asks before acting. It now reads the view together with its partials.
- **2k:** 18 test files read the stylesheet as text to check a rule is present. They now read it through `tests/Support/InfodotCss.php`, which joins the 43 parts in import order: the same text the single file held. The files are:
  - `BusinessToolsPage`, `ComplexControls`, `FeedbackStates`, `FormComponents`, `FormHygiene`, `HeadIcons`;
  - `HomeGate`, `MotionInteraction`, `MotionTokens`, `NotificationCentre`, `ProgressComponents`, `PublicDesignR57`;
  - `PublicPages`, `RevealTiming`, `SelfHostedAssets`, `Seminars/SeminarPageLayout`, `SignedInUi`, `StructuralUxItems`.

---

## E. Security and performance report

**Security, measured:**

| Check | Before | After |
|---|---|---|
| `composer audit` | no advisories | no advisories |
| `npm audit` | 0 vulnerabilities | 0 vulnerabilities |
| PHPStan level 5 | clean, 62 accepted errors | clean, 58 accepted errors |

- Phase 2 changed no authorisation rule, middleware, route guard or validation.
- The money and access refactors (2e, 2g, 2h) were each preceded by tests that pin the access rules: who may download, who may buy, refunds and capacity.

**Security, unresolved:**
- **`TrustHosts`:** the app does not check the `Host` header. Whether production needs it depends on the proxy, which has not been read (see F).
- **The ID type trap:** `users.id` is a plain integer. Any new `foreignId()->constrained('users')` breaks on production MySQL. CI's MySQL job guards it; there is no lint rule.

**Performance, measured:**
- **Main stylesheet:** 510 kB (83 kB compressed) before; 513 kB (84 kB compressed) after. The difference is feature work: 2k on its own is byte-identical.
- **JS:** no file under `resources/js` changed between the two commits.

**Performance, not measured:** query counts and response times. Phase 2 changed structure, not queries. The honest claim is "no measured regression", not "faster". A per-page query count on the busiest pages would be a Phase 3 item.

---

## F. Remaining work register

None is Critical. The severity is mine, from what each item would cost if left.

**P1, High:**
1. **`TrustHosts` / host-header checking in production.** Needs the owner and the production proxy setup.
2. **The `SeminarVideoTest` "eyJ" check fails now and then.** A flaky test on the seminar room page (video tokens) can hide a real leak. Find the cause.

**P2, Medium:**
1. **The 23 High-risk files still marked "Improvement identified".** The heaviest:
   - `PointsClient` (48);
   - `JourneyMailer` (44, longest method 82 lines);
   - `BusinessDirectory` (41, 98 lines);
   - `KnowledgeSeeder` (39, a 124-line method);
   - `PlatformSubscriptionEventsController` (37);
   - `PlatformRefusal` (37);
   - `PlatformActivityFeed` (37);
   - `ProcessDocuments` (34).
2. **The money and webhook controllers:** `GigEscrowEventsController` (27, 83% coverage), `PaymentConfirmations` (24) and `PointsController` (24). Tests first, as in 2e and 2h.
3. **Laravel Cashier**, installed but unused. Removing it needs approval, and the tables it left in production need a separate, backed-up decision.
4. **Real-time and outside services are tested only with fakes** (Reverb, LiveKit, Finance, Points). A staging smoke test would close the gap.

**P3, Low:**
1. **Repeated feature-switch readers.** `GoalsFeature`, `InsightsFeature`, `RecommendationsFeature` and `BillingPageFeature` were written alongside 2a, so they repeat the reader that `InfoDotFeature` now provides. Move them onto it.
2. **The other 91 "Improvement identified" files,** at Medium and Low risk.
3. **`welcome.blade.php`:** inline styles and size, now unblocked by #528.
4. **The remaining duplication groups** (33 blocks):
   - `solutions/index` and `topics/show`;
   - `landing.js` and `tools.js`;
   - the two backfill commands.
5. **Grouping the stylesheet by area,** if wanted. It needs its own browser comparison.
6. **The major upgrades,** each needing approval: Laravel 13, Livewire 4, Scout 11, Guzzle 8, openid-connect 4.

**Proposed Phase 3, for approval:**
1. The P2 money and webhook controllers, tests first.
2. The rest of the High-risk "Improvement identified" files.
3. The four feature switches onto `InfoDotFeature`.
4. Read the 1,076 "Not reviewed" files in groups by folder, marking most "Reviewed - no change required".

---

## G. Final engineering assessment (interim)

Each verdict says what the evidence shows and where it stops. No scores are given: the brief forbids scores that are not measured.

| Area | Verdict | Evidence | Limit |
|---|---|---|---|
| **Maintainability** | Better where it mattered | Methods scoring 40 or more: 8 → 3. Highest score: 99 → 48. Repeated blocks: 61 → 33. The largest services are split by job. | 1,076 files not read; 114 known to need work |
| **Security** | Not weakened | Audits clean before and after; PHPStan accepted errors 62 → 58; no access rule changed; tests pin the access rules before each money and access split | Host-header checking undecided; no penetration test (out of scope) |
| **Performance** | No measured regression | Build byte-identical for the CSS steps; no JS file changed | Query counts and response times not measured |
| **Reliability** | Unchanged and holding | 0 failures before and after; one flaky test fixed, one reported | Real-time and outside services tested only with fakes |
| **Testability** | Better in the split areas | New focused tests for each split (rules, money, wording, access); line coverage 93.44% → 94.56%, methods 80.61% → 83.10% | Test count is not quality |
| **Architecture** | Clearer responsibilities, same shape | One job per class in the split services; no new framework or layer | Controllers with heavy logic remain (section F) |
| **Scalability readiness** | Not assessed in Phase 2 | | Needs load figures and query profiling, not refactoring |
