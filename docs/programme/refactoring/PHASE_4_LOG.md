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
- PHPStan: clean, baseline 58 of 58;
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
- PHPStan: clean, baseline 58 of 58;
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
- PHPStan: clean, baseline 58 of 58;
- Pint: clean.

**Medium "Improvement identified" after 4c:** 68 files, down from 76.

## 4d: platform services

Four Medium-risk files in `app/Services/Platforms`. A reviewer read them first; each proposal was checked against the code, and the tests went in first, in their own commit, passing on the unchanged code.

**New tests:** `Platforms/PlatformServicesPinTest` (6):
- the exact refusals for a plan or bundle on a core platform, one with its own sign-in, an unknown one, and a bundle of fewer than two;
- a member left out of a platform used by selected people sees it as unavailable, not "Active for selected people", while it is under maintenance;
- every notice wording `PlatformNotices` had no test for, the fallback sentence, and a notice with no platform having no link;
- nobody is told about a personal workspace or a company that no longer exists;
- a notice that cannot be saved is logged, and the platform change still stands.

**Changes (behaviour unchanged):**

| File | Change | Method score |
|---|---|---|
| `CatalogueAdmin` | the "a company switches this on here" check, written out twice, is now `switchedOnHere()`; each caller keeps its own refusal | unchanged |
| `CompanyCatalogue` | `row()`'s action and label are now `action()` and `label()`; every lookup stays in `row()` in its order | `row()` 25 → 13 |

The file-level highest scores did not move: they belong to other methods, left as they are on purpose.
- `CompanyCatalogue::why()` (28) is the wording table: one sentence per state.
- `CatalogueAdmin::priceRules()` (22) is an ordered list of one-line refusals.
Splitting either would spread one table across several places.

**No change:**
- `PlatformAccess`: `decideFor()` asks its questions in the order its description gives as the rule; coverage is 100%.
- `PlatformNotices`: `describe()` is a flat wording table. It needed tests, not changes.

**Found, reported, not fixed:**
1. **A platform being got ready can read "Active for selected people".** For a person left out of a selected-people platform, the access check answers "not for you" before it checks "getting ready". The row then shows the getting-ready state, but its label and sentence still say "selected people". The owner's 2026-12-11 rule says a platform being got ready is shown as such. Read in the code, not tested.
2. **Validation before the permission check.** `CatalogueAdmin` checks prices, bundle platforms and names before asking whether the person may change the catalogue. The admin pages check permission first, so this only matters to another caller of the service.
3. **Slugs.** A free slug can run past 50 characters once a number is added, and two saves at the same moment could pick the same slug.
4. **"From" price.** The cheapest plan is the first one in a list sorted by amount, across currencies.

**Checks:**
- full suite: 4,557 passed;
- PHPStan: clean, baseline 58 of 58;
- Pint: clean.

**Medium "Improvement identified" after 4d:** 64 files, down from 68.

## 4e: booking

Three Medium-risk files. They were read in this session, without a separate reviewer, because there were only three. The tests went in first, in their own commit, and passed on the unchanged code.

**New tests:** `Booking/BookingServicesPinTest` (4):
- **Every opening-hours mistake:** its exact words, in day order. A bad row does not stop the rest of that day being checked.
- **Good hours:** returned in day order and sorted within each day. Blank rows, non-rows and unknown days are skipped.
- **New accounts:** accounts younger than a day may hold only their share of the places for requests waiting for an answer. An older account still gets one of the remaining places. Existing tests covered only the overall cap, not this share or its wording.

**Changes (behaviour unchanged):**

| File | Change | Highest score | Longest method |
|---|---|---|---|
| `BookingSchedule` | one day of `parseWeek()` is now `parseDay()`, returning that day's stretches and mistakes | 20 → 15 | 58 → 42 (`parseWeek` itself 21) |
| `Bookings` | the cap on requests waiting for an answer is now `refuseIfTooManyWaiting()`, still called inside the lock, at the same point | 20 → 17 | 85 → 75 |

**A detail checked before the split.** When a day overlapped, the old loop had already added that day's earlier stretches to the result before naming the overlap. `parseDay()` gives back none. The result is the same either way: any mistake refuses the whole week, so the partial rows were never used.

**No change:** `BookingClosure` is a plain model. Its 67% coverage is the `team()` relation, which nothing reads.

**Nothing found to report** in these three files.

**Checks:**
- full suite: 4,561 passed;
- PHPStan: clean, baseline 58 of 58;
- Pint: clean.

**Medium "Improvement identified" after 4e:** 61 files, down from 64.

## 4f: Support

Five Medium-risk files in `app/Support`. They were read in this session, without a separate reviewer, because there were only five. The tests went in first, in their own commit, and passed on the unchanged code.

**New tests** (29):
- `Unit/Capture/WebAddressPinTest` (15): ports, a lone closing slash with and without a query, leading slashes, a name in another script, non-breaking and invisible spaces, a capital scheme, the part after `#`, empty query pairs; every question word for word.
- `PlatformSearchPinTest` (5): the exact list returned, in order: five rows a platform read before the bad ones are dropped, labels cut to 140 characters, the icon for an unknown kind, the platform's key when the registry has no name. Also who is asked (no secret or no address means not asked), nothing sent without a company, a company id or three letters after trimming, and the log line when asking fails altogether.
- `CentralLogin/BrandingViewPinTest` (4): every field when nothing is recorded; the name walking row, registry, platform name, then the slug; the colours walking row, identity, registry, then the default, with accent and secondary following the primary; the mode; the row's words and version.
- `Processes/TemplateDraftsPinTest` (3): the stored row column by column with its shape merged and the template winning; an existing template never touched; a file not named as a batch part taking no shape.
- `OptionalVitePinTest` (2): the paths no test reached.

**Changes (behaviour unchanged):**

| File | Change | Highest score | Longest method |
|---|---|---|---|
| `Capture/WebAddress` | `resolve()` keeps its checks in the same order; the scheme and sign-in check is `isPlainWebLink()`, the host is `asciiHost()`, the stored form is `standard()` | 21 → 10 | 35 → 28 |
| `Branding/PlatformBrandingView` | the colour and mode fallbacks moved from `build()` into `colours()` and `mode()` | 27 → 15 (`colours()`, a chain of `??` fallbacks; `build()` is 13) | 39 → 32 |
| `Processes/TemplateDrafts` | `load()` maps steps with `step()` and builds the common columns with `row()`; the columns are stored in the same order | 27 → 11 | 47 → 31 |
| `PlatformSearch` | `search()` is four steps: `targets()`, `ask()`, `rows()`, `items()` | 27 → 12 | 81 → 26 |

**No change:** `OptionalVite` is two short wrappers that report a missing build file and leave nothing on the page. Its 67% coverage was the found and empty paths, now tested.

**Found, not fixed** (behaviour is preserved in a refactor):
- A website typed in another script (`bücher.de`) is shown back on the page in its ascii form (`xn--bcher-kva.de`), which most people cannot read. The stored form is right; only the shown form is affected.
- Platform search takes the first five rows a platform answers with, then drops the bad ones, so a platform that answers with bad rows first shows fewer than five good ones. This caps the work InfoDot does per platform and may be on purpose.

**Checks:**
- full suite: 4,590 passed;
- PHPStan: clean, baseline 58 of 58;
- Pint: clean.

**Medium "Improvement identified" after 4f:** 56 files, down from 61.

## 4g: single services

Eight Medium-risk services. Pinning tests for four of them (`SafeFetcher`, `DemoRemover`, `Journey`, `WebsiteExtractor`) were written by separate agents from a brief; the other four were written in this session. All went in first, in their own commit, and were run against the unchanged code before any change was made.

**New tests** (195 with their data sets):
- `Web/SafeFetcherPinTest` (140): every refusal word for word and the order they are checked in, every private or reserved range, host names refused before any look-up, redirects vetted again at each hop, the redirect, time and size limits. No request leaves the test.
- `Onboarding/WebsiteExtractorPinTest` (20): each signal with its confidence and source, and which candidate wins a tie.
- `Journey/JourneyPinTest` (13): the state of every stage, the counts and the next step, across the cases that change them.
- `Participation/ParticipationContextPinTest` (7): rows at each edge of the documented shape; answers in another shape refused as malformed.
- `Demo/DemoRemoverPinTest` (7): what removal plans and deletes, what it reports as added by real accounts, and what it keeps.
- `Growth/AcquisitionCookiePinTest` (5): the age window to the second and each field at its limit.
- `Knowledge/CandidateFeedPinTest` (3): every field of an answer and a solution item.

**Changes (behaviour unchanged):**

| File | Change | Highest score | Longest method |
|---|---|---|---|
| `Onboarding/WebsiteExtractor` | the address into `location()`; `signals()` into `metaSignals()` and `linkSignals()`, read in the same order | 29 → 18 | 56 → 38 |
| `Participation/ParticipationClient` | the topic rows into `topics()` | 25 → 14 | 33 (unchanged, `sendEvent`) |
| `Library/CandidateFeed` | the answer and solution facts into `answerFacts()` and `solutionFacts()` | 25 → 18 | 34 (unchanged) |
| `Journey/Journey` | `facts()` and each stage's `state()`; `for()` only counts | 22 → 14 (`stageUrl`, a table of addresses) | 62 → 39 |
| `Growth/Acquisition` | `fromCookie()` checks through `isRecent()`, `keptTags()`, `keptHost()`, `keptPath()` | 21 → 12 | 26 → 25 |
| `Demo/DemoRemover` | reading the register into `registered()`; the last register row still sets a table's polymorphic names | 21 → 17 | 70 → 49 |

**No change:**
- `Web/SafeFetcher`: `vet()` is the guard against private and internal addresses. Its refusals read top to bottom in the order they are checked, and splitting it would hide that order. Its coverage is raised by the new tests.
- `Connect/Registry`: `all()` is the registry other platforms read, one field a line with its reason. Its score is the fallbacks, and splitting it would scatter the contract.

**Found, not fixed:**
- Demo removal clears `password_reset_tokens`, a table this application does not have (it uses `password_resets`), so a demo user's reset tokens are left behind.
- Demo removal: when one record is registered under two spellings, only the last spelling is used to find polymorphic rows, so rows stored under the other are left behind. A record registered by its morph alias is ignored. A real person's mention on demo content is deleted without being reported, because mentions name their author in `mentioner_id`, not `user_id`.
- `SafeFetcher` refuses real domain names made only of the letters a to f, digits and dots (`cafe.de`, `bad.de`) as "not a web address", because they look like a number written in hexadecimal.
- `SafeFetcher` reports every client failure, including a refused connection or a certificate error, as "The site did not answer in time."
- `SafeFetcher` does not tie the port to the scheme: `https://host:80/` and `http://host:443/` are accepted. Both still go only to 80 or 443 on a checked public address.
- The existing `SafeFetcherTest` does not block requests that are not faked, so a fake pattern that does not match would send a real request. The new pin test does block them.
- `WebsiteExtractor`: a phone number can keep a trailing space (`'+27 (31) 555-0100 '`); a postal code given as a number is dropped; address parts are not trimmed one by one, so a location can read `1 Main Road , Durban`; a value of exactly `0` is skipped.

**Checks:**
- full suite: 4,785 passed;
- PHPStan: clean, baseline 58 of 58;
- Pint: clean.

**Medium "Improvement identified" after 4g:** 48 files, down from 56.

## 4h: small models and mails

Thirty-seven small models, one model trait and four mails, all Medium only because of low coverage: their relations, casts, defaults and helper methods were never run by a test. Every one is still in use somewhere, so none is dead. The tests were written by three separate agents from a brief and run against the unchanged code before anything else changed.

**New tests** (66):
- `Mail/MailablesPinTest` (15): for each support and journey mail, the subject, reply-to, view, unsubscribe headers and body, how text people typed is cleaned, and what each mail must not show.
- `Models/SmallModelsAPinTest` (29) and `Models/SmallModelsBPinTest` (22): every relation (type, key, the row it returns), every cast and default, mass assignment, boot hooks, scopes, constants and helper methods, with their edges.

**Changes:** a class description on `File`, `Like`, `Associates` and `RelatesToTeams`, which had none. No code changed: these files are short and plain, and there was nothing to simplify.

**Found, not fixed:**
- `Associates::user()` is a many-to-many relation to a link table, `associates_user`, that does not exist, so using it throws. The table holds `user_id` directly; a plain belongs-to looks intended. Nothing calls it today.
- `RelatesToTeams::forCurrentTeam()` is never called, and throws when nobody is signed in. `File::sizeForHumans()` is never called, labels petabytes "pd", and shows exactly 1024 of a unit as the smaller unit (`1024kb`).
- The `files`, `objects` and `folders` migrations spell `constrained` as `contrained`, so those columns have no foreign key; the `associates` migration chains `constrained()` on plain integer columns.
- `PartnerCommission::create()` without a status leaves the status empty on the returned model (the database default is not read back), so `isPayable()` is false until the row is reloaded.
- `SolutionRecommendation::solution()` ignores the visibility rules but `SolutionConfirmation::solution()` applies them, so the two disagree on a company solution.
- `BusinessPack::lines()` drops a line that is exactly `0`.
- Every email carries the "Manage your notifications" link from the shared mail layout, so the journey guidance email shows it twice, and the confirm-your-address email has it too.
- Typed email addresses in staff support emails carry a hidden zero-width space after `@` (added so mail apps do not turn them into links), so a copied address carries the hidden character. Removing tags leaves words joined (`<script>x</script>Visit` reads `xVisit`).
- An enquiry with no subject gets a subject that repeats the department: `Billing and payments: Billing and payments`.
- Methods nothing in the application calls, kept as they are (found by searching `app`, `resources` and `routes`; relations with common names such as `team()` may be called in ways a search cannot see):
  - `Like`: `scopeParent()`, `children()`, `likable()`;
  - `UserAchievement`: `isActive()`, `user()`;
  - `BusinessPack`: `ratings()`, `suggestions()`;
  - `SolutionRecommendation`: `answer()`, `recommender()`; `SolutionConfirmation`: `solution()`;
  - `BusinessAnnouncement`: `team()`, `author()`; `PlatformActivity`, `TeamLicence`: `team()`;
  - `SsoPlatformSession`, `UserTopicBadge`, `EnquiryBlock`: `user()`; `GigRating`: `gig()`; `ReferralCode`: `referrals()`; `SeminarTicketSale`: `registration()`;
  - `PlatformBranding`: `editor()`; `Referral`: `referred()`; `JourneyAnswer`: `answerer()`; `BusinessCollectionItem`: `collection()`; `BusinessReport`: `investigation()`, `evidence()`;
  - `Obj::toSearchableArray()`: only Scout calls it, when it indexes an object; nothing in the application calls it.

**Checks:**
- full suite: 4,851 passed;
- PHPStan: clean, baseline 58 of 58;
- Pint: clean.

**Medium "Improvement identified" after 4h:** 7 files, down from 48: `FortifyServiceProvider`, `SolutionImprovements` (Livewire), `TrustHosts` (not approved to change), `welcome.blade.php`, `controls.js`, `shell.css`, `routes/web.php`.

## 4i: FortifyServiceProvider and SolutionImprovements

**New tests** (35, written first and run against the unchanged code):
- `Auth/FortifyServiceProviderPinTest` (9): the four replaced bindings, the view for each sign-in page, the register page's source, the suspended-account check (a wrong password never mentions the suspension), the hash upgrade on sign-in, and the exact keys, counts and windows of both rate limits.
- `Knowledge/SolutionImprovementsComponentPinTest` (26, by an agent from a brief): every action of the component (propose, approve, reject, clarify, start and save a revision), its validation messages, flashes, events and the 20-proposal list.

**Changes:**
- `FortifyServiceProvider::boot()` is split into `authenticate()`, `views()` and `rateLimits()`; the longest method goes from 83 to 21 lines. A class description was added.
- `SolutionImprovements`: the empty proposal form, written out twice, is now one constant.

**Found, not fixed:**
- Error texts people can see name the field by its code: "The selected form.target is invalid.", "The revision.body must be at least 10 characters.", "The revision.rationale field is required."
- The author's list loads the 20 newest proposals from everyone, but the page shows other people's proposals only while they are open, so closed ones take places in the 20 and can push open ones out of view.
- Approve, reject, clarify and the revision actions do not re-check that the person can still see the solution; they rely on the proposal belonging to the solution and on the service's own author and proposer checks.

**Checks:** full suite 4,886 passed; PHPStan clean, baseline 58 of 58; Pint clean.

**Medium "Improvement identified" after 4i:** 5 files: `TrustHosts` (not approved to change), `welcome.blade.php`, `controls.js`, `shell.css`, `routes/web.php`.

## 4j: routes/web.php

`routes/web.php` was 801 lines: every web route in one file. It is now 26 lines that load seven topic files from `routes/web/`, in the same order: `public` (124 lines), then inside the signed-in group `account` (106), `business` (267), `knowledge` (163), `points-moderation` (40) and `earn` (85), then `pages` (66). The topic files inside the group are loaded from within it, so the group's sign-in and confirmed-address middleware still applies to every one of their routes. Each file has only the imports it uses.

**How it was checked:** order decides which route answers a request, so the check is the whole route table, not a sample. `tools/route_table.php` (committed first, on its own) prints every route in registration order with its methods, address, name, action, middleware, patterns and defaults; a closure is named by its own code, so moving it does not change its name. The table before and after is identical, line for line: 556 routes. The split itself is made by `tools/split_web_routes.py`, which cuts at heading text and stops if a heading is missing.

Routes still cache as the deploy caches them (`route:cache`, 556 routes).

**Checks:** full suite 4,886 passed; PHPStan clean, baseline 58 of 58; Pint clean.

## 4k: resources/css/shell.css

`shell.css` (351 lines, the shared Dot header on InfoDot) now keeps its header and imports six section files from `resources/css/shell/`, in the order the rules always had: `00-tokens` (28 lines), `01-logo-search` (27), `02-dot-apps` (110), `03-bar` (28), `04-touch-sizes` (80), `05-small-screens` (71). Made by `tools/split_shell_css.py`, which cuts only at top-level comment lines found by their text and stops unless the parts rejoin to the original exactly.

**Tests first:** two tests read the stylesheet's text for rules (`R52ShellTest`, `MotionTokensTest`). They now read it through `Tests\Support\ShellCss::source()`, which returns the file before the split and the parts joined in import order after it (as `InfodotCss` does since 2k). That change was committed on its own and passed on the unchanged stylesheet.

**How it was checked:** `vite build` before and after gives the same stylesheet, byte for byte, under the same file name (`app-DaKKuFW1.css`), so no page can look different. The build output was not committed.

**Checks:** full suite 4,886 passed; PHPStan clean, baseline 58 of 58; Pint clean.

## 4l: resources/js/controls.js

`controls.js` (559 lines) held three separate form controls and the two helpers they share. It is now 15 lines that register the three on `alpine:init` in the same order, from `resources/js/controls/`: `shared.js` (29 lines: the id counter and placing a panel), `combobox.js` (204, the searchable select), `date-picker.js` (231) and `dropzone.js` (98). The id counter stays one counter in one module, so ids come out in the same sequence across every control on a page. The code moved unchanged apart from indentation; made by `tools/split_controls_js.py`, which cuts at the section headings and stops if one is missing.

**How it was checked:**
- `tools/alpine_controls_dump.mjs` (committed first, on its own) loads `controls.js` in Node with a stand-in Alpine and prints each control's name, factory and every method, lines trimmed. Before and after: identical (1,280 lines). The shared helpers were compared as text: identical apart from `export`.
- `tests/Js/controls-lib.test.mjs`: 7 passed. `vite build`: builds (output not committed).
- The browser specs that use these controls (F investor walkthrough, H accessibility, I keyboard) in Chromium on the split code: 14 passed. The run rewrites `docs/programme/r49/ACCESSIBILITY_SCAN.md` with a demo record's number; that change was put back.

**Found, not fixed:** `tests/Js/controls-lib.test.mjs` is not run by CI or by `php artisan test`; it runs only by hand (`node --test tests/Js/`).

**Checks:** full suite 4,886 passed; PHPStan clean, baseline 58 of 58.

## 4m: resources/views/welcome.blade.php

The homepage view (258 lines) is now 81: the data it reads, then the page in order, with seven sections moved into `resources/views/partials/home/` (`how` 89 lines, `day` 17, `try` 10, `who` 15, `steps` 11, `trust` 16, `close` 26). The comment above each section stays in `welcome.blade.php`, so the file still reads as an outline of the page. An included partial sees the page's variables, so nothing is passed by hand. Made by `tools/split_welcome_view.py`, which finds each section by its opening tag and stops if one is missing.

**Tests first:** two tests read the view's source (`HomepageStoryTest` for the street photograph, `PublicDesignR57Test` counting photographs per page). They now read it through `Tests\Support\HomepageSource::source()`, the page with each partial put back where it is included (before the split, the file itself). Both changes were committed on their own and passed on the unchanged view.

**How it was checked:** `tools/render_homepage.php` (committed first, on its own) renders `/` for a visitor and for a signed-in person on an in-memory database, with per-request values blanked. Before and after: the same 649 lines, differing only in the indentation at the start of lines (the partials start at the left margin). The page has no `<pre>` or `<textarea>`, where that would show, so browsers draw it the same.

**Found, not fixed:**
- The homepage says InfoDot is free in two places: the phone join bar ("Free for now", in `welcome.blade.php`, visitors only) and the hero ("Free for now. Paid plans are on the way, so set your business up while it costs nothing.", in `partials/home-hero.blade.php`). This goes against the owner's rule not to say InfoDot is free; wording for the owner to decide.
- The view runs six database queries in its own `@php` block (templates, the library, the official profile). Moving them into a class the route calls would make them testable on their own; that changes more than a split, so it is left.
- The "Try it" section was indented four spaces deeper than its neighbours in the original; its include keeps that indentation.

**Checks:** full suite 4,886 passed; PHPStan clean, baseline 58 of 58.

**Medium "Improvement identified" after 4m:** 1 file, `TrustHosts`, not approved to change.
