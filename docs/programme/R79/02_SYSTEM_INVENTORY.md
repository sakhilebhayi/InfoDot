# R-79 System inventory (InfoDot)

Branch `audit-r79-full`, audited 2026-12-05. Read-only. Every number below was measured on this working tree by the command shown; nothing is estimated. "NOT VERIFIED" marks what the working tree cannot prove.

Prior audits (R72, R73) scores were not used. See `06_BUSINESS_FUNCTIONALITY_AUDIT.md` for the status of each prior finding.

## 1. Platform and runtime

| Item | Value | Evidence |
|---|---|---|
| Framework | Laravel 12.74.0 (lock `v12.74.0`) | `php artisan about`, `composer.lock` |
| PHP | `^8.4` required; local runtime 8.5.9; CI 8.4 only | `composer.json`, `php artisan about`, `.github/workflows/ci.yml:19` |
| UI | Livewire 3.8.11, Alpine 3, Tailwind 4, DaisyUI 5, Vite 8 | `composer.lock`, `package.json` |
| Auth stack | Fortify + Jetstream 5 (teams, invitations, account deletion, 2FA), Sanctum 4, Passport 13 + `jeremy379/laravel-openid-connect` (InfoDot is the OIDC provider) | `composer.json`, `config/jetstream.php:45-49`, `config/fortify.php:135-142` |
| Search | Laravel Scout 10.25 + TNTSearch driver 16.2 (used only for duplicate detection); MySQL FULLTEXT; SQL `LIKE` | `composer.lock`, `app/Models/Solutions.php:41`, `app/Livewire/Search.php`, `app/Http/Controllers/PagesController.php:107-132` |
| Realtime | Reverb 1.x, Echo, pusher-js | `composer.json`, `package.json` |
| Payments | `laravel/cashier` 16.6 installed (R72 F-03: unused); money flows go through Dot.Finance signed callbacks | `composer.json`, `routes/api.php:52-80` |
| Other deps | Sentry, smalot/pdfparser (document import), livekit-client (seminar rooms), staudenmeir adjacency list, gsap, chart.js, apexcharts, leaflet | `composer.json`, `package.json` |
| Database | Production MySQL (docs/programme/R63_AUDIT_AND_PLAN.md:20); `.env.example` says `pgsql`; PHPUnit uses in-memory SQLite. Three engines in play | `.env.example:12`, `phpunit.xml:27-28` |
| Queue | `QUEUE_CONNECTION=database` in `.env.example`; worker is `queue:work database --stop-when-empty --max-time=50` scheduled every minute (so no resident worker); `sync` under PHPUnit | `.env.example:23`, `php artisan schedule:list`, `phpunit.xml:32` |
| Cache / session | `file` cache, `database` sessions (local `about`) | `php artisan about` |

## 2. Code measurements (`app/`)

Total PHP lines in `app/`: 62,319 (`find app -name '*.php' | xargs cat | wc -l`).

| Layer | Count | Notes |
|---|---:|---|
| Controllers (`app/Http/Controllers`) | 112 files | 71 at root; Admin 9, Api 10, Earn 5, Gigs 2, Oidc 3, Onboarding 6, Analytics 1, Auth 1, Knowledge 1, Questions 1, Solutions 1, Concerns 1 |
| Livewire components (`app/Livewire`) | 20 files | Answers, Associates, Comment, Comments, DotSwitcher, EcosystemWidget, HiddenNotice, PlatformLink, ReportContent, Search, SolutionConfirmations, SolutionImprovements, VerifySolution, Moderation (Library, Queue, Topics), Profile (1), Teams (3) |
| Models (`app/Models`) | 142 files | includes Concerns (6 traits), Traits (1), Passport subfolder; the knowledge models are named `Questions`, `Solutions`, `Steps`, `Associates`, `Search` (plural names, inherited) |
| Services (`app/Services`) | 181 files in 31 namespaces | largest: Platforms 16, Booking 16, Points 15, Licensing 15, Knowledge 11, Seminars 10 |
| Jobs | 1 (`SendNoticeEmail`) | all other background work is artisan commands on the scheduler |
| Console commands | 62 files | 39 scheduler entries (`php artisan schedule:list`) |
| Policies | 3 (`BookingPolicy`, `EnquiryPolicy`, `TeamPolicy`) | the rest is inline checks and global scopes (`HasKnowledgeVisibility`, `IsModerated`, `HasTeamScope`) |
| Form Requests | 3 (all under `Http/Requests/Booking`) | validation is inline in controllers (R72 Q-20 still true) |
| Middleware | 27 | `EnsurePlatformAdmin`, `EnsureModerator`, `RequireTwoFactorForRole`, `RefuseDemonstrationAccount`, `ExplainFailedUpload`, `VerifyKnowledgeSignature`, `SecurityHeaders`, `Oidc/*` |
| Mail classes | 21 | |
| Events / Listeners | 11 / 12 | Knowledge events forward to Points and Memory (`ForwardKnowledgeEventTo*`) |
| Notifications | 2 | in-app notices are a custom service (`Services/Knowledge/InAppNotices.php`, 738 lines), not Laravel notifications |
| Support classes | 43 | |
| Migrations | 145 files, 170 `Schema::create` statements | newest `2026_12_05_170000_create_journey_skips_and_mail_settings.php` |
| Factories / seeders | 25 / 2 (`DatabaseSeeder`, `DemoSeeder`) | |
| Blade views | 373 | |
| Config files | 57 | |

## 3. Routes (`php artisan route:list --json`, 469 entries)

Route files: `web.php` (680 lines), `admin.php` (84), `api.php` (81), `oauth.php` (50), `jetstream.php` (46), `channels.php`, `console.php`.

| Measure | Count |
|---|---:|
| Total route entries | 469 (includes 3 `_ignition` debug routes and 5 `livewire/*` framework routes present because this is a local, debug-enabled run) |
| By verb (HEAD excluded) | POST 238, GET 218, DELETE 13, PUT 6, PATCH 1, OPTIONS 1 |
| Behind `Authenticate:sanctum` | 349 |
| Behind `EnsureEmailIsVerified` | 356 |
| Behind `EnsurePlatformAdmin` | 38 |
| Behind `EnsureModerator` | 36 |
| Reachable without sign-in (no Authenticate, no admin guard; excludes `_ignition`, `livewire`, `up`) | 73 |

Top URI prefixes: `business` 93, `moderation` 45, `admin` 38, `seminars` 38, `earn` 25, `gigs` 22, `user` 17, `notifications` 13, `api` 12, `platforms` 12, `journey` 9, `oauth` 7, `onboarding` 7, `points` 7, `solution` 6, `teams` 6.

The 73 public routes fall into: marketing and legal pages; the business directory (`/businesses`, `/business/{team}`, `/business/{team}/book`); the public Earn pages and idea finder; `/solution-results` (public knowledge search); signed unsubscribe links (journey, notices); OIDC discovery (`/.well-known/openid-configuration`, `/oauth/jwks`, `/oauth/token`, `/oauth/end-session`); server-to-server callbacks under `/api/finance/*`, `/api/licences/reconcile/{teamUuid}`, `/api/seminars/livekit-webhook`, `/api/ecosystem/*`, `/api/knowledge/candidates`; `/auth/ecosystem`; health (`/ready`, `/status`); `/csp-report`; `/cookie-consent`; `/attachments/{attachment}` (decides per file in code, `AttachmentController::authorizeView`).

Throttling is by named limiter on nearly every mutating route (examples: `questions/add` 10/min, `solution/add` 10/min, `attachments` upload 30/min, `solution-results` 30/min, `journey/discovery` 20/min).

## 4. Feature areas and their code (measured by route prefix and namespace)

| Area | Routes (prefix) | Main code |
|---|---|---|
| Registration, login, reset, verification, 2FA | `register`, `login`, `forgot-password`, `reset-password`, `email/verify`, `user/two-factor-*` (Fortify) | `Actions/Fortify/*`, `FortifyServiceProvider`, `Rules/DeliverableEmailDomain`, `Middleware/RequireTwoFactorForRole` |
| Company onboarding and profile | `onboarding/*` (7), `business/*` (93) | `Onboarding/BusinessController`, `Services/Onboarding/CompanyCapture`, `BusinessProfileController` |
| Journey (nine stages) | `journey/*` (9), `solution/{id}/save` | `Services/Journey/*` (7 files), `Onboarding/{Discovery,Growth,Knowledge,JourneyStep}Controller`, `config/journey.php` |
| Teams and invitations | `teams/*` (6), `team-invitations/{invitation}` (signed) | `Jetstream` actions in `Actions/Jetstream/*` (9), `TeamInvitationController`, `TeamPolicy` |
| Business directory and search | `businesses`, `business/{team}` | `Services/Directory/BusinessDirectory` (343 lines), `FeaturedPlacement` |
| Knowledge: questions, solutions, answers, comments | `questions*`, `question/*`, `solution*`, `solutions*`, Livewire | `Questions/QuestionsController`, `Solutions/SolutionsController`, `Livewire/{Answers,Comments,SolutionImprovements,SolutionConfirmations,VerifySolution}`, `Services/Knowledge/*` |
| Search | `/solution-results`, header search | `PagesController::solution_search_results`, `Livewire/Search`, `Services/Knowledge/SimilarContent`, `Support/PlatformSearch` |
| Mentions | `mentions/search` | `Services/Knowledge/MentionService`, `PickerController` |
| Attachments | `attachments*` (4) | `Services/Attachments/*` (2), `AttachmentController`; sniffed MIME, size and pixel limits |
| Moderation | `moderation/*` (45) | `Services/Knowledge/ModerationService`, `Livewire/Moderation/*`, `ContentReport`, `ModerationAppeal` |
| Notifications | `notifications*` (13) | `InAppNotices`, `SendNoticeEmail`, `NotificationPreferences`, `notices:digest` |
| Booking | `business/{team}/booking*`, `my-bookings*` | `Services/Booking/*` (16), `BookingPolicy`, 5 commands |
| Enquiries and inbox | `inbox*`, `business/{team}/message` | `Services/Enquiries/*`, `EnquiryPolicy` |
| Licensing and seats | `teams/{team}/licences/*`, `api/licences/*` | `Services/Licensing/*` (15), `FinanceCheckout`, `licence:sweep`, `licence:remind` |
| Platforms and SSO | `platforms/*` (12), `oauth/*`, `api/ecosystem/*` | `Services/Platforms/*` (16), `Services/Sso/*`, `EcosystemWidget` |
| Seminars, gigs, earn, referrals, points, reputation | `seminars` 38, `gigs` 22, `earn` 25, `points` 7 | `Services/{Seminars,Gigs,Earn,Points,Reputation}/*` |
| Admin | `admin/*` (38), `moderation/*` (45) | `routes/admin.php`, `Http/Controllers/Admin/*` (9) |
| Support desk, privacy, UX signals, ops | `support*`, `admin/support` | `Services/{Support,Privacy,Ux,Ops}/*` |

## 5. Scheduled tasks (39 entries, `php artisan schedule:list`)

Every minute: `ops-heartbeat`, `queue:work database --stop-when-empty --max-time=50 --tries=3 --timeout=60`, `points:flush-outbox`, `participation:flush-outbox`, `library:flush-outcomes`, `platforms:flush-outbox`, `platforms:lifecycle`.
Every 5 minutes: `seminars:sweep-payments`, `licence:sweep`. Every 10 minutes: `ops:alert`, `reputation:recalculate --resume --budget=80`, `seminars:remind`, `booking:remind`, `support:retry-mail`. Every 15 minutes: `ops:check`, `gigs:release-due`, `booking:expire-pending`. Every 30 minutes: `seminars:award-hosts`.
Hourly: `journey:mail`, `referrals:advance`, `points:deliver-expiry-warnings`, `licence:remind` (minute 20), weekly and monthly `points:deliver-digests`.
Daily and monthly: `attachments:prune`, `business:verifications`, `business:enquiry-follow-ups`, `onboarding:prune-imports`, `reputation:detect-rings`, `seminars:prune`, `support:prune`, `notices:digest`, `booking:retention`, `invitations:prune`, `notices:prune`, `cache:prune-expired`, `sanctum:prune-expired`, `ux:prune`, `seminars:invoice-commission` (monthly).

Not scheduled (62 commands minus the above): account suspend/restore, moderator and admin grants, demo install/remove, `knowledge:seed`, `platforms:sync`, licence report, backfills. `scout:import` is not scheduled anywhere in the repository (`grep -rn "scout:" routes app tools .github` returns nothing). The TNT index is only maintained by model events (`SCOUT_QUEUE` defaults to `false`, `config/scout.php:44`).

## 6. Integrations and external services

| Service | Direction | Where | Auth of the channel |
|---|---|---|---|
| Dot.Finance | in: gig escrow, ticket, platform subscription events, plans, licence reconcile; out: checkout | `routes/api.php:52-76`, `Api/*EventsController`, `FinanceCheckout` | HMAC-SHA256 over `{timestamp}.{body}` (`PlatformSubscriptionEventsController` header comment) plus `finance-callbacks` throttle |
| Dot platforms (Files, Docs, Sheet, Forms, ...) | out: handoff tokens, search fan-out, resource registry | `EcosystemHandoff`, `Support/PlatformSearch`, `Api/ResourceRegistryController` | per-platform bearer compared with `hash_equals` (`ResourceRegistryController.php:83`) |
| Dot.Points, Dot.Memory | out: knowledge events | `Listeners/ForwardKnowledgeEventTo{Points,Memory}`, `Services/Points/PointsClient` | server to server |
| Dopemine | out | `config/services.php` (`dopemine`) | secret |
| LiveKit | in webhook, out room tokens | `Api/SeminarRoomWebhookController`, `livekit-client` | `livekit-webhook` throttle; signature not read in this audit (NOT VERIFIED) |
| Mail | out | SMTP via `config/mail.php`; mailgun/postmark/ses keys present in `config/services.php` | |
| Sentry | out | `config/sentry.php` | DSN owner-held (NOT VERIFIED) |
| Reverb / Pusher | websockets | `routes/channels.php` | `broadcasting/auth` |
| OIDC clients (satellite platforms) | InfoDot is the provider | `routes/oauth.php`, `Http/Controllers/Oidc/*` (3) | OAuth |

## 7. Infrastructure and delivery

| Component | Evidence |
|---|---|
| Shared cPanel host, single crontab, `flock` runner | `docs/programme/BACKUPS.md`, memory note, `tools/test-dot-cron.sh` |
| 14 GitHub workflows | `ls .github/workflows` (access-log-review, access-log-window, app-folder-guard, backups, ci, cron-runner, demo-content, dependency-audit, deploy, drift, host-health, knowledge-library, server-logs, uptime) |
| CI (`ci.yml`) 12 jobs | `tests`, `frontend`, `coverage`, `browser-accessibility`, `cron-runner`, `docroot-guard`, `docroot-inventory`, `access-log-review`, `popia-inventory`, `backup-pull`, `backup-host`, `migrations-mysql` |
| Release gates in `tests` job | composer advisory gate (self-tested), PHPStan level 5 against a shrink-only baseline (`phpstan-baseline.max` = 62), OpenAPI parse (`docs/api/openapi.yaml`), Pint `--test`, `php artisan test` |
| MySQL job | migrations and seeders, concurrency invariants (seats, capacity, accept), demo content, payment-column rename (`ci.yml:283-362`) |
| Live checks (plain GETs, 2026-12-05) | `/` 200 1.4 s; `/businesses` 200 1.1 s; `/solution-results?search=tax` 200 1.4 s; `/sitemap.xml` 200; `/ready` 200; `/solution/view/43` 302 to `/login` |

## 8. Test inventory (measured)

| Measure | Count |
|---|---:|
| Test files | 348 (332 Feature, 16 Unit) |
| PHPUnit test methods (`public function test_`) | 3,099 (3,050 Feature, 49 Unit) |
| Playwright spec files | 14 (`tests/Browser/specs/a`..`n`) |
| JS unit test files | 1 (`tests/Js/controls-lib.test.mjs`) |
| Feature tests by folder (methods) | Knowledge 412, Booking 322, Platforms 279, Seminars 194, Stabilisation 191, Licensing 168, Points 117, Hardening 77, CentralLogin 77, Journey 60, Participation 59, Onboarding 49, Growth 41, Reputation 41, Support 36, Security 36, Oidc 34, Earn 34, Gigs 30, Demo 28, Invitations 15, Web 14, Ux 14, Attachments 11, Performance 6, Perf 4, Ops 3; 698 in loose files at `tests/Feature/*.php` |
| Files using `RefreshDatabase` | 255 |
| Files faking mail, HTTP, events, queue or storage | 105 |
| Assertions by kind (grep) | HTML string assertions (`assertStringContainsString`, `assertSee`) 2,496; status/redirect/DB assertions 2,532; explicit 403/404 assertions 548 |
| Conditional skips | `RegistrationTest`, `EmailVerificationTest`, `DeleteAccountTest` skip on feature flags (all three enabled in this app; they ran and passed here); `ComplexControlsTest:186` skips without Node |
| `assertTrue(true)` placeholders | 5 occurrences in 4 files: `tests/Unit/ExampleTest.php:16`, `SelfHostedAssetsTest.php:236`, `PlatformCatalogueConsistencyTest.php:122`, `Web/SafeFetcherTest.php:90,123` |
| Coverage floor | `coverage-floor.txt` = 92 (line coverage of `app/`, enforced in CI job `coverage`); current value NOT VERIFIED (needs the CI artifact `coverage-report`) |
| Local runner | PHPUnit 11.5.55 reported by `php artisan test`, but `composer.lock` pins `phpunit/phpunit` 13.4.8: the local `vendor/` is out of step with the lock |

Single files run read-only in this audit (all passed): `RegistrationTest`, `EmailVerificationTest`, `DeleteAccountTest`, `Knowledge/SearchResultsPageTest`, `SearchOptimisationTest`, `SimilarContentTest`, `SearchIndexingTest`, all of `Journey/` (80 tests, 278 assertions), `Knowledge/AnswersTest`, `ModerationHidingTest`, `ModerationApprovalTest`, `TeamInvitationExpiryTest`, `BusinessDirectoryTest`, `AuthenticationTest`, `TenantIsolationTest`, `PasswordResetTest`, `SolutionVerificationTest`, `Security/TwoFactorChallengeTest` (97 tests, 476 assertions).

## 9. Could not be measured here

- Production row counts, production queue depth, production `failed_jobs`, production search index state.
- Current coverage percentage (needs CI artifact).
- Whether `SCOUT_DRIVER=tntsearch` is set in the production `.env`.
- Count of platforms in `config/ecosystem.php` (the config needs the app environment; not counted).
