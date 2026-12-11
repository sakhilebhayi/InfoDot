# InfoDot refactoring, Phase 1: inventory and baseline

Brief `INFODOT_CODEBASE_REFACTORING.md`, sections 3, 4, 12 and 13. Phase 1 is discovery and measurement only: no file under `app/`, `resources/`, `routes/`, `config/` or `database/` changed. It records the "before" that every later phase is compared with.

Measured on 2026-12-11 at main `12383c45`, PHP 8.4, on a local copy with the test database (SQLite in memory). Test coverage comes from CI's coverage job on the same day (run 48820661244), because no coverage driver is installed locally and adding one is a new tool.

## 1. Summary

InfoDot is in better shape than a typical codebase of its size:
- every test passes;
- line coverage is 93%;
- code style and PHPStan are clean;
- there are no known vulnerable packages;
- duplication is low.

The work is concentrated in about 40 files: a few large services, one navigation class whose decision method scores 99, and a handful of unused or half-used pieces. A rewrite is neither needed nor justified.

| Area | Baseline | How measured |
|---|---|---|
| Size | 759 PHP files in `app/` (73,970 lines, 3,636 methods); 411 Blade views (24,548 lines); 23 JS files (3,001 lines); 5 CSS files (15,808 lines); 535 routes; 192 migrations | `tools/measure.php`, `wc`, `route:list` |
| Tests | 4,071 tests, 90,297 assertions: all pass; 4 skipped, 9 incomplete; 187 s | Full PHPUnit run with JUnit timings |
| Coverage | Lines 93.44% (23,574 of 25,228); methods 80.61%; classes 51.77% | CI coverage job (pcov), report artifact |
| Static analysis | PHPStan level 5: 0 errors beyond the baseline, which accepts 62 errors in 51 entries | `phpstan analyse`, `phpstan-baseline.neon` |
| Code style | Pint: passes | `pint --test` |
| PHP dependencies | `composer audit`: no advisories. Majors behind: Laravel 12 → 13, Livewire 3 → 4, Scout 10 → 11, Guzzle 7 → 8, laravel-openid-connect 3 → 4; 9 minor or patch updates | `composer audit`, `composer outdated --direct` |
| JS dependencies | `npm audit`: 0 vulnerabilities | `npm audit` |
| Front-end build | Builds. Main CSS 510 kB (83 kB compressed), main JS 210 kB (69 kB). Seminar room 548 kB and analytics chart 535 kB, both loaded only on their own pages. One Vite config warning. | `npm run build` |
| Complexity | Most complex method per file: median 5, 90th percentile 17. 53 files have a method scoring 20 or more; 8 score 40 or more. 20 methods are 80 lines or longer. | `tools/measure.php` |
| Duplication | 61 repeated 8-line blocks across files, in 12 groups of files | `tools/duplicates.py` |
| Routes | 444 behind sign-in; 399 rate limited. Every POST needs sign-in or a rate limit, apart from 4 framework endpoints and 2 developer tools (section 5). | `route:list` |
| CI | 14 workflows. The main CI runs tests, PHPStan with a baseline guard, composer audit, the front-end build and advisories, coverage (reported, not gating), browser accessibility, MySQL migrations, and fake-host checks for cron, docroot, backups and access logs. | `.github/workflows/` |

## 2. The register

`REGISTER.csv` lists 1,205 files: every PHP file in `app/`, every Blade view, the JS, the CSS and the route files. For each file it gives:
- type and purpose, from the class description;
- lines, methods and the most complex method's score;
- the longest method, imports and line coverage;
- whether it is in a sensitive area;
- risk, observations and status;
- empty columns for changes, tests and regression, to be filled in as each file is worked on.

**Risk:**
- **High:** a method scoring 30 or more; or 500 lines or more; or a sensitive area (money, licences, sign-in, identity, verification, points, seminars, middleware) with a method scoring 15 or more, or with coverage under 85% in a file of 100 lines or more.
- **Medium:** a method scoring 15 or more; or 250 lines or more; or any sensitive area; or coverage under 80%.
- **Low:** everything else.

**Result:** 43 High, 320 Medium, 842 Low.

**Status:**
- **Improvement identified** (141 files): a method scoring 20 or more, a method of 80 or more lines, 500 or more lines, coverage under 70%, a view of 300 or more lines, or 8 or more inline styles.
- **Not reviewed:** everything else.

Every file still needs reading in Phase 2. No file is marked reviewed because it was measured.

Generated files are left out of the register: `vendor/`, `node_modules/`, `public/build`, compiled views and caches. Migrations, config, factories and seeders are inventoried by count in section 1 and reviewed as groups in Phase 2. Their risk is data change, not code quality.

## 3. Where the work is (High risk, by the score of the most complex method)

| File | Score | Lines | Coverage | Observation |
|---|---|---|---|---|
| `app/Support/NavSection.php` | 99 | 208 | 100% | One method maps every route to its area and breadcrumbs. A lookup table would make it data, not branches. |
| `app/Services/Seminars/SeminarService.php` | 50 | 1,092 | 93% | The only file over 1,000 lines, with tickets, refunds, rooms and hosts in one class. Money: needs regression tests first. |
| `app/Providers/AppServiceProvider.php` | 49 | 361 | 96% | `boot()` is 248 lines: rate limiters, gates, macros and listeners in one method. |
| `app/Services/Points/PointsClient.php` | 48 | 501 | 97% | Calls to the points platform. |
| `app/Services/Knowledge/InAppNotices.php` | 45 | 819 | 90% | One method is 111 lines. |
| `app/Services/Journey/JourneyMailer.php` | 44 | 290 | 97% | Sends mail: careful, no live sending in tests. |
| `app/Services/Directory/BusinessDirectory.php` | 41 | 344 | 98% | Filter and search building. |
| `app/Services/Attachments/AttachmentService.php` | 41 | 509 | 87% | File uploads: security-sensitive. |
| `app/Services/Knowledge/KnowledgeSeeder.php` | 39 | 344 | 90% | One method is 124 lines. |
| `app/Http/Controllers/Api/PlatformSubscriptionEventsController.php` | 37 | 153 | 94% | Signed webhook from Finance. |
| `app/Services/Platforms/PlatformRefusal.php` | 37 | 133 | 94% | |
| `app/Services/Workspace/PlatformActivityFeed.php` | 37 | 458 | 97% | |
| `app/Services/Processes/ProcessDocuments.php` | 34 | 351 | 85% | |
| `app/Services/Attachments/TeamMediaService.php` | 34 | 310 | 89% | One method is 112 lines. |
| `app/Http/Controllers/PlatformCatalogueController.php` | 32 | 304 | 95% | |
| `app/Services/Library/MemoryRecommendationsClient.php` | 31 | 198 | 96% | |
| `app/Services/Platforms/Entitlements.php` | 30 | 572 | 94% | Licences and access: needs regression tests first. |
| `app/Services/Processes/ProcessService.php` | 22 | 662 | 82% | Large, and less covered than most. |
| `app/Services/Gigs/GigBoard.php` | 14 | 747 | 77% | Large, and the least covered large service. |

The full list, with the Medium files, is in `REGISTER.csv`.

**Complex and less tested** (a method scoring 15 or more, coverage under 85%):
- `SsoPlatform` command, 67%;
- `PlatformNotices`, 69%;
- `ConsolidateOfficialAccount` command, 74%;
- `MentionService`, 76%;
- `ProcessService`, 82%;
- `GigEscrowEventsController`, 83%;
- `Sso/BrandingImages`, 84%;
- `JourneyMailCheck`, 84%.

These get regression tests before any change (brief section 8).

**Least tested overall:** `Livewire/SolutionImprovements` (30% of 60 statements). The scheduled commands `SweepSeminarPayments`, `SendSeminarReminders` and `SendLicenceReminders` have no coverage; they are thin wrappers, but their services should be checked.

## 4. Duplication (12 groups)

| Files | Repeated blocks | Note |
|---|---|---|
| `business/processes/edit` and `review-template` views | 18 | The same step editor twice: a shared partial |
| `DeliverPointsDigests` and `DeliverPointsExpiryWarnings` commands | 14 | The same delivery loop |
| `solutions/index` and `topics/show` views | 6 | The same solution list |
| `Jetstream/AddTeamMember` and `InviteTeamMember` | 5 | Jetstream's own code, kept close to upstream: change only if needed |
| `Platforms/Moderators` and `PlatformAdministrators` | 4 | The same grant and revoke logic |
| `landing.js` and `tools.js` | 4 | |
| `BookingFeature`, `GigFeature`, `JourneyDeskFeature`, `WorkspaceFeature` | 2 | The same feature-switch reader four times |
| `BackfillAchievements` and `BackfillTopicBadges` commands | 2 | |
| `questions/view` and `solutions/view` views | 2 | |
| `errors/403` and `errors/404` views | 2 | |
| `Moderation/Library` and `Moderation/Queue` components | 1 | |
| `earn/index` and `earn/packs` views | 1 | |

## 5. Findings to decide, not to fix in passing

1. **Laravel Cashier (Stripe) is installed but unused.** Payments are Dot.Finance's. The webhook route is switched off (`Cashier::ignoreRoutes()`), and only the `Billable` trait on `User` uses the package. Removing it is a dependency change. Cashier runs its own migrations from the package, so production most likely has its `subscriptions` and `subscription_items` tables and the Stripe columns on `users`. Removing the package would leave those in place, and dropping them would be a separate, backed-up step. **Needs approval.**
2. **`app/Models/Search.php`** is a MySQL full-text search trait, used by `Steps`. Nothing calls the scope it adds, and InfoDot runs on PostgreSQL. Likely dead code: confirm, then remove.
3. **`TrustHosts` middleware** is commented out in the HTTP kernel, so the file is unused, and the app does not check the `Host` header. Whether production needs it depends on the host and proxy setup, which this phase did not read. It is a security item to verify, not to switch on blind.
4. **Developer routes.** `_boost/browser-logs` and `_ignition/*` appear in `route:list` on a development copy. They must not be registered in production: confirm with production settings (debug off). Nothing was read from the live host.
5. **Major upgrades** (Laravel 13, Livewire 4, Scout 11, Guzzle 8, laravel-openid-connect 4) are outside a refactor: each needs its own approval and plan (brief section 6).
6. **One stylesheet of 15,067 lines** (`resources/css/infodot.css`) and 314 inline `style=""` attributes in 77 views. Not a speed problem at 83 kB compressed, but hard to maintain. Inline styles also bypass the design tokens. Splitting it is a front-end task with visual checks, done in the design direction.
7. **No local coverage driver.** CI measures coverage with pcov. Measuring it locally as well would need pcov installed on the machine. That is not needed while CI reports it.

## 6. What this phase could not verify

- **Error rates in production:** live logs, `.env` and the database are not read under the standing rules. Sentry is configured, so the owner can export an error summary.
- **Response times and slow queries in production:** not measured. Locally, the slowest tests are the interaction sweeps (up to 11.6 s each). That is a measure of the tests, not of the site.
- **Behaviour against PostgreSQL:** local tests use SQLite. CI also runs migrations on MySQL, but the suite does not run on PostgreSQL, which is what production uses.
- **Real-time features** (Reverb, seminar rooms) and outside services (Finance, Points, LiveKit) are only tested with fakes.

## 7. Proposed order for Phase 2 (file-by-file review)

Each step is small, reversible and keeps behaviour unchanged. Regression tests come first where coverage is thin.

1. **Remove what is unused**, with approval where it is a dependency: the `Search` trait, the `TrustHosts` file (after item 3 is decided), and Cashier (after approval).
2. **Low-risk duplication:**
   - the step editor partial;
   - the points delivery loop;
   - the feature-switch reader;
   - the moderator and administrator grant logic.
3. **`NavSection`:** turn the 99-branch method into a route-to-area table, with a test that checks every named route still maps to the same area and breadcrumbs.
4. **`AppServiceProvider::boot()`:** split into named methods (rate limiters, gates, listeners) with no change in order.
5. **The large services, one at a time, tests first:**
   - `ProcessService` and `GigBoard`, the least covered;
   - then `InAppNotices`, `AttachmentService` and `TeamMediaService`;
   - `SeminarService` and `Entitlements` last, since they handle money and access.
6. **Views and CSS** in the design direction, after the code.

The register is updated as each file moves through the statuses in brief section 13. The scripts in `tools/` re-measure the "after", for comparison with this baseline.

## 8. Needs the owner

- Approval to remove Laravel Cashier (item 5.1).
- A decision on host-header checking in production (item 5.3), which needs the host and proxy setup.
- Approval of the Phase 2 order above, or changes to it.
- Optional: a Sentry error summary for the error-rate baseline.
