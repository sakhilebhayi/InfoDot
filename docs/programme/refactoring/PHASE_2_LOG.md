# InfoDot refactoring, Phase 2: change log

The owner approved the Phase 2 order on 2026-12-11 (`PHASE_1_BASELINE.md` section 7). Each part keeps behaviour unchanged. Each one is checked with the tests around it and the full suite, and `REGISTER.csv` is updated for every file it touches. Removing Cashier and the `TrustHosts` decision still need their own approval, so neither is part of this work.

## 2a: unused code and simple duplication

| Change | Files | Why it is safe | Checked by |
|---|---|---|---|
| Removed the `Search` trait | `app/Models/Search.php` (deleted), `app/Models/Steps.php` | It added a MySQL full-text `search` scope to `Steps`. Every `search()` call in the app is Laravel Scout's, on `Questions` and `Solutions`. Nothing searched `Steps`. | Full suite |
| One reader for InfoDot's feature switches | New `app/Services/Platforms/InfoDotFeature.php`; `BookingFeature`, `GigFeature`, `JourneyDeskFeature` and `WorkspaceFeature` now name only their key | The four classes were the same 20 lines apart from the key. Class names, constants, methods and results are unchanged, so every caller stays as it is. A missing row still means "not available". | 465 tests in Booking, Gigs, Journey and Workspace; full suite |
| One mail deliverability check | New `app/Support/DeliverableMail.php`; `DeliverPointsDigests` and `DeliverPointsExpiryWarnings` | The two commands had the same "would this mail really be delivered" check, word for word. Their batch loops look alike but report different outcomes (skipped compared with closed), so the loops stay separate. | 224 points tests, which cover the log, array and failover mailers; full suite |
| One step-list script | New `resources/views/business/processes/_step-editor-script.blade.php`; the process form and the template review form include it | The 26-line add, move, remove and renumber script was the same in both views. | Both forms rendered before and after and compared: byte-for-byte identical. 173 process tests; full suite |
| Reviewed, not changed: moderator and administrator grants | `Moderators`, `PlatformAdministrators` | They share 4 blocks, but they are small role-granting classes. They differ in column, audit wording and the last-moderator guard. A shared base would save about 30 lines and add indirection to a security path. | n/a |

| Fixed an unreliable test | `tests/Feature/Workspace/OfficeHomeTest.php` | Found when it failed on CI for #503. The test uses database sessions, and Laravel's session lottery deletes expired sessions on about 2 in 100 requests. When it fired, the colleague's day-old test session was deleted, so "Last seen" did not appear. Reproduced every time by setting the lottery to 100 in 100. The two tests that use database sessions now switch the lottery off. The page itself was not wrong. | Reproduced, then fixed; Workspace tests |

**Checks after 2a:**
- Pint passes.
- PHPStan level 5 reports no errors, with the baseline unchanged.
- Full suite: 4,062 passed, 4 skipped, 9 incomplete. The skipped and incomplete counts match the Phase 1 baseline. The total is higher because main gained tests since then.

**Measured effect** (against the Phase 1 branch): 15 files changed, 275 lines removed and 124 added, including the 3 new shared files. `tools/duplicates.py` finds 29 repeated 8-line blocks across files, down from 61.

## 2b: `NavSection` as tables

`app/Support/NavSection.php` decides each page's title, area colour and code, and breadcrumb trail. Its `crumbs()` method was one `match` with 99 decision points.

**What changed:**
- The title and the area are now two ordered tables (`SECTIONS`, `AREAS`), read by one small `firstMatch()`.
- The page names under platform admin, a business's processes and Earn are three more tables.
- The trails are an ordered list of route patterns, each with a short closure.
- Helpers cover what repeated: the business trail (Businesses, then the business, then the page), the question and solution preview (a different trail when signed out), the platform action, the gig page and the seats link.
- The order of every rule is the same as before, because the first match still wins.

**How it was checked:** a temporary harness computed the title, area and trail for every named GET route (234), signed in and signed out, before and after the change. **All 468 results are identical.** The new `tests/Feature/NavSectionTest.php` keeps the cases that are easiest to break:
- the signed-out preview;
- page names worked out from the route;
- wildcards that must not swallow a narrower page;
- the seats link;
- the fallback.

| | Before | After |
|---|---|---|
| Most complex method | 99 | 4 |
| Lines | 208 | 314 (one rule per line, with comments) |
| Longest method | 93 | 78 (the trail table, which is data) |

**Found, left as it is:** the template review pages (`process-templates.review.*`) show the title "InfoDot" while their trail and colour say Moderation. Changing that would change what users see, so it is recorded here for a decision rather than changed in a refactor.

**Checks:**
- Pint passes.
- PHPStan (`app/`) reports no errors.
- Full suite: 4,064 passed, 4 skipped, 9 incomplete.

## 2c: `AppServiceProvider::boot()` split

`boot()` was one 248-line method. It now calls 12 named methods, in the same order as before. The order matters: listeners for the same event run in the order they are added, for example the funnel step before the welcome email on `Verified`.
- `passwordsAndLazyLoading`
- `frameworkMail`
- `canonicalUrl`
- `wayInPages`
- `livewireComponents`
- `demonstrationAndMail`
- `funnelEvents`
- `accountMail`
- `knowledgeEvents`
- `jetstreamComponents`
- `rateLimiters`
- `morphMap`

The four platform rate limits (`platform-companies`, `connect-registry`, `connect-context`, `connect-token`) each repeated the same rule: a limit per platform once it proves its secret, otherwise a small limit per address. They now share `platformOrAddress()`, with every limit and key unchanged.

**How it was checked:** a temporary recorder captured everything the app registers at start-up, before and after the change. **Every part is identical:**
- 47 events and their 77 listeners, in order, with each closure compared by its source;
- all 8 rate limits, each asked about a plain caller, a proved platform, a wrong secret and a platform named only in the query;
- the 27 Blade component names, the 9 morph names and the 4 Livewire components;
- the two framework email callbacks;
- the password rule.

The new `PlatformRateLimitsTest` keeps the rate-limit answers.

| | Before | After |
|---|---|---|
| Longest method | 248 lines | 41 lines |
| Most complex method | 49 | 15 (the account email listeners) |
| Lines | 361 | 431 (method headers) |

**Checks:**
- Pint passes.
- PHPStan reports no errors.
- Full suite: 4,066 passed, 4 skipped, 9 incomplete.

## 2d: `ProcessService` split

`ProcessService` was 662 lines and 30 methods doing three jobs. Tests came first: the coverage report showed 57 statements no test reached, mostly giving a step to someone, cancelling a run, throwing a draft away, a second version's level, and the guards that turn a repeat into nothing. The new `ProcessServiceLifecycleTest` (13 tests) covers them and passed before the split, then again after it.

The work now sits in three classes, with the method bodies moved unchanged:
- `ProcessDrafts`: creating a process, saving drafts, new versions, submitting and approving, plus the content helpers;
- `ProcessRuns`: starting a run, and giving, ticking, setting aside, signing off, reopening and cancelling;
- `ProcessUpkeep`: retiring, restoring, settings, marking reviewed and review reminders.

`ProcessService` stays as the one door every caller uses (four controllers, `JourneyDesk`, `StepWork`, `ProcessFormStarts` and the reminders command), so none of them changed. Each of its methods passes straight through.

One change inside a method: `startRun` built each step's row inline. That now lives in a private `stepRow()`, with the same checks and the same row. The two stacked doc comments on `tick` became one.

Found while testing, left as it is: `ProcessAccess` remembers each person's role for as long as it lives. Within one request, someone who leaves a business still counts with their old role. The reminders command builds it fresh, so reminders are right.

| | Before | After |
|---|---|---|
| Largest file | 662 lines (`ProcessService`) | 337 lines (`ProcessDrafts`) |
| Most complex method | 23 (`startRun`) | 21 (`content`, in `ProcessDrafts`) |
| Longest method | 60 lines (`startRun`) | 36 lines (`startRun`) |
| Untested statements | 57 | covered by `ProcessServiceLifecycleTest` |

**Checks:**
- Pint passes.
- PHPStan reports no errors.
- 306 process, journey and workspace tests pass.
- Full suite: 4,092 passed, 4 skipped, 9 incomplete.

## Next, as approved

1. The large services, one at a time, tests first:
   - `GigBoard` (`ProcessService` done in 2d);
   - then `InAppNotices`, `AttachmentService` and `TeamMediaService`;
   - `SeminarService` and `Entitlements` last.
2. Views and CSS, in the design direction.
