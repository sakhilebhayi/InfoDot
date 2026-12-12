# InfoDot refactoring: Phase 5 interim report (Medium-risk files)

Phase 5 has two halves, as approved by the owner on 2026-12-12 (`PHASE_4_CLOSE_OUT.md`, section F): first the 222 Medium-risk files nobody had read, then the Low-risk ones. **The first half is done.** This short report puts that result on record before the Low-risk files start. The full Phase 5 close-out, with every deliverable A to G and the before and after measurements, comes at the end of the phase.

The step by step detail is in `PHASE_5_LOG.md`.

## What was done

Six steps, one PR each, each stacked on the one before:

| Step | PR | Files | New tests | Code changed |
|---|---|---|---|---|
| 5a middleware | #570 | 25 | 26 | 7 class descriptions |
| 5b controllers | #571 | 38 | 106 | 5 files: 4 long methods split, 1 duplicate removed |
| 5c Points and Licensing | #572 | 27 | 88 | 3 files: long methods split |
| 5d console commands, Jetstream and Fortify actions | #573 | 27 | 71 | 10 descriptions, 1 command split |
| 5e models, mails, policies, providers, listeners | #574 | 47 | 47 | 4 descriptions |
| 5f the remaining services and small classes | #575 | 58 | 178 | 3 long methods split, 1 description |
| **Total** | | **222** | **516** | |

Every step followed the same rules: the new tests were written first, committed on their own and passed on the unchanged code; only then was anything changed; behaviour was kept exactly. Most files needed nothing: they are described, readable and covered, and are marked "Reviewed - no change required".

## The long methods split

Each was split into named steps that run in the same order, with every branch pinned by tests first.

| File | Highest score | Longest method |
|---|---|---|
| `AttachmentController` | 17 → 9 | 66 → 37 |
| `Api/Connect/PersonContextController` | 15 → 11 | 70 → 54 |
| `Admin/Platforms/InfrastructureController` | 19 → 14 | 60 → 48 |
| `BusinessProfileController` | 13 → 13 | 68 → 60 |
| `Points/RewardOutbox` | 11 → 8 | 54 → 39 |
| `Licensing/LicenceLifecycle` | 11 → 11 | 66 → 53 |
| `Licensing/LicenceReminders` | 14 → 9 | 62 → 48 |
| `Console/Commands/JourneyMailCheck` | 17 → 8 | 58 → 31 |
| `Platforms/EntitlementOutbox` | 14 → 9 | 71 → 44 |
| `Processes/StepNotices` | 18 → 10 | 79 → 53 |
| `Ops/OpsCheck` | 16 → 5 | 74 → 31 |

5b also replaced two copies of the same "signed in to this platform recently" check with one, `SsoPlatformSession::signedInRecently()`.

The three outboxes (points, entitlements, process reminders) now read the same way: claim a row, send it, settle the answer.

## Where the register stands

| Risk | Read | Not yet read |
|---|---|---|
| High (41) | 41 | 0 |
| Medium (322) | 322 | 0 |
| Low (845) | 25 | 820 |
| Not rated (37) | 18 | 19 |

**Files reviewed:** 402 of 1,245 (32%), counting Complete, Tests passed and Reviewed together, up from 180 at the end of Phase 4. One Medium file, `TrustHosts`, is read but stays "Improvement identified": it is not approved to change.

## Checks at the end of 5f

- full suite: 5,402 passed, 9 incomplete, 4 skipped (4,912 after 5a);
- PHPStan: clean, baseline 58 of 58, no new accepted errors in the whole phase;
- Pint: clean.

Coverage after Phase 5 is not measured yet; it will come from CI for the close-out, as for Phases 3 and 4.

## Found, not fixed

Each step's log lists what it found. None was fixed, because the brief keeps behaviour unchanged; each needs the owner's decision. The ones most worth a look:

- **Wording people see:** four messages with em dashes (business categories, verification evidence, the verification and identity desks); "renew with 1 licences"; mixed validation wording in the account actions; security notices that read awkwardly because the date is added at the end; `ops:check` joining three long names to their counts.
- **Things that quietly go wrong:**
  - a licence reminder to an owner with no email is recorded as sent;
  - the account-closed email skips its name clean-up (Blade still escapes it);
  - an unknown security notice kind sends the "two-factor turned off" email;
  - process reminders are sent with an empty secret, and a step due today gets no reminder;
  - a support enquiry with no mailbox is never retried once a mailbox is set;
  - Dot.Forms forms could never be linked if Dot.Forms ever sends real uuids.
- **Checks in the wrong order or missing:**
  - the gig board validates before its visibility check;
  - ending a business relationship does not check its status;
  - the invite "already in company" check is case-sensitive;
  - a platform sign-in is recorded for a missing account or a switched-off platform;
  - a bad mention fails part-way, after earlier mentions were already told.
- **Set-up:** no trusted proxy is configured (5a).

## Next

The Low-risk half of Phase 5: 820 Low-risk files and the 19 not yet rated. They are small and mostly covered, so they go folder by folder in larger steps, with tests written first only where coverage is thin or a method is long. The plan for those steps is the first thing in the next PR.
