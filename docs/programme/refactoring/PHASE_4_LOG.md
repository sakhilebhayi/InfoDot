# InfoDot refactoring, Phase 4 log

Phase 4 follows the plan in `PHASE_3_CLOSE_OUT.md`, section F, approved by the owner on 2026-12-12. The rules are the same as in Phases 2 and 3: tests first, behaviour unchanged, one PR per step.

## 4a: the four feature switches onto InfoDotFeature

`InfoDotFeature` (2a) reads one of InfoDot's own feature switches once per request. A missing row counts as closed. Four switches written alongside 2a still carried their own copy of that reader. They now extend it and keep only what is their own.

| File | Lines | Now |
|---|---|---|
| `Journey/GoalsFeature` | 36 → 20 | `KEY = 'journey_goals'`; `available()` also needs the journey desk open |
| `Journey/InsightsFeature` | 36 → 20 | `KEY = 'journey_insights'`; the same desk condition |
| `Journey/RecommendationsFeature` | 36 → 20 | `KEY = 'journey_recommendations'`; the same desk condition |
| `Commercial/BillingPageFeature` | 36 → 15 | `KEY = 'billing_page'` |

The constants stay public and keep their values. `PLATFORM` is now inherited as `infodot`, and every caller reads the same names.

**Tests first.** `Refactoring/Phase4aFeatureSwitchesTest` (8 tests) was committed on its own (`83064063`) and passed on the unchanged code. For each switch it checks:
- the platform and key;
- a missing row is closed;
- each of the four states, of which only `available` opens;
- for the three journey switches, closed while the journey desk is in development or missing;
- the row is read once per instance, a missing row included.

**Checks:**
- full suite: 4,492 passed;
- PHPStan: clean;
- Pint: clean;
- repeated 8-line blocks: 33 → 31.

## 4b: the console commands

This is the first folder of the 88 Medium-risk files marked "Improvement identified". Twelve of them are in `app/Console/Commands`.

**Eleven small commands, all measured at 0% coverage.** These are the ones the scheduler runs (outboxes, seminar payments and reminders, notice pruning and digests, licence reminders, journey mail) plus a few the owner runs by hand. Each one checks a switch, passes its options on to a service that already has its own tests, and prints a count. There was nothing to restructure; what was missing was a test of the command itself.

`Console/ScheduledCommandsTest` (9 tests) now pins, for each command:
- what it passes on (limits, days, the dry-run flag, the minimum of one day for notice pruning);
- the switch it checks first: Dot Connect for the event outbox, the journey mail switch for `journey:mail`, and the interaction-signals switch, which only warns;
- the exact line it prints, and the table where there is one.

The services are stand-ins, so nothing is sent and no outside service is called. `journey:suppress` writes to the test database for real: one row per address, in lower case, and an unknown reason is stored as `manual`.

`FlushRewardOutbox` and `SendNoticeDigests` had no description and now have a one-line one. No code changed.

**`ConsolidateOfficialAccount`: no change.**
- It was the one-off R-77 move of the library account onto `info@`, already run on 2026-12-02.
- Its 100-line method is one ordered transaction: workspace rows first, then the workspace, then user rows, then the account. Splitting it would hide that order in a destructive command that is not expected to run again.
- `ConsolidateOfficialAccountTest` covers 74% of it.

**Checks:**
- full suite: 4,501 passed;
- PHPStan: clean;
- Pint: clean.

**Medium "Improvement identified" after 4b:** 76 files, down from 88.

## 4c: controllers

Eight Medium-risk controllers. Two reviewers read them first. Every change below was checked against the code, and the tests were written and passing on the unchanged controllers before any change, in their own commit.

**New tests (50), all passing on the code as it was:**
- `Processes/TemplateReviewUpdateTest` (8): which steps a reviewer's save keeps and drops, how each field is cleaned, an unknown role refused, and the three messages ("Saved as version 2…", "Moved to level…", "No changes.").
- `Search/SearchFirstPageTest` (4): only the first page of a search with words in it is counted and offered close matches; the slow-search log carries the length of the words, never the words.
- `Booking/AppointmentsCalendarGapsTest` (9): the day, week and month ranges, the links at the two-year edges, a block across midnight shown on both days, and the closed-appointments link keeping the chosen person.
- `Onboarding/BusinessOnboardingGapsTest` (17): the entry guard on all four actions, a reader that fails, a file with nothing in it, and where each save goes with which message.
- `Earn/PackReviewGapsTest` (12): the review paths that had no test (edit, the save's checks, withdraw, suggestions). Coverage of `PackReviewController` was 69%.

**Changes (behaviour unchanged):**

| File | Change | Highest score | Longest method |
|---|---|---|---|
| `TemplateReviewController` | `update()` split into `dropEmptySteps()`, `rules()` and `normalised()`; the order is the same: reviewer check, drop empty steps, check, clean, save | 28 → 18 | 64 → 23 |
| `BusinessAppointmentsController` | `calendar()` split into `calendarRange()`, `calendarDays()` and `calendarNeighbours()` | 23 → 13 | 57 → 37 |
| `Onboarding/BusinessController` | the entry guard written four times is now `leaveIfDone()`; marking an import abandoned, written six times, is now `abandon()` | 16 → 13 | 80 → 78 |
| `PagesController` | the first-page-of-a-word-search condition, written twice, is now one named value; a class description added | 24 → 21 | 88 → 91 |

`PagesController`'s longest method grew by three lines (the named value and its comment). Its three database branches (SQLite, Postgres, MySQL) were left as they are: only the SQLite one runs under the tests.

**No change:**
- `Api/EcosystemRedeemController`: the order of its checks is the security logic (the email check before the token is spent, the single delete as the gate, suspension and entitlement after it), each step is commented, and its tests cover 98%.
- `Api/CompanyPlatformsController` and `Api/Connect/ActivityController`: short and covered.
- `Earn/PackReviewController`: its methods are short; it needed tests, not changes.

**Found, reported, not fixed** (each would change behaviour):
1. **Validation before the reviewer check.** In both review queues, publish and withdraw check the form before checking that the person is a reviewer. Someone who is not a reviewer and sends a bad form gets the form's errors instead of "not found", which shows the page exists. The save and suggestion actions check the reviewer first.
2. **"Saved" with nothing saved.** A business pack already waiting for review, sent back unchanged, shows "Saved. The pack is waiting for review." The service does not report whether anything changed.
3. **"Blocked 00:00 to 00:00".** A block covering a whole day shows this in the calendar.
4. **Month view at the edges.** At the two-year limits the month view lists days outside the range; their links open the limit day instead.
5. **Onboarding:** the 403 for asking for another company cannot happen today (the team policy always allows it); a save refused inside the team action leaves a draft import each time; the website reader keeps what was typed after an error and the document reader does not.
6. **Search:** `%` and `_` typed into a search act as wildcards (the words are bound, so this is not an injection).

**Checks:**
- full suite: 4,551 passed;
- PHPStan: clean;
- Pint: clean.

**Medium "Improvement identified" after 4c:** 68 files, down from 76.
