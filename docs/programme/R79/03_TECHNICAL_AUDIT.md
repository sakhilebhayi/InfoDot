# R-79 Technical audit: architecture, data, performance, scalability, resilience

Audited: branch `audit-r79-full`, working tree of 2026-12-05 (HEAD `eed2fb8`, journey phase 6), PHP 8.5.9 locally, Laravel 12, live site https://infodot.co.za.
Method: read-only. Code reading, `grep`/`wc`, `php artisan route:list`, `vendor/bin/phpstan analyse` (run: no errors), `php artisan perf:summary` (no local records), seven plain GETs to the live public pages (three extra repeats of `/` and `/up`), prior reports R72 and R73 re-checked against today's code. No code, config, test or database was changed. No secrets read or printed. The full test suite was not run. No load was applied to production.

Scale facts counted today: 673 PHP files in `app/` (62,319 lines), 137 models, 145 migrations (170 `Schema::create`), 469 routes, 1 queued job class plus 7 queued mailables, 3 policies, 5 form-request files, 348 test files, PHPStan level 5 with 62 baselined error occurrences (51 entries).

## 1. Summary

InfoDot is a disciplined, conventional Laravel monolith. That is the right architecture for its size and hosting (one shared cPanel host with LiteSpeed, MySQL, cron). Nothing here justifies microservices. The service layer is consistent, writes that touch money, seats and bookings take row locks inside transactions (116 transactions, 63 `lockForUpdate`), every outbound HTTP call has a timeout, mail failures are caught where they matter, and several R72 performance findings were genuinely fixed (directory cap removed, scoring moved to SQL, bell counts in SQL, PHPStan baseline halved).

The weaknesses are not code style. They are (a) what the host is actually running is unknown from the repository and several safety nets are switched off by an owner setting that defaults to ON, (b) nothing about server-side performance has been measured on live data, (c) public pages are uncacheable and create a session per visitor, so scale is bought with PHP workers and the database, (d) tenant isolation depends on every query remembering a `where`, and (e) three database engines are in play (MySQL production, SQLite tests, PostgreSQL in the docs and local `.env`).

No P0. Counts: **P0 0, P1 3, P2 14, P3 11 (28 findings)**.

### Findings table

| ID | Sev | Category | Title | Component |
|---|---|---|---|---|
| INF-ARC-001 | P1 | Architecture/Ops | "Essential-only cron" defaults ON and pauses outbox flushers, payment sweeps, licence sweeps, pruning | `config/dot_cron.php:8`, `app/Console/Kernel.php:32-89` |
| INF-DB-001 | P1 | Data | Backups paused under the same switch; restore never drilled; no measured RPO/RTO | `app/Support/EssentialCron.php:11`, `docs/programme/BACKUPS.md:40` |
| INF-PERF-001 | P1 | Performance | No server-side timing evidence or load test exists; live floor is about 0.75 s TTFB even for `/up` | `app/Http/Middleware/RequestTiming.php`, live curl |
| INF-ARC-002 | P2 | Architecture | Tenant isolation is per-query convention; the global scope covers 4 of 44 team-owned models and depends on the viewer's current team | `app/Models/Concerns/HasTeamScope.php:29` |
| INF-ARC-003 | P2 | Code quality | Authorization and validation are inline: 258 `abort_if/unless`, 161 inline validations, 3 policies, 5 form-request files | `app/Http/Controllers/*` |
| INF-ARC-004 | P2 | Code quality | Oversized services (1,077 / 746 / 738 / 571 lines) | `app/Services/Seminars/SeminarService.php` and 3 more |
| INF-ARC-005 | P2 | Architecture | Query and service calls inside Blade (shell, 258 `@php` blocks, 17 views resolve services) | `resources/views/navigation-menu.blade.php:49-51` |
| INF-ARC-006 | P3 | Architecture | Scout/TNTSearch indexes sync in-request onto local disk; header search does not use it | `config/scout.php:44,120` |
| INF-ARC-007 | P3 | Code quality | Four hand-written outbox/retry tables; at least one carries its own retry logic | `app/Services/Platforms/EntitlementOutbox.php:147-200` |
| INF-ARC-008 | P3 | Code quality | Unbounded `Model::all()`/`get()` in a few places (318 `->get()` in `app/`, 7 chunk/cursor uses) | `app/Services/Reputation/ReputationEngine.php:117` |
| INF-DB-002 | P2 | Data | Three engines: MySQL (prod), SQLite (tests), PostgreSQL (docs, `.env.example`, local `.env`) | `CLAUDE.md`, `.env.example:5`, `README.md:55` |
| INF-DB-003 | P2 | Data | Money, escrow and licence ledgers cascade-delete with their team or user; 131 `cascadeOnDelete`, 0 `restrictOnDelete` | `database/migrations/2026_12_01_200000_create_gig_tables.php:36,79-139` |
| INF-DB-004 | P2 | Data | Production-only code paths (FULLTEXT, `UPDATE IGNORE`, row locks) cannot be exercised by the SQLite suite | `app/Livewire/Search.php:264`, `phpunit.xml` |
| INF-DB-005 | P3 | Data | Only 4 soft-delete migrations; retention is by hard delete jobs, and those jobs are paused by ARC-001 | `database/migrations` |
| INF-DB-006 | P3 | Data | Content is published from migrations (business packs); schema history mixed with data | `2026_12_03_100000_publish_the_first_ten_business_packs.php` |
| INF-DB-007 | P3 | Data | Double-booking prevented by an application lock on one settings row, not by a constraint; proven only on SQLite | `app/Services/Booking/Bookings.php:75` |
| INF-DB-008 | P3 | Data | `Schema::hasTable()` at run time (18 call sites), including on every scheduler tick | `app/Console/Kernel.php:62` |
| INF-PERF-002 | P2 | Performance | Every anonymous page view sets a session cookie and the page is `no-cache, private` | live headers, `config/session.php:21` |
| INF-PERF-003 | P2 | Performance | `/businesses` browse mode loads every business location into PHP and caches nothing | `app/Services/Directory/BusinessDirectory.php:211-225` |
| INF-PERF-004 | P2 | Performance | Directory word search is `LIKE '%w%'` across four relations plus a second pass for the count | `BusinessDirectory.php:81-86` |
| INF-PERF-005 | P2 | Performance | Header search: leading-wildcard LIKE off MySQL or under 3 letters; per-user x query cache keys; fan-out to other platforms | `app/Livewire/Search.php:132,264`, `app/Support/PlatformSearch.php:56` |
| INF-PERF-006 | P2 | Performance | Scheduler: about 35 commands booted from one cron, single database-queue worker per minute | `app/Console/Kernel.php:22-89` |
| INF-PERF-007 | P3 | Performance | Signed-in shell runs 3 count queries plus team lookups on every page, memoised per request only | `EnquiryService.php:308-324`, `InAppNotices.php:81-96` |
| INF-PERF-008 | P3 | Performance | Cache default is `file`; production value unknown; atomicity claims unverified | `config/cache.php:18` |
| INF-PERF-009 | P3 | Performance | Front end: 14 MB build, 2.9 MB of JS chunks, 600 KB+ hero images, no CDN evidence | `public/build` |
| INF-RES-001 | P2 | Resilience | MySQL is the single dependency for sessions, cache, queue, scheduler locks and data: one outage is a total outage | `.env.example:20-23`, `routes/web.php:673` |
| INF-RES-002 | P2 | Resilience | Several mails are sent inside the request with a 10 s transport timeout; registration and reset mail are not queued | `config/mail.php:44`, `InviteTeamMember.php:63`, `VerificationService.php:152` |
| INF-RES-003 | P3 | Resilience | Outbound platform calls fail fast but only one has `retry()`; reliability rests on outbox tables that ARC-001 can stop | `grep -e "->retry("` = 1 site |

## 2. Findings

### INF-ARC-001
**Finding ID:** INF-ARC-001 | Category: Architecture / operations | Severity: P1 (becomes P0 if verified ON in production while payments are live) | Component: `config/dot_cron.php:8` and `:18-31`; `app/Support/EssentialCron.php:15-49`; `app/Console/Kernel.php:32,44,84,87,89` | 
**Current condition:** `essential_only` is `env('DOT_CRON_ESSENTIAL_ONLY', true)`: it is ON unless the host `.env` says otherwise. The "essential" allow-list contains only mail-sending commands (`notices:digest`, `points:deliver-*`, `booking:remind`, `seminars:remind`, `licence:remind`, `ops:alert`, `ops:check`, `business:enquiry-follow-ups`, `business:verifications`, `support:retry-mail`, `journey:mail`) plus `queue:work` and the heartbeat. Everything else is skipped by `EssentialCron::apply()`, including `points:flush-outbox`, `participation:flush-outbox`, `library:flush-outcomes`, `platforms:flush-outbox`, `platforms:lifecycle`, `licence:sweep`, `seminars:sweep-payments`, `booking:expire-pending`, `gigs:release-due`, `seminars:invoice-commission`, `reputation:*`, and all prune jobs including the daily expired-cache delete and `sanctum:prune-expired`.
**Evidence:** code above; the owner memory note records the 2026-11-27 order; `php artisan dot:cron-status` lists RUNS/PAUSED but needs the host `.env`. Production value: **NOT VERIFIED** (needs `php artisan dot:cron-status` output or the host `.env` line, read by the owner).
**Root cause:** a temporary host-CPU measure (2026-11-27) expressed as a default-on code switch with an allow-list by command-name substring, so every new job is paused by default unless someone remembers to add it.
**Business impact:** if ON in production: reward points and entitlement changes queue but are not delivered to Dot.Dopemine, Dot.Memory and other platforms; pending seminar payments and holds are not swept (`holds_not_released_1h` in OpsCheck would grow); licence expiry and grace are not enforced; booking requests nobody answered are not released; retention promises (booking, notices, support, attachments) are not kept, which is a POPIA exposure.
**Technical impact:** outbox tables and `jobs` grow; expired `cache` and `personal_access_tokens` rows accumulate; `ops:check` (still allowed) will raise parked/backlog counts, which is the only signal.
**Recommended correction:** invert the default: `essential_only` defaults to false in code; the host opts in explicitly. Add the money/entitlement flushers and sweeps to the allow-list regardless of the switch, because they are state-consistency work, not "nice to have".
**Implementation approach:** change default in `config/dot_cron.php`; add a feature test asserting that `FlushEntitlementOutbox`, `SweepSeminarPayments`, `SweepLicences`, `FlushRewardOutbox` are scheduled and not skipped when the switch is on; add a `dot:cron-status` line to `/ready` or the ops mail.
**Dependencies:** owner decision to restart full cron; host CPU headroom (R-64/R-72 noted a 100% CPU event 2026-11-27).
**Acceptance criteria:** `dot:cron-status` on the host shows every non-email job RUNS or an explicit, dated, owner-recorded exception; an outbox row created in staging is delivered within two minutes.
**Verification method:** run `php artisan dot:cron-status` on the host and `schedule:list`; staging test that creates an entitlement event with the switch ON and checks delivery.
**Complexity:** S (code), M (host CPU validation).

### INF-DB-001
**Finding ID:** INF-DB-001 | Category: Data protection / recoverability | Severity: P1 | Component: `app/Support/EssentialCron.php:11-12` (comment: "nightly backups included" are paused), `docs/programme/BACKUPS.md:40` (measured restore "pending"), `docs/programme/runbooks/mysql-restore-drill.md` |
**Current condition:** the documented backup tool encrypts and verifies archives, but the MySQL restore has never been timed (BACKUPS.md:40), so RPO and RTO are unknown. The same switch as ARC-001 states it pauses nightly backups. R72 O-01 (restore not drilled) is therefore **still open**.
**Evidence:** BACKUPS.md lines 40 and 54 (`mysqldump --single-transaction --quick`, consistent for InnoDB only); migrations declare no engine, so InnoDB is assumed (**NOT VERIFIED** on the live server; needs `SHOW TABLE STATUS` or `information_schema.tables.engine`). Whether backups run today: **NOT VERIFIED** (needs newest backup timestamp from the backup log or `backups.yml` run history).
**Root cause:** operations evidence is produced by drills the owner has not scheduled (scratch database needed).
**Business impact:** a corrupted or lost database has no proven recovery time; money-adjacent ledgers (gigs, licences, seminar sales) would be restored to an unknown point.
**Technical impact:** `mysqldump` of a growing database on shared hosting competes with request traffic; no binary-log/point-in-time recovery exists in the repository.
**Recommended correction:** run the restore drill once, record RPO/RTO in BACKUPS.md, and add "age of newest verified backup" to `/ready` or `ops:check`.
**Implementation approach:** owner creates a scratch DB; follow `mysql-restore-drill.md`; add a check reading the latest `status=ok` backup line.
**Dependencies:** owner access to cPanel; ARC-001.
**Acceptance criteria:** drill report with elapsed minutes; `ops:check` flags a backup older than 26 hours.
**Verification method:** drill log; temporarily age the marker in staging and watch the alert.
**Complexity:** S to M.

### INF-PERF-001
**Finding ID:** INF-PERF-001 | Category: Performance / measurement | Severity: P1 | Component: `app/Http/Middleware/RequestTiming.php`, `config/perf.php`, `app/Console/Commands/PerfSummary.php`; live pages |
**Current condition:** the measuring tools exist and are good (per-request boot, DB ms, query count, memory; slow requests always logged, others sampled 1 in 20; `perf:summary` prints p50/p95 per route). I could not use them: there are no `perf-*.log` files in this working tree (`perf:summary` printed "No timing records yet") and I have no access to the host's `storage/logs`. So R72 M-01 ("no response time has ever been measured") is **partly closed (instrument built) but the evidence is NOT VERIFIED**: needs `php artisan perf:summary --days=7` and `--guest` output from the host.
**Evidence (my plain GETs, 2026-12-05, from a client outside the host, one sample each unless stated):**

| Page | HTTP | TTFB | Total | Bytes | Note |
|---|---|---|---|---|---|
| `/` | 200 | 0.75 s | 1.19 s | 92,324 (Brotli on) | repeats: TTFB 0.75/0.77/0.79 s, total 1.2-1.4 s |
| `/businesses` | 200 | 0.83 s | 1.07 s | 40,904 | browse mode |
| `/solutions` | 200 after 1 redirect | 1.27 s | 1.27 s | 10,696 | redirects to sign-in |
| `/login` | 200 | 1.76 s | 1.76 s | 10,696 | single slow sample, not repeated |
| `/sitemap.xml` | 200 | 0.88 s | 0.88 s | 2,196 | cached 1 h in app |
| `/up` (one `select 1`) | 200 | 1.04 s | 1.04 s | 2 | repeats 0.73/0.72/0.76 s |
| `/ready` | 200 | 0.75 s | 0.75 s | 15 | |

The trivial `/up` endpoint costs about 0.72-0.76 s. That means roughly 0.7 s of every page is network round trip plus framework boot plus the PHP-FPM/LiteSpeed hand-off, and the application's own work on `/` is only about 0.03-0.05 s on top. I cannot separate network from server time without `Server-Timing` (needs the `X-Perf-Key` secret, which I do not have and did not request).
**Root cause:** no baseline taken at data volume; shared host; no edge cache.
**Business impact:** a first-visit page that takes 1.2 s to complete is acceptable but not strong for SEO landing pages; the real risk is that nobody knows where the cliff is.
**Technical impact:** all capacity numbers below are planning estimates, not measurements.
**Recommended correction:** produce a staging copy with realistic seeded volume and a load test (section 6); read `perf:summary` from production weekly.
**Implementation approach:** see section 6; add `perf:summary --json` output into `ops:check` so p95 over 800 ms raises a count.
**Dependencies:** staging host or container; owner to share `perf:summary` output.
**Acceptance criteria:** p50/p95/p99 recorded for ten named routes at 1x and 10x seeded volume, filed in `docs/programme/`.
**Verification method:** `perf:summary` plus k6 report.
**Complexity:** M.

### INF-ARC-002
**Finding ID:** INF-ARC-002 | Category: Architecture / tenancy | Severity: P2 | Component: `app/Models/Concerns/HasTeamScope.php:29-31`; used by 4 models (`grep -rl HasTeamScope app/Models`); 44 model files mention `team_id`; 52 `foreignId('team_id')` columns in migrations |
**Current condition:** a global scope filters by `Auth::user()->currentTeam` only for 4 models (Obj, Files and the like). The other tenant-owned models rely on each controller or service adding `where('team_id', ...)`, `$team->...()` relations or a route-bound team plus a role check. The scope itself silently does nothing when nobody is signed in or the user has no current team, and it can return the wrong tenant for a user acting on a business that is not their current team.
**Evidence:** the file's own comment states the "genuinely global" design for community content; the 44 vs 4 counts above. R72 and R73 reported no tenant leak in the routes traced; I did not re-trace all 469 routes and make **no claim that a leak exists**. I did not find one in the files I read (`BusinessAppointmentsController`, `BookingPolicy`, `DeleteUser`).
**Root cause:** isolation designed as discipline, not as a mechanism.
**Business impact:** one forgotten `where` in future code exposes another company's enquiries, bookings or licences. The product is B2B, so this is the highest-consequence class of defect.
**Technical impact:** a leak cannot be caught by static analysis; only tests per route catch it.
**Recommended correction:** add an automated tenant-isolation test that, for every route with a company parameter, requests it as a user from a different company and expects 403/404; add a PHPStan or architecture test that models with `team_id` are accessed only through the team relation or a named scope.
**Implementation approach:** generate the route matrix from `route:list` in a test; start with the 15 busiest company routes.
**Dependencies:** none.
**Acceptance criteria:** the matrix test covers every company-scoped route and fails when a route is added without a rule.
**Verification method:** run the matrix; mutation check (remove one `where` and see the test fail).
**Complexity:** M.

### INF-ARC-003
**Finding ID:** INF-ARC-003 | Category: Code quality | Severity: P2 | Component: `app/Http/Controllers/**`, `app/Policies` (3 files: Booking, Enquiry, Team), `app/Http/Requests`-style files (5) |
**Current condition:** 258 `abort_if/abort_unless/abort(403)` calls, 161 inline `->validate()`/`Validator::make`, 92 `authorize()/Gate::` calls, 3 policies. R72 Q-21 ("one policy") is **partly closed** (3 now); Q-20 (inline validation, 110) is **open and worse by count** (161, though the app has grown).
**Evidence:** counts via `grep -rn`. Messages on aborts were rewritten in R73 for clarity; the logic remains scattered.
**Root cause:** feature velocity over a shared authorization layer.
**Business impact:** each new feature re-implements who-may-do-what; inconsistent status codes and wording are likely.
**Technical impact:** rules cannot be tested in one place; duplicated checks drift.
**Recommended correction:** one policy per company-owned aggregate (Business, Gig, Seminar, Licence, Verification); FormRequests for write endpoints with more than 4 fields.
**Implementation approach:** convert one controller per sprint; keep the `abort` message text; add policy unit tests.
**Dependencies:** INF-ARC-002 matrix test first, so refactors are protected.
**Acceptance criteria:** inline `abort_` count in controllers under 60; every mutation route has a policy or FormRequest.
**Verification method:** grep counts; route matrix test green.
**Complexity:** L (incremental).

### INF-ARC-004
**Finding ID:** INF-ARC-004 | Category: Code quality | Severity: P2 | Component: `app/Services/Seminars/SeminarService.php` (1,077 lines, 27 public methods), `app/Services/Gigs/GigBoard.php` (746, 33), `app/Services/Knowledge/InAppNotices.php` (738, 15), `app/Services/Platforms/Entitlements.php` (571, 15) |
**Current condition:** R72 Q-23 still open; the largest service is unchanged in size. Models are healthy (User 290 lines, Team 347).
**Evidence:** `wc -l`, `grep -c "public function"`.
**Root cause:** services grow by feature, not by aggregate.
**Business impact:** payment-adjacent seminar logic is the hardest file to review safely.
**Technical impact:** coupling, long methods, harder to test concurrency.
**Recommended correction:** split `SeminarService` along its seams (registration, payment/refund, payout/commission, moderation); no interface proliferation.
**Implementation approach:** move methods behind the same facade first, then re-point callers.
**Dependencies:** existing tests (348 files) as safety net.
**Acceptance criteria:** no service file over 500 lines; test count unchanged or higher.
**Verification method:** `wc -l`, suite on CI.
**Complexity:** M per service.

### INF-ARC-005
**Finding ID:** INF-ARC-005 | Category: Architecture | Severity: P2 | Component: `resources/views/navigation-menu.blade.php:49-51` and following; 258 `@php` blocks; 17 views call `app(\App\...)` |
**Current condition:** the shell view calls `EnquiryService::unreadCount`, `InAppNotices::bellSummary`, `$user->allTeams()` (twice) while building the menu.
**Evidence:** lines quoted above.
**Root cause:** convenience of view composition inline.
**Business impact:** every signed-in page pays for it; cannot be fragment-cached without refactoring.
**Technical impact:** queries are hidden in views, outside query-budget tests that watch controllers.
**Recommended correction:** a View Composer or a `ShellData` service that computes the shell once, caches counts for 30-60 s per user, and is the only thing the view reads.
**Implementation approach:** extract; add a query-count test for a signed-in page.
**Dependencies:** PERF-007.
**Acceptance criteria:** signed-in page issues no more than N shell queries (set N after measuring).
**Verification method:** query-count feature test.
**Complexity:** S to M.

### INF-ARC-006
**Finding ID:** INF-ARC-006 | Category: Architecture | Severity: P3 | Component: `config/scout.php:44` (`SCOUT_QUEUE` default false), `:119-121` (TNTSearch `storage_path()`); `Obj`, `Questions`, `User` use `Searchable` |
**Current condition:** index updates run inside the request that saves a model and live on the web host's local disk; TNTSearch indexes are SQLite files. The visible header search does not use Scout (it uses LIKE or MySQL FULLTEXT).
**Evidence:** config and `grep Searchable`. Whether the live host has built indexes: **NOT VERIFIED** (needs `ls storage/*.index`).
**Root cause:** Scout kept from the original stack.
**Business impact:** two search technologies to maintain; saves are slower than needed.
**Technical impact:** not usable on more than one server; unnecessary writes.
**Recommended correction:** decide: either one engine for all search (MySQL FULLTEXT now, a dedicated engine later) or remove Scout from models where it is unused.
**Implementation approach:** grep for `::search(` usage (none found in `app/` by my search) and drop unused `Searchable` traits.
**Dependencies:** none.
**Acceptance criteria:** one documented search path per feature.
**Verification method:** grep, route smoke tests.
**Complexity:** S.

### INF-ARC-007
**Finding ID:** INF-ARC-007 | Category: Code quality | Severity: P3 | Component: `app/Services/Platforms/EntitlementOutbox.php:147-200` (retry/park/backoff), tables `reward_outbox`, `participation_outbox`, `library_outcomes`, `entitlement_outbox` (`OpsCheck.php` OUTBOXES) |
**Current condition:** four outbox tables, four flush commands (`FlushRewardOutbox`, `FlushParticipationOutbox`, `FlushLibraryOutcomes`, `FlushEntitlementOutbox`). The entitlement one implements its own attempts, delays, parking and per-company ordering. Whether the other three duplicate the same logic: **NOT VERIFIED** (not read line by line).
**Evidence:** `EntitlementOutbox::retryLater`, `waitsForEarlierEvent`.
**Root cause:** same pattern grown per integration.
**Business impact:** low; a bug fix must be made four times.
**Technical impact:** duplication; four every-minute commands each boot the framework.
**Recommended correction:** a small shared `Outbox` base (claim, send, backoff, park) used by all four.
**Implementation approach:** extract after reading the other three; keep table names.
**Dependencies:** ARC-001 decision.
**Acceptance criteria:** one retry implementation; existing outbox tests green.
**Verification method:** tests.
**Complexity:** M.

### INF-ARC-008
**Finding ID:** INF-ARC-008 | Category: Code quality / scalability | Severity: P3 | Component: `app/Services/Reputation/ReputationEngine.php:117` (`ReputationRingFlag::all()->filter(...)`); also `app/Livewire/Moderation/Topics.php:55`, `GrowthCentreController.php:144` |
**Current condition:** whole-table loads and in-PHP filtering of JSON `member_ids`. Most batch commands are correctly chunked (`chunkById` in digests, reminders, reputation).
**Evidence:** line quoted. 318 `->get()` calls in `app/`; I did not audit each.
**Root cause:** small tables at today's size.
**Business impact:** negligible now.
**Technical impact:** grows with ring flags; JSON search in PHP.
**Recommended correction:** query with a JSON contains on MySQL or a join table.
**Implementation approach:** replace on the next reputation change; add an `Larastan` rule or a code review checklist for `::all()`.
**Dependencies:** none.
**Acceptance criteria:** no `::all()` on a table that can grow with users.
**Verification method:** grep.
**Complexity:** S.

### INF-DB-002
**Finding ID:** INF-DB-002 | Category: Data / documentation | Severity: P2 | Component: `CLAUDE.md` ("PostgreSQL 16"), `.env.example:5` (`DB_CONNECTION=pgsql`), local `.env` (`pgsql`, database `infodot_pilot`), `README.md:55` ("MySQL in production, SQLite in tests"), `docs/programme/BACKUPS.md` (MySQL), `PRODUCTION_DEPLOYMENT.md:4-33` (SQLite path) |
**Current condition:** four documents give three engines. Production is MySQL according to the README, R72 and the CI `migrations-mysql` job (`.github/workflows/ci.yml:283-298`). **Production engine is documented, not directly verified** (needs `SELECT VERSION()` or the host `DB_CONNECTION`). `PRODUCTION_DEPLOYMENT.md` still describes SQLite on the host. R72 O-14 ("stale deployment guide") is **still open**.
**Evidence:** files cited.
**Root cause:** documents not corrected when the host moved.
**Business impact:** a new engineer or an incident responder follows the wrong guide.
**Technical impact:** local development on PostgreSQL does not exercise MySQL-specific code (see INF-DB-004).
**Recommended correction:** one truth: production MySQL version, local docker MySQL; correct `CLAUDE.md`, `.env.example`, `PRODUCTION_DEPLOYMENT.md`.
**Implementation approach:** doc edit plus `.env.example` change; add a CI check that `.env.example` DB driver equals the CI MySQL job.
**Dependencies:** owner confirms live version.
**Acceptance criteria:** no document names PostgreSQL or SQLite as production.
**Verification method:** grep.
**Complexity:** S.

### INF-DB-003
**Finding ID:** INF-DB-003 | Category: Data integrity / retention | Severity: P2 | Component: `database/migrations/2026_12_01_200000_create_gig_tables.php:20,36,79,81,93,105,119,139` (cascade from team, user and gig); licence tables (`licence_batches` team cascade at the create migration line 20 and 45); `grep cascadeOnDelete` = 131, `nullOnDelete` = 67, `restrictOnDelete` = 0 |
**Current condition:** deleting a company or user cascades to child ledgers (gigs, gig events, ratings, disputes, licence batches and assignments). Seminar ticket sales are better: `seminar_ticket_sales.user_id` is `nullOnDelete` (create migration line 39). `DeleteUser` erases deliberately through `SeminarDataEraser`, `BookingDataEraser`, `GigDataEraser`, and refuses deletion while others depend on the business, so the cascade is mostly a backstop. Whether financial-record retention (for example five-year tax record keeping) is met for gig and licence ledgers: **NOT VERIFIED** (needs a legal/accounting rule and a check that Finance, not InfoDot, holds the authoritative ledger).
**Evidence:** migration lines above; `DeleteUser.php` flow.
**Root cause:** default `cascadeOnDelete` pattern.
**Business impact:** if Finance is not the system of record for every amount, deletion of a business destroys money history.
**Technical impact:** an accidental team delete is irreversible except from backup (see DB-001).
**Recommended correction:** for ledger/event tables, `restrictOnDelete` or `nullOnDelete` plus anonymisation; soft-delete teams for 30 days.
**Implementation approach:** one migration per ledger family; change erasers to anonymise rather than delete where a retention rule applies.
**Dependencies:** owner/legal retention decision; Finance integration confirmation.
**Acceptance criteria:** deleting a team with a gig history leaves anonymised ledger rows or is refused.
**Verification method:** feature test on MySQL CI job.
**Complexity:** M.

### INF-DB-004
**Finding ID:** INF-DB-004 | Category: Data / test fidelity | Severity: P2 | Component: `phpunit.xml` (SQLite `:memory:`), `app/Livewire/Search.php:264` (MySQL-only FULLTEXT path), `app/Console/Commands/ConsolidateOfficialAccount.php:223` (driver-specific SQL), 5 migrations with `DB::statement`/`getDriverName` |
**Current condition:** the 3,000-plus tests run on SQLite. CI has a MySQL job that runs migrations and seeders only (`ci.yml:283`). The production search path, row-lock concurrency, `UPDATE IGNORE`, collation and case-sensitivity are not exercised by the suite. R73 itself recorded "The MySQL path could not be run locally".
**Evidence:** code and CI file above.
**Root cause:** cost of running MySQL in CI.
**Business impact:** a defect in the production-only path ships and is found by users.
**Technical impact:** lock and ordering behaviour differ between engines (SQLite serialises writes).
**Recommended correction:** add a small MySQL-backed test group (search, booking race, seat purchase, outbox claim) run in the existing MySQL service container.
**Implementation approach:** `phpunit` testsuite `mysql` with `DB_CONNECTION=mysql`; start with 10 tests.
**Dependencies:** CI minutes.
**Acceptance criteria:** CI fails if the FULLTEXT boolean query is invalid on MySQL.
**Verification method:** CI run.
**Complexity:** M.

### INF-DB-005
**Finding ID:** INF-DB-005 | Category: Data / retention | Severity: P3 | Component: migrations touching `softDeletes` (4 files: likes, comments, answers, associates) |
**Current condition:** 3 models use `SoftDeletes`. Audit history is good by design: dedicated append-only event tables (`booking_events`, `gig_events`, `support_events`, `verification_events`, `business_profile_events`, `platform_entitlement_events`, `team_licence_events`, `referral_events`, `account_suspension_events`, `business_investigation_events`). Retention is by scheduled prune commands (`attachments:prune`, `notices:prune`, `booking:retention`, `support:prune`, `ux:prune`, `invitations:prune`, `seminars:prune`), all of which are paused by ARC-001 when the switch is ON. A general admin-action audit table was not found (**NOT VERIFIED**: grep for a single admin audit model returned nothing relevant; needs product confirmation that per-domain events are sufficient).
**Evidence:** `Kernel.php` prune lines; migration list.
**Root cause:** per-feature audit design.
**Business impact:** retention depends on cron.
**Technical impact:** event tables grow without a documented size budget.
**Recommended correction:** document retention per table in one place; add row-count growth to `ops:check`.
**Implementation approach:** table in `docs/programme/POPIA_INVENTORY.md` cross-referenced to the prune command.
**Dependencies:** ARC-001.
**Acceptance criteria:** every table with personal data has a retention line and a job.
**Verification method:** doc review plus `schedule:list`.
**Complexity:** S.

### INF-DB-006
**Finding ID:** INF-DB-006 | Category: Data / migrations | Severity: P3 | Component: `database/migrations/2026_12_03_100000_publish_the_first_ten_business_packs.php`, `2026_12_03_110000_upgrade_the_first_ten_business_packs.php`, `2026_12_03_200000_publish_the_payroll_pack.php` |
**Current condition:** content publication is done as migrations. All 145 migrations define `down()`; CI runs them on MySQL.
**Evidence:** file names; `grep -L "function down"` found none missing.
**Root cause:** convenient deploy hook.
**Business impact:** low.
**Technical impact:** content changes cannot be re-run or reviewed as data; rollbacks lose content.
**Recommended correction:** use seeders or an idempotent `content:publish` command.
**Implementation approach:** leave history, use commands going forward.
**Dependencies:** none.
**Acceptance criteria:** no new content migrations.
**Verification method:** review.
**Complexity:** S.

### INF-DB-007
**Finding ID:** INF-DB-007 | Category: Data / concurrency | Severity: P3 | Component: `app/Services/Booking/Bookings.php:75` (`BookingSetting ... lockForUpdate()`), `app/Services/Booking/Availability.php:359`, bookings indexes (`team_id,starts_at,ends_at` non-unique) |
**Current condition:** overlapping appointments are prevented by locking a per-business settings row and re-checking availability inside the transaction, which is a valid approach on InnoDB. There is no database constraint for overlap (MySQL has none). The duplicate guard for enquiries was moved inside the transaction per R72 P-32 (**NOT RE-VERIFIED** in `EnquiryService`).
**Evidence:** lines cited.
**Root cause:** engine limitation.
**Business impact:** a double-booking under concurrency would be visible to customers.
**Technical impact:** correctness proven only by SQLite tests, which serialise.
**Recommended correction:** a parallel-request test on MySQL (two PHP processes booking the same slot) in the DB-004 group.
**Implementation approach:** `pcntl_fork` or two `artisan` processes with a barrier.
**Dependencies:** DB-004.
**Acceptance criteria:** exactly one of N concurrent bookings succeeds, repeated 50 times.
**Verification method:** the test.
**Complexity:** M.

### INF-DB-008
**Finding ID:** INF-DB-008 | Category: Data / performance | Severity: P3 | Component: `app/Console/Kernel.php:62` (`->when(... Schema::hasTable('jobs') && DB::table('jobs')->exists())`), 18 `hasTable` call sites in `app/` (for example `OpsCheck`) |
**Current condition:** schema introspection and an `exists()` run on every scheduler tick (every minute) and in ops checks; on MySQL `hasTable` queries `information_schema`.
**Evidence:** quoted code.
**Root cause:** defensive code from the time migrations might be absent.
**Business impact:** small constant load.
**Technical impact:** wasted queries.
**Recommended correction:** drop the `hasTable` guards for tables that migrations always create; keep the `jobs` check only as `config('queue.default') !== 'sync'`.
**Implementation approach:** edit; run suite.
**Dependencies:** none.
**Acceptance criteria:** zero `information_schema` queries on a scheduler tick.
**Verification method:** query log in staging.
**Complexity:** S.

### INF-PERF-002
**Finding ID:** INF-PERF-002 | Category: Performance / scalability | Severity: P2 | Component: live response headers of `/` (`cache-control: no-cache, private`; `set-cookie: infodot_session` and `XSRF-TOKEN` for an anonymous GET); `config/session.php:21` (default driver `database`), `.env.example:23` |
**Current condition:** every anonymous visit, including bots, starts a session. With the database driver this is a row insert (and cleanup by lottery 2/100) per visitor. No public page can be served from a shared cache. Which driver production uses: **NOT VERIFIED** (needs the host `SESSION_DRIVER`).
**Evidence:** `curl -sI https://infodot.co.za/`, config.
**Root cause:** Laravel `web` middleware group for all routes, including marketing pages.
**Business impact:** an SEO or bot spike increases database writes and slows signed-in users.
**Technical impact:** `sessions` grows; the LiteSpeed cache cannot help.
**Recommended correction:** serve public marketing, library and directory pages without starting a session (a `public` route group without `StartSession`, `ShareErrorsFromSession`, CSRF), with `Cache-Control: public, max-age=60, stale-while-revalidate`.
**Implementation approach:** group the 15 sitemap routes first; keep CSRF only where a form posts.
**Dependencies:** cookie banner and CSRF on the home page forms must be checked.
**Acceptance criteria:** anonymous GET of `/` sets no cookie and returns cacheable headers; sessions insert rate falls.
**Verification method:** `curl -I`, DB row growth.
**Complexity:** M.

### INF-PERF-003
**Finding ID:** INF-PERF-003 | Category: Performance | Severity: P2 | Component: `app/Services/Directory/BusinessDirectory.php:211-225` (`places()`), `:147` (`browse()`), `:237` (`sizes()`); `app/Http/Controllers/BusinessDirectoryController.php` (calls all of them when not searching) |
**Current condition:** the file contains no `Cache::` calls. In browse mode, `places()` fetches every row of `business_locations` and every `team_profiles.location` for listed businesses into PHP collections and groups them in PHP, for guests too. R72 P-21 and P-28 are **still open** (P-21 partly: the search list is skipped when browsing; the browse side is uncached).
**Evidence:** lines cited; live `/businesses` 0.83 s TTFB on today's small dataset.
**Root cause:** correctness-first implementation.
**Business impact:** the directory is the public growth page and will be the first to degrade.
**Technical impact:** O(listed businesses) rows and memory per view.
**Recommended correction:** group in SQL (`select city, count(*) group by`), cache 10 minutes with a tag-free key per viewer class (guest vs signed-in).
**Implementation approach:** `Cache::remember('directory:places:guest', 600, ...)`; invalidate on business publish.
**Dependencies:** a real cache store (PERF-008).
**Acceptance criteria:** `/businesses` browse issues at most 8 queries and no result set larger than 50 rows.
**Verification method:** query-count test; load test at 10k businesses.
**Complexity:** S.

### INF-PERF-004
**Finding ID:** INF-PERF-004 | Category: Performance | Severity: P2 | Component: `app/Services/Directory/BusinessDirectory.php:81-86` (OR of `LIKE '%w%'` over `teams.name`, `team_profiles` x5 columns, `business_services` x2, `business_categories`), count query at the `getCountForPagination` calls |
**Current condition:** scoring and paging are now in SQL (R73-P1 delivered: the 600-candidate cap is gone, so R72 P-20 is **closed**). The predicate is still a leading-wildcard LIKE across four tables via `EXISTS`, plus the count executes the same predicate again. No index can serve it. R72 P-22 is **open**.
**Evidence:** code lines above; EXPLAIN **NOT VERIFIED** (needs `EXPLAIN` on the live-size database).
**Root cause:** relevance wanted without an index structure.
**Business impact:** search latency grows linearly with listed businesses.
**Technical impact:** table scans with per-row subqueries; MySQL CPU on shared hosting.
**Recommended correction:** a denormalised `directory_search` text column per team (name, services, categories, industry) with one FULLTEXT index, queried with `MATCH ... AGAINST` for candidate ids, then the existing scorer.
**Implementation approach:** column maintained by the same service that edits profile and services; MySQL-only migration guarded by driver; fallback LIKE on SQLite.
**Dependencies:** DB-004 MySQL tests; measured before/after.
**Acceptance criteria:** p95 under 300 ms at 100k seeded businesses on the staging MySQL.
**Verification method:** k6 plus `EXPLAIN`.
**Complexity:** M.

### INF-PERF-005
**Finding ID:** INF-PERF-005 | Category: Performance | Severity: P2 | Component: `app/Livewire/Search.php:132,146` (cache key `search:s:u{user}:t{team}:{md5}`), `:264` (`booleanQuery` MySQL only), `app/Support/PlatformSearch.php:56` (`Http::pool`, 3 s timeout) |
**Current condition:** FULLTEXT is used on MySQL for 3+ letter words (R73 delivered; R72 P-23 **partly closed**); otherwise `LIKE '%q%'` on long description columns. Cache entries are per user, per team and per query, so a shared cache fills with near-unique keys. The external fan-out to other platforms runs within the request.
**Evidence:** code lines; live behaviour **NOT VERIFIED**.
**Root cause:** per-user visibility rules mixed into the cache key.
**Business impact:** header search runs on every page for signed-in users; it is the most frequent query.
**Technical impact:** low cache hit rate at scale; a slow partner platform adds up to 3 s to a keystroke.
**Recommended correction:** cache candidate ids by query only, apply per-user visibility afterwards; make the platform fan-out a separate deferred Livewire call with a 1 s budget.
**Implementation approach:** two-step lookup; `wire:init` for external results.
**Dependencies:** PERF-008.
**Acceptance criteria:** same query by two users is one database hit; header search p95 under 250 ms excluding the external section.
**Verification method:** query-count test; k6.
**Complexity:** M.

### INF-PERF-006
**Finding ID:** INF-PERF-006 | Category: Performance / scalability | Severity: P2 | Component: `app/Console/Kernel.php:22-89` (about 35 scheduled commands; 7 every minute), `:61` (`queue:work --stop-when-empty --max-time=50`) |
**Current condition:** one cron entry boots the framework, then each due command boots again as a separate process (some `runInBackground`). R72 P-30 (one pass, no budget) is **improved** (separate `withoutOverlapping` commands, `runInBackground`), but the cost of about 7 process boots per minute remains on the same host as the web workers (a host CPU event happened on 2026-11-27 per project memory). Queue throughput is one worker for at most 50 s per minute and latency up to about 60 s.
**Evidence:** `Kernel.php`; CPU incident from the owner memory note, not from this repo.
**Root cause:** no always-on worker on shared hosting.
**Business impact:** queued mail and outbox delivery lag under load.
**Technical impact:** CPU contention between cron and web.
**Recommended correction:** merge the four outbox flushers into one `outbox:flush` command; move to a supervised worker (VPS or a host that allows daemons) before 10k users.
**Implementation approach:** one command iterating the four outboxes with a time budget.
**Dependencies:** ARC-007.
**Acceptance criteria:** at most 3 process boots per minute from the scheduler.
**Verification method:** `schedule:list`, host process accounting.
**Complexity:** M.

### INF-PERF-007
**Finding ID:** INF-PERF-007 | Category: Performance | Severity: P3 | Component: `app/Services/Enquiries/EnquiryService.php:308-324` (two count queries with subquery joins), `app/Services/Knowledge/InAppNotices.php:81-96` (one aggregate, memoised in request attributes), `resources/views/navigation-menu.blade.php` (`allTeams()->count()` then a loop) |
**Current condition:** R72 P-24/P-25 are **improved** (counts in SQL, per-request memo) but not cached across requests. `user_notices` has a covering index `(user_id, read_at, id)` (migration line 33).
**Evidence:** code; `perf:summary` average queries per page **NOT VERIFIED**.
**Root cause:** shell computed on each render.
**Business impact:** small per-page cost multiplied by every signed-in page.
**Technical impact:** 3 to 5 queries per page that could be 0 with a 30 s cache.
**Recommended correction:** see ARC-005.
**Implementation approach:** cache with invalidation on notice or enquiry write.
**Dependencies:** PERF-008.
**Acceptance criteria:** shell adds 0 queries on a warm hit.
**Verification method:** query-count test.
**Complexity:** S.

### INF-PERF-008
**Finding ID:** INF-PERF-008 | Category: Performance / reliability | Severity: P3 | Component: `config/cache.php:18` (`CACHE_DRIVER` default `file`), `.env.example:15` (`database`), local `.env` (`file`) |
**Current condition:** code uses the cache for rate limiting, per-day mail caps (`Cache::increment` in `BookingNotifier`), digest claim locks (`Cache::add` in `NoticeDigests`), the heartbeat and `onOneServer()` scheduler locks (only 1 `Cache::lock` call in app code). The production store is **NOT VERIFIED** (needs host `CACHE_DRIVER`). R72 P-29 claimed file-cache increments are not atomic; I did not re-test this, so I carry it forward as **unverified**. A daily job deletes expired database cache rows (`Kernel.php:75`) but that job is paused by ARC-001 when ON.
**Evidence:** files cited.
**Root cause:** shared host without Redis/Memcached.
**Business impact:** duplicate digests or exceeded caps if atomicity fails.
**Technical impact:** `onOneServer()` needs a lock-capable store; file and database stores both support it.
**Recommended correction:** database cache with the prune job running, then Redis when the host moves.
**Implementation approach:** set env; add a test that asserts `Cache::add` is exclusive on the configured store.
**Dependencies:** owner confirms store.
**Acceptance criteria:** documented store; atomic add test.
**Verification method:** test on staging with the production store.
**Complexity:** S.

### INF-PERF-009
**Finding ID:** INF-PERF-009 | Category: Performance / front end | Severity: P3 | Component: `public/build` (14 MB), `public/build/assets/*.js` total 2,926,688 bytes across chunks (largest `seminar-room` 581 KB, `analytics-chart` 541 KB), hero images `jhb-city-1600` 675 KB, `jhb-skyline-1920` 631 KB, `market` 617 KB (names in the build; the live page loads `jhb-skyline-1920-BR0Jr15e.jpg`) |
**Current condition:** the homepage HTML is 92 KB Brotli-compressed; it loads `app.js`, `landing.js`, `dot-ui-core.min.js` and Livewire. The large chunks are route-specific (seminar room, analytics). Image weight on the homepage was not measured on the wire (**NOT VERIFIED**; needs a browser network capture). R72 P-34 is **partly open**.
**Evidence:** `ls -lS`, page source.
**Root cause:** photographic heroes served as JPEG.
**Business impact:** mobile first load on weak networks.
**Technical impact:** bandwidth from a shared host with no CDN.
**Recommended correction:** AVIF/WebP with `srcset`; put static assets behind a CDN.
**Implementation approach:** build step for images.
**Dependencies:** CDN account.
**Acceptance criteria:** home page transfer under 600 KB on first view.
**Verification method:** WebPageTest or Lighthouse.
**Complexity:** S.

### INF-RES-001
**Finding ID:** INF-RES-001 | Category: Resilience | Severity: P2 | Component: `.env.example:20-23` (`CACHE_DRIVER=database`, `QUEUE_CONNECTION=database`, `SESSION_DRIVER=database`), `routes/web.php:673-676` (`/up` runs `select 1`; 500 when the database is down) |
**Current condition:** when MySQL is unreachable: no page renders (session start fails even for guests), no job runs, no lock is held. This is honest (health fails loudly, no false green) but there is no static fallback page or maintenance mode automation. If production still uses the file cache, the dependency is smaller.
**Evidence:** `/up` code; `RequestTiming` explicitly guards against the DB being unreachable (`RequestTiming` try/catch), so monitoring does not make it worse.
**Root cause:** single-tenant host with one database.
**Business impact:** a database outage is a total outage, including the marketing pages.
**Technical impact:** no degraded mode.
**Recommended correction:** after PERF-002, public pages no longer need the database for sessions; add a static 503 page served by the web server when `/up` fails (uptime workflow already exists in `.github/workflows/uptime.yml`).
**Implementation approach:** session-less public group; static error document.
**Dependencies:** PERF-002.
**Acceptance criteria:** with MySQL stopped in staging, `/` still returns 200 from cache or a branded 503 within 1 s.
**Verification method:** stop DB in staging; curl.
**Complexity:** M.

### INF-RES-002
**Finding ID:** INF-RES-002 | Category: Resilience | Severity: P2 | Component: `config/mail.php:44` (`MAIL_TIMEOUT` 10 s), `app/Actions/Jetstream/InviteTeamMember.php:63,120`, `app/Services/Verification/VerificationService.php:152`, `app/Services/Notifications/AccountMail.php:107,142` (`sendNow`), `app/Services/Support/SupportMailer.php:37-105` (`sendNow`); not queued mailables: `VerificationEmailCode`, `NoticeMail`, `LicenceNotice`, `JourneyMail`, `PointsExpiryReminder`, `PointsDigestMail`, `OpsAlert` |
**Current condition:** failure handling is careful: invitation and verification-code mail catch the transport exception, log only the class and undo the side effect; booking and enquiry mail catch `\Throwable` so a mail outage never fails the business action; `SendNoticeEmail` and seven mailables are queued with backoff and `failed()`; `ops:check` counts `failed_jobs` in the last 24 h (`OpsCheck.php:89`). The weakness: some sends are in-request, so an SMTP stall holds a PHP worker up to 10 s per message, and account/support mail uses `sendNow` on purpose. Whether the queue runs in production (`QUEUE_CONNECTION`) is **NOT VERIFIED**; R73 noted the queue cron log was stale at the time.
**Evidence:** code and R73 line 84.
**Root cause:** wanting immediate delivery for security and support mail.
**Business impact:** during a mail-provider incident, sign-up and invitation pages become slow before they fail.
**Technical impact:** worker exhaustion on shared hosting (few PHP workers).
**Recommended correction:** lower `MAIL_TIMEOUT` for in-request sends to 4 s, or queue them with a `dispatchAfterResponse()`; keep the fail-safe catches.
**Implementation approach:** `Mail::to()->queue()` with `afterCommit`; retain the synchronous path as fallback when `QUEUE_CONNECTION=sync`.
**Dependencies:** a working queue (ARC-001, PERF-006).
**Acceptance criteria:** with the SMTP host black-holed, `POST` of an invitation returns within 2 s and the mail retries.
**Verification method:** staging with a dropped SMTP port.
**Complexity:** S to M.

### INF-RES-003
**Finding ID:** INF-RES-003 | Category: Resilience | Severity: P3 | Component: outbound HTTP in `app/Services/Points/PointsClient.php:497`, `Licensing/FinanceCheckout.php:87`, `Licensing/FinanceEntitlements.php:73`, `Licensing/FinanceCompanies.php:35`, `Participation/ParticipationClient.php:224`, `Library/MemoryRecommendationsClient.php:194`, `Platforms/EntitlementOutbox.php:113`, `Support/MembershipWebhook.php:68`, `Support/PlatformSearch.php:56`, `Seminars/LiveKit.php:64`, `Sso/BackchannelLogoutService.php:54`; `grep -e "->retry("` = 1 site |
**Current condition:** every call checked sets a timeout (2 to 8 s, connect timeout 3 s on the money and points clients); `PointsClient` also short-circuits the rest of a request after one connection failure and caches the summary 60 s, so a Dopemine outage degrades the profile page instead of breaking it. Payment: money movements (checkout, gig escrow events, ticket events, subscription events) go through Dot.Finance, and callbacks arrive on `api/finance/*` with their own throttles; InfoDot holds state and events, not card data (**NOT VERIFIED**: Paystack integration lives in Dot.Finance, which is out of scope here). A Finance outage makes checkout fail with a message after at most 8 s; the licence and gig reconciliation path is `api/licences/reconcile/{teamUuid}`.
**Evidence:** timeouts confirmed by reading each call site; circuit breaking is hand-rolled in `PointsClient`.
**Root cause:** reliability by outbox, not by retry middleware.
**Business impact:** low if outboxes run; high if ARC-001 is ON.
**Technical impact:** no shared circuit breaker; each client re-implements failure handling.
**Recommended correction:** one `OutboundHttp` factory with timeouts, a per-host circuit breaker and structured logging; keep outboxes.
**Implementation approach:** small class wrapping `Http::`; migrate clients one at a time.
**Dependencies:** ARC-007.
**Acceptance criteria:** a staging test with the Finance host down returns the checkout error within 3 s and does not exhaust workers.
**Verification method:** blackhole host test.
**Complexity:** M.

## 3. Verified strengths

- Consistent service layer; controllers are thin to medium (largest controller 338 lines, `GigsController`). Largest models are 347 and 290 lines.
- PHPStan level 5 passes with no errors (run today); the baseline fell from 134 (R72) to 62 occurrences, and `phpstan-baseline.max` is 62, so it cannot silently grow.
- Concurrency: 116 `DB::transaction` uses, 63 `lockForUpdate`, unique keys for duplicate guards (`seminar_registrations (seminar_id,user_id)`, `team_user`, `user_notices (user_id,kind,ref)`), `Cache::add` claims before sending digests.
- Schema: 145 migrations, all with `down()`; 237 foreign-key declarations, about 298 index/unique declarations; composite indexes on the hot tenant paths (`enquiries (team_id,status)`, `(team_id,updated_at)`, `bookings (team_id,status,starts_at)`, `user_notices (user_id,read_at,id)`); CI runs every migration on real MySQL 8.
- Append-only event tables per domain give a real audit history for bookings, gigs, support, verification, licences, entitlements, referrals, suspensions.
- Batch work is chunked (`chunkById`) in digests, reminders, reputation; reputation recalculation resumes with a cursor and a time budget.
- Outbound calls all have timeouts; the points client fails fast and degrades; mail failures never undo business actions; failed mail is logged by class only (no address leakage).
- Observability: request id on every log line, request timing middleware, `perf:summary`, `ops:check` for parked outboxes and failed jobs, `/ready` (heartbeat) and `/up` (real DB check).
- Lazy-loading is forbidden in production (logged, not thrown) and a test opens busy pages with lazy loading forbidden (R73).
- The architecture is proportionate: monolith on shared hosting is a fair choice for the stage; no case for microservices today.

## 4. Could not verify

| Item | Evidence needed |
|---|---|
| Production `.env` values: `DB_CONNECTION`, `CACHE_DRIVER`, `SESSION_DRIVER`, `QUEUE_CONNECTION`, `DOT_CRON_ESSENTIAL_ONLY`, `MAIL_*`, `PERF_*` | owner-read of host `.env` names and values excluding secrets, or `php artisan config:show` output |
| Which scheduled jobs actually run | `php artisan dot:cron-status` on the host |
| Server-side p50/p95, queries per page, memory | `php artisan perf:summary --days=7` (and `--guest`) from the host; or `Server-Timing` via the `X-Perf-Key` secret |
| Production table sizes, engine (InnoDB), indexes in use, slow query log | `information_schema` counts, `SHOW CREATE TABLE`, `EXPLAIN` of the directory and header search on live-size data |
| Newest verified backup, restore time | backup log tail, drill report |
| Whether the queue worker delivers mail in production | row count in `jobs`, `failed_jobs`, last `queue:work` run |
| Opcache, PHP-FPM worker count, LiteSpeed cache config, PHP memory limit on the host | host phpinfo or cPanel values |
| Whether every company route enforces tenancy | the route matrix test proposed in ARC-002 |
| Dot.Finance / Paystack behaviour | out of scope; Finance repository audit |
| Image and JS weight on the wire for the home page | browser network capture |

## 5. Prior findings status (re-verified against today's code)

| Prior | Topic | Status today |
|---|---|---|
| R72 P-20 | Directory 600-candidate cap | **Closed** (no cap; SQL scoring and paging, `BusinessDirectory.php:98-130`) |
| R72 P-21 | `/businesses` uncached work for guests | **Open** for browse mode (PERF-003); search list skipped when browsing |
| R72 P-22 | LIKE across four tables | **Open** (PERF-004) |
| R72 P-23 | Header search scans and fan-out | **Partly closed** (FULLTEXT on MySQL, 60 s cache) / residual PERF-005 |
| R72 P-24/25 | Notices counts in PHP, uncached shell counts | **Partly closed** (SQL aggregates, per-request memo; PERF-007) |
| R72 P-26 | Answers N+1 | Fixed per R73; guarded by a lazy-load test (not re-run) |
| R72 P-27 | Lazy-loading guard | **Open**: logs only in production (`AppServiceProvider.php:116`) |
| R72 P-28 | Places grouped in PHP | **Open** (PERF-003) |
| R72 P-29 | File cache on shared hosting | **Unverified** (PERF-008); expired-row prune added but paused by ARC-001 |
| R72 P-30 | Minute jobs in one pass | **Improved** (separate commands; PERF-006) |
| R72 P-31..33 | Inbox stats, duplicate guard, LIKE wildcards | LIKE escaping verified in directory (`escapeLike`); the rest NOT RE-VERIFIED |
| R72 P-34 | Front-end weight | **Partly open** (PERF-009) |
| R72 M-01 | Nothing measured | **Instrument built, evidence not seen** (PERF-001) |
| R72 Q-20 | Inline validation | **Open** (161 now; ARC-003) |
| R72 Q-21 | One policy | **Partly closed** (3 policies) |
| R72 Q-22/24 | Booking time parsing; unreferenced classes | NOT RE-VERIFIED |
| R72 Q-23 | Large services | **Open** (ARC-004) |
| R72 Q-27 | PHPStan baseline 134 | **Closed in substance** (62, level 5 clean) |
| R72 O-01 | MySQL restore not drilled | **Open** (DB-001) |
| R72 O-03/O-04 | Deploy snapshot, smoke check | NOT RE-VERIFIED (out of this brief) |
| R72 O-14 | Stale deployment guide | **Open** (`PRODUCTION_DEPLOYMENT.md` still describes SQLite; DB-002) |
| R72 E-06 | Mail sent in request, `QUEUE=sync` | **Partly closed** (default now `database`; 7 mailables queued; production NOT VERIFIED; RES-002) |
| R73 P1 | Directory and header search in SQL, measured | **Partly closed** (scored in SQL; no measurement) |
| R73 P3 | Lazy-load guard logs only | **Open** |

## 6. Scaling scenarios (planning scenarios, not current traffic)

These are estimates built from the code paths above and the single measurement that a trivial request costs about 0.75 s from outside. They are not measurements of capacity. Assume one shared MySQL host with LiteSpeed and a handful of PHP workers (exact count NOT VERIFIED).

| Scenario | Registered users (planning) | What will hurt first | What to do before it hurts |
|---|---|---|---|
| 1k | 1,000 users, tens of concurrent | Nothing structural. Risks are operational: ARC-001 (jobs paused), DB-001 (unproven restore), PERF-001 (no baseline). Cron CPU contention (PERF-006) is the only capacity item. | Fix ARC-001, drill restore, take the first `perf:summary` and k6 baseline. |
| 10k | about 10,000 users, hundreds of concurrent peaks | `sessions` writes from anonymous traffic (PERF-002); directory browse and search (PERF-003/004); header search per keystroke (PERF-005); minute-cron process boots (PERF-006); in-request mail (RES-002); single database queue worker latency. | Session-less cacheable public pages; cache `places()`/`browse()`; a denormalised FULLTEXT column; merge outbox flushers; confirm MySQL buffer pool and slow-query log; start moving to a VPS with a supervised worker. |
| 100k | about 100,000 users | The shared host stops being viable: PHP worker count, `cache`/`sessions`/`jobs` tables hitting the primary database, notice digest and journey mail loops (chunked, serial: `NoticeDigests` runs per user with several queries), outbox table scans, `LIKE` scans over directory tables, per-user cache cardinality. | Redis for cache, sessions, queue; supervised queue workers (Horizon or plain `queue:work`); CDN in front of public pages; MySQL read replica for search and directory; dedicated search engine for directory and Q&A; background shell counts; partition or prune event tables; separate the Reverb websocket server if it is used. |
| 1M | about 1,000,000 users | Primary database write rate (sessions gone, but notices, events, points outbox, reputation snapshots), `user_notices` and `*_events` growth, reputation recalculation window (`--budget=80` over 03:40-06:40 cannot cover 1M users), fan-out writes for notifications, email provider limits. | Multiple stateless web nodes; managed MySQL with replicas; partitioning or archival for event tables; incremental (event-driven) reputation instead of nightly sweep; dedicated mail provider with webhooks for suppression; per-tenant rate limits. Only here consider splitting identity (OIDC provider) from the product, with evidence from profiling. |
| 10M | about 10,000,000 users | Single-writer database, global unique indexes (email, reference), identity provider traffic for every sign-in across platforms (OIDC token, back-channel logout), search and recommendation workloads. | Sharding or a distributed SQL decision, separate identity service, event streaming for outbox traffic, regional read replicas. This is a different company; do not design for it now. |

### Safe non-production load-test strategy

1. Build a **staging** environment that is not the production host: same PHP version and MySQL 8 (not SQLite), with `APP_ENV=staging`, its own database and its own mail sink (Mailpit or log), and no real Finance, Dopemine or Memory URLs (point to stubs).
2. Seed with the existing `DemoInstaller`/factories to named volumes: 1k, 10k and 100k users; 500, 5k and 50k listed businesses with services and locations; 100k Q&A rows; 1M `user_notices`. Seeding must be a script, repeatable, and never touch production.
3. Tool: k6 (already named in R72-8). Scenarios: anonymous browse of `/`, `/businesses` (browse, search with 1 and 3 words, with filters), library pages; signed-in dashboard, inbox, bell, header search (typing bursts of 5 queries); booking a slot with 20 concurrent users on the same slot (check exactly one wins); enquiry send; notice digest and journey mail jobs run with 100k eligible users.
4. Stages: smoke (1 virtual user), baseline (10), load (target concurrency for the scenario), stress (2x), soak (1 hour). Record p50/p95/p99, error rate, DB CPU, slow query log, PHP-FPM saturation, memory.
5. Observe with `RequestTiming` (set `PERF_LOG=true`, `PERF_SAMPLE=1` in staging), MySQL `performance_schema`, `EXPLAIN` of the directory and search queries.
6. Gate: nothing is run against `infodot.co.za`; any read of production is limited to the handful of plain GETs already done. Acceptance for 10k: p95 under 500 ms for cached public pages and under 800 ms for signed-in pages; zero 5xx; DB CPU under 60 percent; no job backlog older than 5 minutes.
7. Also test failure injection in staging: stop MySQL, black-hole SMTP, make the Finance stub return 500 and time out, and fill the `jobs` table with 100k rows.

## 7. Scores (0 to 10)

| Area | Score | Reasoning |
|---|---|---|
| Application architecture | **6.5** | Proportionate monolith, clean service layer, outbox pattern for cross-platform consistency, honest health endpoints. Held down by tenant isolation by convention (ARC-002), logic in views (ARC-005), a temporary ops switch that silently stops essential consistency jobs by default (ARC-001), and a split between Scout and ad-hoc search. |
| Code quality | **7.0** | PHPStan level 5 clean, baseline halved, strong test culture (348 test files), careful error handling and comments that explain reasons. Lost on inline authorization/validation counts (ARC-003) and 500 to 1,077 line services (ARC-004). |
| Database architecture | **6.5** | Good keys, composite indexes, event tables, row locking, MySQL CI migration job. Lost on engine confusion in docs (DB-002), cascading deletion of ledgers (DB-003), tests that do not run on the production engine (DB-004), unproven restore (DB-001). |
| Performance | **4.5** | Instrumented but not measured; trivial request costs about 0.75 s from outside; public pages are uncacheable and start sessions; directory and search paths still scan; no load test. Several earlier hot paths were fixed. |
| Scalability | **4.0** | Fine to about 10k on this host with fixes; no path past 100k without Redis, workers, CDN and a read replica; scheduler design and database-as-everything are the limits. |

**Evidence for each:** sections 2 and 3. **Missing evidence:** section 4.

**What 9 or 10 needs**
- Architecture: tenant-isolation test matrix over every company route; one shared authorization layer; shell and search behind cached view-models; cron switch inverted and money jobs un-pausable; one outbox implementation; documented decision records for the host move.
- Code quality: inline `abort_` under 60, FormRequests on all larger writes, no service over 500 lines, PHPStan level 6 with a baseline under 20, mutation or MySQL concurrency tests.
- Database: MySQL-backed test group in CI, restore drill with measured RPO/RTO, retention table per entity with working jobs, ledger tables protected from cascade, point-in-time recovery, slow-query evidence at seeded volume.
- Performance: week of production `perf:summary` p50/p95 per route filed, k6 results at 10x volume, session-less cacheable public pages, FULLTEXT directory, p95 targets met.
- Scalability: staging load tests at 10k and 100k seeded volumes, Redis and supervised workers (or an equivalent documented plan with a trigger metric), CDN, failure-injection results.
