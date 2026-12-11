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

## 2e: `GigBoard` split

`GigBoard` holds the gig money rules (R-76): the business's payment is held by Dot.Finance, the earner is paid on acceptance, after the auto-payout window, or as a moderator decides. It was 747 lines and 43 methods.

Tests came first. The coverage report showed 71 statements no test reached. The new `GigBoardRulesTest` (15 tests) covers:
- the money paths first: Finance's refund events, payout events with an old key, `charge.failed`, unknown event types, a review that gives the earner nothing (price and fee refunded, nothing paid out), a payout or refund Finance could not take (left to try again on the next look), and an earner with no payout account;
- then the refusals: posting limits, applications past the due date, blocked or over the daily limit, withdrawing, choosing, resuming a payment, stepping away inside the payment window, and the wrong side acting;
- ratings, reports and blocking a business.

They passed before the split, then again after it. One statement stays untested: the second "is it still due?" check inside the payout lock, which only matters when two page views race.

The work now sits in three classes, with the method bodies moved unchanged:
- `GigRules`: who may do what. It reads only.
- `GigMoney`: completing a gig and asking Finance to pay, refunds, ending a gig without work, payouts that fell due, and Finance's signed events.
- `GigDisputes`: opening, answering and deciding a review.

`GigBoard` keeps earners, posting, applying, choosing and paying, the work itself, ratings, reports and blocks. It stays the one door every screen, Finance's events controller and the release command use, so none of them changed.

One change inside a method: Finance's event handler was one 73-line `switch`. It is now a `match` that calls one small method per event type, with the same checks and the same answers.

| | Before | After |
|---|---|---|
| Largest file | 747 lines (`GigBoard`) | 426 lines (`GigBoard`) |
| Most complex method | 14 | 13 |
| Longest method | 73 lines (Finance's events) | 35 lines (`decideDispute`) |
| Untested statements | 71 | 1 (the race check above) |

**Checks:**
- Pint passes.
- PHPStan reports no errors.
- 92 gig and earn tests pass.
- Full suite: 4,107 passed, 4 skipped, 9 incomplete.

## 2f: `InAppNotices` split

`InAppNotices` was 819 lines doing two jobs: keeping notices (record, count, list, archive, prune) and writing their words when the bell or the notices page shows them. The words part held the two worst methods: `describe()`, a ladder of eleven `if`s with a complexity of 45, and `business()`, 110 lines for ten kinds of business notice.

**Tests first.** The coverage report showed 39 statements no test reached, all of them words:
- `NoticeWordingTest` (6 tests) covers solutions, seminars (who removed or cancelled one, and what happens to tickets), a business's standing, gigs, process steps that point at another process, and kinds of subject InfoDot does not know;
- new tests in `EnquiryInboxTest`, `BookingNotificationsTest` and `SupportNotificationsTest` pin every enquiry, booking and staff support notice, word for word, for each side.

**The change:**
- The words moved to a new `NoticeWords` class, unchanged.
- `describe()` is now one `match` on the kind of subject, each calling a small method.
- `business()` is one `match` on the kind of notice, calling `ownership`, `trustQueue`, `reportDecided`, `standing` and `verification`.
- The two process-step lookups share `stepOf()`.
- Two doc comments that sat above the wrong method are back in place.

`InAppNotices` keeps recording, counting, listing and putting notices away, and passes the word calls through. No caller changed.

**How it was checked:** while the change was being made, a temporary copy of the old class wrote every notice's words alongside the new code. Across the full suite that was 805 notices, with no difference in any of them. The labels for all 77 kinds of notice were compared the same way, also with no difference. The copy was then removed.

The new code checks what each lookup found before using it, so four entries in the PHPStan baseline for this file are no longer needed and were removed.

**Found, not changed (owner decision):** the label shown beside a process notice is the sentence "A notice about a business process that is no longer available to you." instead of a short word. It reads like the "no longer available" text, and process notices that have gone fall back to the general words. Fixing it changes what people see, so it waits for the owner.

| | Before | After |
|---|---|---|
| Largest file | 819 lines | 621 lines (`NoticeWords`), 269 (`InAppNotices`) |
| Most complex method | 45 (`describe`) | 34 (a lookup table of words) |
| Longest method | 111 lines (`business`) | 44 lines |

**Checks:**
- Pint passes.
- PHPStan reports no errors.
- Full suite: 4,116 passed, 4 skipped, 9 incomplete.

## 2g: `AttachmentService` split

`AttachmentService` held every rule about uploaded files (R-15): what may be uploaded, binding uploads to content, who may see a file, and housekeeping. Its worst method was `canView()`, 84 lines with a complexity of 41, deciding for seven kinds of owner in one ladder.

**Tests first.** The coverage report showed 29 statements no test reached. `AttachmentRulesTest` (11 tests) now covers:
- uploads that arrived broken or empty, and images with too many pixels, refused by their exact words and with nothing stored;
- binding more files than allowed, binding someone else's upload, and a file listed twice in a form;
- PDF text read only after the response is sent, and a broken PDF that reads as nothing;
- attachment payloads that are not a list of uploads;
- files on a comment, on an answer that is no longer published, and files whose owner record is gone or of a kind that cannot carry files;
- orphan pruning that skips a kind it cannot check.

Two paths stay untested because a test cannot reach them without faking the disk or the image library: a disk that refuses to store, and a thumbnail that GD fails to make. Both are best-effort and already return safely.

**The change:**
- Who may see a file moved to a new `AttachmentAccess` class. `canView()` is one `match` on what the file is attached to, each case a small named method: business media, inbox files, reports, appeals, verification evidence, and content.
- `upload()` now calls `check()` for everything an upload must pass before it is stored.
- Reading PDF text after the response is its own method, `readTextLater()`.

`AttachmentService` keeps uploading, binding, reading text and housekeeping, and passes `canView()` on. No caller changed.

| | Before | After |
|---|---|---|
| `AttachmentService` | 509 lines | 405 lines (+ `AttachmentAccess` 162) |
| Most complex method | 41 (`canView`) | 13 |
| Longest method | 84 lines | 46 lines (`upload`) |

**Checks:**
- Pint passes.
- PHPStan reports no errors.
- Full suite: 4,127 passed, 4 skipped, 9 incomplete.

## 2g (second part): `TeamMediaService` broken into steps

`TeamMediaService` stores a business's logo, cover, gallery, offering and project pictures and its brochures. It does one job, so it stays one class. Its problem was `put()`: 112 lines running every check, the decoding, the cropping, the storing and the replacing of old pictures in one block.

**Tests first.** The coverage report showed 17 statements no test reached. `TeamMediaRulesTest` (6 tests) now covers:
- an unknown role, and a picture with nothing to belong to (or one that names an item when it should not);
- broken and oversized uploads, pictures whose header cannot be read, and pictures that cannot be decoded;
- pixel bombs, and a picture this process does not have the memory to decode;
- a cover wider than its shape, cut from the middle;
- broken and oversized brochures.

Every refusal is checked by its exact words, with nothing stored. Three paths stay untested because they need the image library or the disk to fail: GD missing, a picture that cannot be stored, and a brochure that cannot be stored.

**The change:**
- `put()` now reads as its steps: `checkRole`, `checkPicture`, `process`, storing the file, `retireCurrent` and `protectBranding`. The checks keep their original order.
- The crop window in `render()` is its own method, `window()`.

**How it was checked:** a temporary test stored nine pictures through the old and the new code, covering every role, with and without a crop. The stored files were identical byte for byte, and so were their details: type, size, width and height, fingerprint, caption and name. The test was then removed.

**Found, not changed (owner decision):** two messages use a dash, against the no-dash rule for copy: "This image is too small for a logo — at least 128×128 pixels." and "The crop selection did not make sense — try repositioning again." Rewording them changes what people see.

| | Before | After |
|---|---|---|
| Longest method | 112 lines (`put`) | 43 lines |
| Most complex method | 34 | 16 |
| File | 310 lines | 356 lines (named steps with their own doc comments) |

**Checks:**
- Pint passes.
- PHPStan reports no errors.
- Full suite: 4,133 passed, 4 skipped, 9 incomplete.

## 2h: `SeminarService` split

`SeminarService` was the largest file in the register: 1,091 lines with 43 methods. It did five jobs: setting up a seminar, registering and joining, selling tickets and handling Finance's callbacks, cancelling, and moderation. Its worst methods were `save()` (complexity 50) and `startCheckout()` (105 lines).

**Tests first.** The coverage report showed 35 statements no test reached, most of them on the money paths. `SeminarServiceGapsTest` (17 tests) now covers:
- Finance being unreachable during a host's part refund, a cancellation, the release of an expired hold, and a checkout started again after its hold lapsed;
- a repeated payment callback, money for a reference that was replaced (and the log line when it cannot be sent back), and callbacks about a sale the person has since replaced by buying again;
- tickets refused before live mode, to the host, to a demonstration account and on a free seminar, and the payment page reused while a place is held;
- editing a cancelled seminar, telling the people registered and waiting when a seminar moves, and the reason Sell What You Know gives for refusing a price;
- a free place refused on a paid or unpublished seminar, giving up a place not held, and the host's link before and after publishing;
- removing a seminar twice, and an appeal decided twice.

**The change.** `SeminarService` stays the one door every caller uses, and hands each job to its own class:

| Class | Does |
|---|---|
| `SeminarSetup` | creating, editing and publishing; `save()` now runs `checkedLink`, `deliveryPlan` and `attributes` as named steps |
| `SeminarTickets` | checkout (`assertSelling`, `holdPlace`), Finance's callbacks, refunds, holds and revenue |
| `SeminarCancellation` | cancelling, with the money side in `SeminarTickets::settleCancelled` |
| `SeminarModeration` | reports, removal, appeals and room bans |
| `SeminarAudience` | telling people, and reminders |
| `SeminarService` | registering, joining, attending and rating; passes the rest on |

Code moved unchanged apart from these splits. The lock order (seminar, then registration) and the refund-marked-before-sent rule are kept.

| | Before | After |
|---|---|---|
| `SeminarService` | 1,091 lines | 339 lines (+ 240, 503, 55, 195, 61) |
| Most complex method | 50 (`save`) | 28 (`applyTicketEvent`) |
| Longest method | 105 lines | 67 lines |

The one PHPStan baseline entry for this file moved with `save()` to `SeminarSetup`.

**Checks:**
- Pint passes.
- PHPStan reports no errors.
- Full suite: 4,150 passed, 4 skipped, 9 incomplete.

## 2h part 2: `Entitlements` in steps

`Entitlements` is the only class that writes which Dot platforms a company has on. It does one job, and every change runs through the same locked transaction, so it stays one class. Its three long methods were the problem: `applyPaymentEvent()` (79 lines, complexity 30), `runLifecycle()` (58 lines) and `startTrial()` (46 lines).

**Tests first.** 16 statements had no test. `EntitlementsGapsTest` (8 tests) now covers 14 of them:
- a change asked for twice records once: switching off, suspending, restoring, the access mode, and choosing or removing a person;
- refusals, checked by their words: an unknown access mode, a trial over a platform the company already has, a personal workspace, and a platform not in the catalogue;
- a payment that names no plan or bundle leaves nothing behind;
- a second refund, and a cancellation after a refund, change nothing.

The two left are races: a due row whose company has gone, and a row that is no longer due once it is locked.

**The change.** Each long method now reads as its steps:

| Method | Steps |
|---|---|
| `startTrial` | `trialDays()` checks the plan and the length |
| `applyPaymentEvent` | `paidChange()` for paid or renewed; `lossChange()` for a failed payment, a refund or a cancellation (null when nothing would change) |
| `runLifecycle` | `due()` finds what time has ended; `endedByTime()` decides each locked row |

The lock, the history record and the message to the platform are unchanged, as are the event details and their order.

| | Before | After |
|---|---|---|
| Lines | 572 | 625 |
| Most complex method | 30 | 19 |
| Longest method | 79 lines | 41 lines |

**Checks:**
- Pint passes.
- PHPStan reports no errors.
- Platform and licensing tests: 446 passed.
- Full suite: 4,239 passed, 4 skipped, 9 incomplete, 1 failed. The failure is a flaky test that was already there: `SeminarVideoTest` checks the room page never contains `eyJ`, and a random token on the page can contain those letters. It passed on three re-runs. Reported, not changed here.

## 2i: inline styles out of the views

11 views had hard-coded `style=""` attributes. The homepage is left out while PR #528 is open: profile, account deletion, two-step sign-in, seats, the team member manager, the seminar form, page and moderation, the add-a-solution form, topics and the booking calendar.

**The change.**
- Each inline declaration became a class in a new `resources/css/utilities.css`, one class per declaration, holding the same token or value (`ix-u-ink-2` is `color: var(--ix-text-2)`, `ix-u-mt-16` is `margin-top: 16px`).
- The file is imported last and unlayered, so like the inline styles it replaces it wins over the component rules.
- Styles that depended on data became `@class` (Blade) or `:class` (Alpine).
- Four one-off layouts got names: `ix-split--wide-main`, `ix-cal-grid`, `ix-cal-cell`, `ix-qr-plate`.
- The prefix `ix-u-` keeps them clear of existing names (`ix-grid` and `ix-inline` were already taken).

**How it was proved.**
- **Page captures:** a temporary test captured 32 pages and states before and after. It covered every moved style: host, attendee and visitor seminar pages, the role dialog, the two-step sign-in setup and recovery codes, blocked deletion, the booking calendar with past days, and more.
- **Browser comparison:** a comparison page loaded each pair with its own built CSS and compared the computed style of every element, including `::before` and `::after`, and every element's box. That ran at 1280 and 375 px wide, in light and dark.
- **First run:** one difference. A button icon on the add-a-solution page grew from 16 to 18 px, because `.ix-btn .material-symbols-rounded` beats a single class. A button-scoped rule fixed it.
- **Final run:** 0 differences across 25,062 elements, in light and dark.
- **CSS build:** apart from `utilities.css`, the built CSS is byte-identical to before.
- **Not covered by the comparison:** the two Alpine bindings change only in the browser. Neither element has a more specific rule that could beat the new class.

**Checks:**
- Impeccable detector: no findings.
- Full suite: 4,240 passed, 4 skipped, 9 incomplete.

## 2j: long views into partials

Six views of 333 to 472 lines are now short pages that include their sections. The homepage waits for PR #528.

| View | Before | After | Partials |
|---|---|---|---|
| `business/edit` | 472 | 97 | 12, one per settings section |
| `business/show` | 461 | 160 | 15: the actions, each public block, each rail card |
| `business/verification` | 333 | 74 | 8, one per section |
| `points/index` | 345 | 40 | 9 |
| `admin/growth` | 336 | 44 | 8, one per tab |
| `teams/team-member-manager` | 357 | 43 | 9: each block and each dialog |

**The change.**
- Each section was cut verbatim by a tool into `resources/views/<view>/_<section>.blade.php`, and the page `@include`s it.
- Blade passes every variable in scope to an included view, so nothing had to be passed by hand.
- The tool checked that no variable set inside a cut section is used later on the page.
- `business/show` numbers its sections through a function that changes the page's counter by reference, so the numbering is unchanged.
- One source-reading test (`FeedbackStatesTest`, which checks that the verification page asks before acting) now reads the view together with its partials.

**How it was proved.**
- **Page captures:** the capture test was extended to 89 pages and states:
  - every business editor section, filled and empty;
  - the public business page as guest, visitor, member and owner, including the demonstration, restricted, members-only and booking states;
  - every verification stage;
  - the points page with each service up and down;
  - every growth tab, empty and with data;
  - the team pages and dialogs.
- **Rendered HTML:** 67 pages are byte-identical. The other 22 differ only in the length of runs of whitespace, from the indent before each `@include`. Those 22 were also compared in the browser, element by element, on computed style and box, at 1280 and 375 px in light and dark: 0 differences.

**Checks:**
- Impeccable detector: two findings, both already in the original file. They are the logo and cover croppers' empty `<img>`, which a script fills in, so they are false alarms.
- Full suite: 4,239 passed, plus `FeedbackStatesTest` after its fix (8 passed).

## 2k: the design system stylesheet by section

`resources/css/infodot.css` (15,067 lines) is now 43 files in `resources/css/infodot/`, and `infodot.css` only imports them in order.

**How it was cut.**
- The file was cut only where it already starts a section: its own heading comments, such as the `----- base` markers and the R-numbered delivery headings. The cuts are always outside every block, so no rule or `@media` block is split.
- The rule order is exactly as before, so the cascade cannot change. That is why the files follow the order of the sections (tokens, base, shell, controls, then each delivery round) rather than being regrouped by area. Regrouping by area would move rules past each other and would need a browser comparison of its own, so it is not part of this step.
- The cut is made by `docs/programme/refactoring/tools/split_infodot_css.py`. It finds each heading by its text, not its line number, so it can be run again on a newer `infodot.css`.

| Files | Lines |
|---|---|
| Largest: `13-detail-pages.css` | 2,327 |
| Then `11-yard.css` | 1,606 |
| Smallest: `38-r78-journey-home.css` | 18 |

**How it was proved.**
- The 43 parts joined in order equal the original file byte for byte; the script checks this every time it runs.
- The built stylesheet is byte-identical: the same asset name and hash, `app-LOjX0eqE.css`, before and after.

**Tests.** About 20 tests read the stylesheet as text to check that a rule is there. They now read it through `tests/Support/InfodotCss.php`, which joins the imported parts in order: the same text as before.

**Checks:** full suite 4,240 passed; PHPStan clean.

**Conflicts.** One open PR, #436 (the gig page redesign, not queued), changes `infodot.css`. After 2k merges it will need its change moved into the matching file.

## Next, as approved

1. The large services, one at a time, tests first:
   - `ProcessService` (2d) and `GigBoard` (2e) done;
   - then `InAppNotices` (2f done), `AttachmentService` and `TeamMediaService` (2g done);
   - `SeminarService` (2h done) and `Entitlements` last.
2. Views and CSS, in the design direction.
