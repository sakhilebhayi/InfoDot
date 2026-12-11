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

## 3b: the three busiest services

The three services with the most complex methods after 3a. In each, one method did several jobs. Each is now a short method that calls named steps, in the same order as before. Nothing new is added, and no query, email or response changes.

| File | Lines | Highest complexity | Longest method (lines) | Steps now |
|---|---|---|---|---|
| `Points/PointsClient` | 501 → 534 | 48 → 24 | 38 → 31 | `digestFrom()` now calls `digestHeadIsValid()`, `awardsFrom()` and `expiringFrom()`. The 24 left is `redemptions()`, which this step did not touch. |
| `Journey/JourneyMailer` | 290 → 340 | 44 → 17 | 82 → 41 | `nextDue()` now calls `mayReceive()` (staff switch, opt-out, confirmed), `dueIn()`, `unsent()`, `inactive()`, `anchored()` and `anchorFor()`. |
| `Directory/BusinessDirectory` | 344 → 400 | 41 → 13 | 98 → 35 | `search()` now calls `filtered()`, `matchingAnyWord()`, `pageOptions()`, `unrankedPage()` and `rankedPage()`. |

**Tests first.** These ran against the unchanged code before any refactoring. All 59 passed.

- **`Points/DigestRowShapesTest`** (38 tests): each rule a digest row must meet, broken one at a time (36 cases), plus a good row read field for field, and a one-day period with no awards and nothing expiring. Before this, an unreadable expiry date and several single-rule breaks were not covered.
- **`Journey/JourneyMailNextDueGapsTest`** (10 tests): the per-run limit, the first reminder for an unconfirmed account, the age limit, the profile email's waiting hours, someone never seen active, idle for under a week, the first gone-quiet step after 90 days, a sequence staff switched off, and guidance switched off. Dry runs and direct calls only: nothing is sent.
- **`Directory/BusinessDirectorySearchGapsTest`** (11 tests): the region and size filters (not covered before), the three places a location can match, a location in the question and the location field winning over it, a `%` searched for as itself, each sort with and without words, the reasons and matched services, and the page links keeping only the filters given.

**Checks:**
- the related suites passed: points (202), journey (112), directory (33);
- full suite: 4,339 passed;
- PHPStan: clean;
- Pint: clean.


## 3c: five more High-risk files

The five remaining files with a method scoring 34 or more. As before, each long method now calls named steps in the same order, and nothing new is added.

| File | Lines | Highest complexity | Longest method (lines) | Steps now |
|---|---|---|---|---|
| `Knowledge/KnowledgeSeeder` | 344 → 391 | 39 → 17 | 124 → 53 | `parseFile()` now calls `frontMatter()`, `checkFields()` and `steps()`. The errors come out in the same order, in the same words. |
| `Api/PlatformSubscriptionEventsController` | 166 → 209 | 37 → 20 | 35 → 32 | The platform and licence shape checks now share `eventId()`, `string()`, `optionalString()`, `uuid()`, `money()`, `date()` and `periodAhead()`. The date check had been written out twice. |
| `Platforms/PlatformRefusal` | 133 → 202 | 37 → 11 | 80 → 28 | `explain()` now calls `facts()` (about the platform and the reader), `wording()`, `switchedOff()`, `unpaid()` and `toFinance()`. |
| `Workspace/PlatformActivityFeed` | 458 → 477 | 37 → 26 | 63 → 63 | `row()` now calls `dueOn()`, `complete()` and `memberId()`. The 26 left comes from reading each field with its default, which I left as it is. The 63-line method is `receive()`, untouched. |
| `Processes/ProcessDocuments` | 351 → 409 | 34 → 18 | 78 → 68 | `document()` now calls `heading()`, `sections()`, `step()`, `facts()`, `indicators()` and `platforms()`. The 18 and the 68 lines left are `send()`, untouched. |

**Tests first.** These were committed on their own (`a071b1d6`) before any refactoring, and ran against the unchanged code. All 98 passed.

- **`Knowledge/KnowledgeEntryRulesTest`** (29 tests): every rule an entry file must meet, broken one at a time, with the exact words each error gives and the order when several break at once. Also covers a good file read field for field, and that errors from earlier files are kept. Before this, most of these messages were not covered.
- **`Platforms/SubscriptionEventShapesTest`** (39 tests): every shape rule for both kinds of event, one at a time, including an impossible date such as 2026-13-45, which was not covered. A broken rule is a 400 and changes nothing; a body that keeps every rule gets past the shape check.
- **`Platforms/RefusalWordingTest`** (2 tests): every refusal page compared with a snapshot taken from the unchanged code. That is 252 pages: 14 reasons, 6 kinds of reader and 3 kinds of price. The snapshot is `tests/Fixtures/refusal-wording.json`. It holds 68 different messages and covers the activate, ask-the-owner, Dot.Finance and owner-with-no-name paths.
  - The personal workspace gets a random id on each run. I first wrote the snapshot with that id in it. When the tests ran together it failed, so the test now masks that one field. The snapshot was written again, still from the unchanged `PlatformRefusal`, and that field is the only difference.
- **`Workspace/ActivityRowRulesTest`** (26 tests): each rule a reported item must meet, one at a time; items without a usable id dropped without naming them; a good item kept field for field; and the defaults.
- **`Processes/ProcessDocumentTextTest`** (2 tests): the procedure document word for word, for a process that fills every part and one that fills almost nothing. The documents are in `tests/Fixtures/process-document-*.txt`. Before this, the measures and platforms parts were not covered.

The two snapshot tests can write their snapshots again with an environment switch. A refactoring must never need that switch; it is there for when the wording is changed on purpose.

**Checks:**
- the related suites passed: platforms and licensing (502), workspace (73), processes (214), knowledge (475);
- full suite: 4,437 passed;
- PHPStan: clean;
- Pint: clean.

**What is left.** Three methods in `app/` still score 30 or more: `NoticeWords::words()` (34), `PlatformCatalogueController::history()` (32) and `MemoryRecommendationsClient::item()` (31). 3d takes them.

## 3d: the last three methods scoring 30 or more

Each method gives one part of its work to a named step. Nothing new is added, and no sentence, history line or stored value changes.

| File | Method | Highest complexity in the method | Step now |
|---|---|---|---|
| `Knowledge/NoticeWords` | `words()` | 34 → 14 (the seminar sentences: 22) | `seminarWords()` |
| `PlatformCatalogueController` | `history()` | 32 → under 10 (the text: 26) | `historyText()` |
| `Library/MemoryRecommendationsClient` | `item()` | 31 → 22 | `rationale()` |

`historyText()` and `seminarWords()` still score in the 20s. They are lookup tables, one entry for each kind of event or notice, so the score counts entries, not branching logic. Splitting them further would only scatter one table across several places, so I left them as they are.

**Tests first.** `Refactoring/Phase3dPinsTest` (3 tests) was committed on its own (`b248791c`) before any refactoring and passed on the unchanged code. The methods are private and reached in many ways, so the test calls them directly.

- **Every notice sentence:** each kind of notice, each way a seminar can be removed, and a long title, 480 sentences in all. They are compared with `tests/Fixtures/notice-words.json`, a snapshot taken from the unchanged code.
- **Every platform history line:** each kind of event, who it shows as having acted (staff show as InfoDot), and a person who has since left.
- **One Dot.Memory recommendation:** the documented shape, every refused shape, and how each optional field is read.

**Reported, not changed.** Two notice sentences contain an em dash, which the copy rules do not allow: "You were mentioned on ..." and "Someone proposed an improvement to your solution ...". Changing wording is outside this step. They are listed for the owner, and the snapshot would be written again when they are changed.

**Checks:**
- related suites: 797 passed;
- full suite: 4,440 passed;
- PHPStan: clean;
- Pint: clean.

**Where Phase 3 ends.** No method in `app/` now scores 30 or more; the highest is 29 (`WebsiteExtractor::fromOrganization`). At the start of Phase 2 the highest was 99.
