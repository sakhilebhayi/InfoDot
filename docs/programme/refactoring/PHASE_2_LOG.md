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

## Next, as approved

1. `NavSection`: turn the 99-branch method into a route-to-area table, with a test that every named route keeps its area and breadcrumbs.
2. `AppServiceProvider::boot()`: split it into named methods, keeping the same order.
3. The large services, one at a time, tests first:
   - `ProcessService` and `GigBoard`;
   - then `InAppNotices`, `AttachmentService` and `TeamMediaService`;
   - `SeminarService` and `Entitlements` last.
4. Views and CSS, in the design direction.
