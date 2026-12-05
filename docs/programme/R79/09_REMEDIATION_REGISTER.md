# R-79 remediation register (single index of every finding)

One row per finding ID from the six audit reports. Severity, title and component are taken from each report's own findings table; the **full finding** (current condition, evidence, root cause, impact, correction, approach, dependencies, acceptance criteria, verification, complexity) is in the linked report at the given line. Rows with no severity could not be parsed and need reading in the source.

Counts: P1 21, P2 68, P3 60; total 149 distinct IDs.

| ID | Sev | Title | Component | Full finding |
| --- | --- | --- | --- | --- |
| INF-ARC-001 | P1 | "Essential-only cron" defaults ON and pauses outbox flushers, payment sweeps, licence sweeps, pruning | `config/dot_cron.php:8`, `app/Console/Kernel.php:32-89` | [03:52](03_TECHNICAL_AUDIT.md) |
| INF-DB-001 | P1 | Backups paused under the same switch; restore never drilled; no measured RPO/RTO | `app/Support/EssentialCron.php:11`, `docs/programme/BACKUPS.md:40` | [03:66](03_TECHNICAL_AUDIT.md) |
| INF-EML-001 | P1 | DMARC `p=none` without rua; SPF `~all` | DMARC `p=none` without rua; SPF `~all` | [03b:234](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-INV-001 | P1 | Traction evidence |  | [07:74](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-INV-002 | P1 | Resilience |  | [07:76](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-INV-003 | P1 | Contractual and trust documents |  | [07:78](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-INV-004 | P1 | Operational concentration |  | [07:80](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-INV-005 | P1 | Licence and IP |  | [07:82](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-OPS-001 | P1 | Production database restore never evidenced; no RTO |  | [03b:54](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-OPS-002 | P1 | Nightly backup state unknown under the essential-cron pause; docs contradict |  | [03b:69](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-OPS-003 | P1 | Off-host copy is one laptop; passphrase copy not evidenced |  | [03b:84](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-PAY-001 | P1 | No live payment ever proven; price and Finance link unset |  | [03b:324](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-PERF-001 | P1 | No server-side timing evidence or load test exists; live floor is about 0.75 s TTFB even for `/up` | `app/Http/Middleware/RequestTiming.php`, live curl | [03:80](03_TECHNICAL_AUDIT.md) |
| INF-SEO-001 | P1 | `components/public-layout.blade.php:15-20` | No `og:image`, card `summary` | [05:71](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-SEO-002 | P1 | Solutions, library, questions disallowed and gated | `robots.txt`, sitemap | [05:72](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-STR-001 | P1 | Positioning |  | [07:38](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-STR-002 | P1 | Commercial model |  | [07:40](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-STR-003 | P1 | Differentiation |  | [07:42](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-STR-004 | P1 | Cold start |  | [07:44](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-UX-001 | P1 | `partials/home-hero-copy.blade.php`, `components/public-layout.blade.php:11` | `partials/home-hero-copy.blade.php`, `components/public-layout.blade.php:11` | [05:52](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-UX-002 | P1 | `welcome.blade.php` library section, `/solutions` 302, `robots.txt` | `welcome.blade.php` library section, `/solutions` 302, `robots.txt` | [05:53](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-A11Y-001 | P2 | Field border 2.87:1 light, 2.30:1 dark | `infodot.css:593` | [05:64](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-A11Y-005 | P2 | Text over rotating photographs: NOT VERIFIED |  | [05:68](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-AI-001 | P2 | AI posture |  | [07:64](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-AI-002 | P2 | AI governance |  | [07:66](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-AI-003 | P2 | Infrastructure |  | [07:68](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-ARC-002 | P2 | Tenant isolation is per-query convention; the global scope covers 4 of 44 team-owned models and depends on the viewer's current team | `app/Models/Concerns/HasTeamScope.php:29` | [03:106](03_TECHNICAL_AUDIT.md) |
| INF-ARC-003 | P2 | Authorization and validation are inline: 258 `abort_if/unless`, 161 inline validations, 3 policies, 5 form-request files | `app/Http/Controllers/*` | [03:120](03_TECHNICAL_AUDIT.md) |
| INF-ARC-004 | P2 | `app/Services/Seminars/SeminarService.php` and 3 more | `app/Services/Seminars/SeminarService.php` and 3 more | [03:134](03_TECHNICAL_AUDIT.md) |
| INF-ARC-005 | P2 | Query and service calls inside Blade (shell, 258 `@php` blocks, 17 views resolve services) | `resources/views/navigation-menu.blade.php:49-51` | [03:148](03_TECHNICAL_AUDIT.md) |
| INF-DB-002 | P2 | Three engines: MySQL (prod), SQLite (tests), PostgreSQL (docs, `.env.example`, local `.env`) | `CLAUDE.md`, `.env.example:5`, `README.md:55` | [03:204](03_TECHNICAL_AUDIT.md) |
| INF-DB-003 | P2 | Money, escrow and licence ledgers cascade-delete with their team or user; 131 `cascadeOnDelete`, 0 `restrictOnDelete` | `database/migrations/2026_12_01_200000_create_gig_tables.php:36,79-139` | [03:218](03_TECHNICAL_AUDIT.md) |
| INF-DB-004 | P2 | Production-only code paths (FULLTEXT, `UPDATE IGNORE`, row locks) cannot be exercised by the SQLite suite | `app/Livewire/Search.php:264`, `phpunit.xml` | [03:232](03_TECHNICAL_AUDIT.md) |
| INF-ECO-001 | P2 | InfoDot is a single login point for 22 hosts with no break-glass |  | [03b:369](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-ECO-002 | P2 | OIDC signing keys single copy on host; no rotation drill |  | [03b:384](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-EML-002 | P2 | No automated bounce or complaint handling |  | [03b:249](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-EML-003 | P2 | Journey mail engine never proven on live SMTP |  | [03b:264](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-EML-004 | P2 | Ops alerts use the same SMTP they report on |  | [03b:279](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-EML-005 | P2 | Queue reliability and failed-job alerting unproven on production |  | [03b:294](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-FUN-001 | P2 | No edit, retract or delete for an author's own question, solution or comment | `routes/web.php:433-446` | [06:81](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-FUN-002 | P2 | Customers stage completes only when an enquiry arrives | `Journey.php:52` | [06:83](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-GOV-001 | P2 | One boolean platform-admin role; no unified tamper-resistant admin audit trail |  | [03b:399](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-GOV-002 | P2 | Single operator for every critical system |  | [03b:414](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-I18N-001 | P2 | Copy hard-coded in views and config | `resources/lang/en.json`, Blade | [05:80](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-INV-006 | P2 | Documentation integrity |  | [07:84](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-INV-007 | P2 | Uptime and status |  | [07:86](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-INV-008 | P2 | Independent assurance |  | [07:88](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-INV-009 | P2 | Privacy compliance |  | [07:90](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-OPS-004 | P2 | Alert routing is one inbox and GitHub failure mail; Sentry and ops mailbox unproven |  | [03b:99](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-OPS-005 | P2 | Weekly dependency audit red for at least three consecutive weeks |  | [03b:114](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-OPS-006 | P2 | Manual deploys, no environment gate, no automatic or drilled rollback |  | [03b:129](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-OPS-007 | P2 | Branch protection gaps (not strict, no code owners, UI checks not required) |  | [03b:144](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-OPS-008 | P2 | No availability objective, severity levels or status channel; 10-minute cadence drifts |  | [03b:159](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-OPS-009 | P2 | Backup scope gaps (outside storage/app, cron, DNS, mail, grants) |  | [03b:174](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-PAY-002 | P2 | No InfoDot-side scheduled reconciliation |  | [03b:339](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-PAY-003 | P2 | Gig escrow and payout money flows have no live evidence; refund path unverified |  | [03b:354](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-PERF-002 | P2 | Every anonymous page view sets a session cookie and the page is `no-cache, private` | live headers, `config/session.php:21` | [03:302](03_TECHNICAL_AUDIT.md) |
| INF-PERF-003 | P2 | `/businesses` browse mode loads every business location into PHP and caches nothing | `app/Services/Directory/BusinessDirectory.php:211-225` | [03:316](03_TECHNICAL_AUDIT.md) |
| INF-PERF-004 | P2 | Directory word search is `LIKE '%w%'` across four relations plus a second pass for the count | `BusinessDirectory.php:81-86` | [03:330](03_TECHNICAL_AUDIT.md) |
| INF-PERF-005 | P2 | Header search: leading-wildcard LIKE off MySQL or under 3 letters; per-user x query cache keys; fan-out to other platforms | `app/Livewire/Search.php:132,264`, `app/Support/PlatformSearch.php:56` | [03:344](03_TECHNICAL_AUDIT.md) |
| INF-PERF-006 | P2 | Scheduler: about 35 commands booted from one cron, single database-queue worker per minute | `app/Console/Kernel.php:22-89` | [03:358](03_TECHNICAL_AUDIT.md) |
| INF-RES-001 | P2 | MySQL is the single dependency for sessions, cache, queue, scheduler locks and data: one outage is a total outage | `.env.example:20-23`, `routes/web.php:673` | [03:414](03_TECHNICAL_AUDIT.md) |
| INF-RES-002 | P2 | Several mails are sent inside the request with a 10 s transport timeout; registration and reset mail are not queued | `config/mail.php:44`, `InviteTeamMember.php:63`, `VerificationService.php:152` | [03:428](03_TECHNICAL_AUDIT.md) |
| INF-SEC-001 | P2 | DMARC `p=none` with no report address, SPF `~all`, no MTA-STS, CAA or DNSSEC, while journey email is about to go live | DMARC `p=none` with no report address, SPF `~all`, no MTA-STS, CAA or DNSSEC, while journe | [04:92](04_SECURITY_AUDIT.md) |
| INF-SEC-002 | P2 | Journey email: bounces and complaints are suppressed by hand only; direct-marketing lawful basis not recorded |  | [04:105](04_SECURITY_AUDIT.md) |
| INF-SEC-003 | P2 | No server-side authentication audit trail (failed sign-ins, lockouts, 2FA failures, password and 2FA changes) |  | [04:118](04_SECURITY_AUDIT.md) |
| INF-SEC-004 | P2 | No account-level data export for access requests (POPIA s23); only five partial exports |  | [04:131](04_SECURITY_AUDIT.md) |
| INF-SEC-005 | P2 | Encryption at rest covers three verification columns and 2FA secrets only; contact data, enquiries, bookings and evidence files are plaintext |  | [04:144](04_SECURITY_AUDIT.md) |
| INF-SEO-003 | P2 | No JSON-LD, uuid URL, generic title | `/business/{uuid}` | [05:73](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-SEO-008 | P2 | `no-cache, private` and a session cookie on public pages | `no-cache, private` and a session cookie on public pages | [05:78](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-SEO-009 | P2 | Few verifiable facts shown |  | [05:79](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-SRCH-001 | P2 | Results page returns nothing for words under three letters; header search does not | `PagesController.php:131-132` vs `Search.php:276` | [06:99](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-SRCH-002 | P2 | No typo tolerance on any production path | `config/scout.php:121`, whole path | [06:101](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-SRCH-003 | P2 | Knowledge results sorted newest first, never by relevance | `PagesController.php:142-143`, `Search.php:248,258` | [06:103](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-SRCH-004 | P2 | Answers, comments and solution steps are not searched | `PagesController.php:107-132`, `Search.php:133,147` | [06:105](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-STR-005 | P2 | Self-serve access |  | [07:46](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-STR-006 | P2 | International readiness |  | [07:48](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-STR-007 | P2 | Focus |  | [07:50](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-STR-008 | P2 | Earn programme risk |  | [07:52](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-STR-009 | P2 | Dependency |  | [07:54](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-TST-001 | P2 | Production-engine search SQL is never executed by any test | `phpunit.xml:27`, `ci.yml:283` | [06:113](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-TST-002 | P2 | `ci.yml:176`, `tests/Browser/playwright.config.ts:50-55` | `ci.yml:176`, `tests/Browser/playwright.config.ts:50-55` | [06:115](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-UX-003 | P2 | H1 differs from owner wording; audience not stated above the fold | `home-hero-copy.blade.php:2` | [05:54](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-UX-004 | P2 | Banner takes about 28 percent of a 375x812 first screen; primary CTA at the fold | `partials/cookie-banner.blade.php` | [05:55](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-UX-005 | P2 | `auth/register.blade.php:5`, `config/journey_mail.php` | `auth/register.blade.php:5`, `config/journey_mail.php` | [05:56](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-UX-006 | P2 | Completion rules reward team size, logo and inbound enquiries | `app/Services/Journey/Journey.php:41-50,134-141` | [05:57](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-UX-007 | P2 | `components/journey/panel.blade.php`, `config/journey.php` | `components/journey/panel.blade.php`, `config/journey.php` | [05:58](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-UX-008 | P2 | `/pricing` 404, `faqs.blade.php:8` | `/pricing` 404, `faqs.blade.php:8` | [05:59](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-UX-012 | P2 | Hero text starts hidden until JS runs | `infodot.css:7862-7875` | [05:63](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-A11Y-002 | P3 | Gold focus ring 1.65:1 (mitigated on inputs) | `infodot.css:637-640` and other ring uses | [05:65](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-A11Y-003 | P3 | `vendor/jetstream/components/validation-errors.blade.php` | `vendor/jetstream/components/validation-errors.blade.php` | [05:66](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-A11Y-004 | P3 | `target=_blank` links with no warning | `target=_blank` links with no warning | [05:67](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-A11Y-006 | P3 | No reflow, text-spacing, forced-colors check seen | `tests/Browser/specs/h-accessibility.spec.ts` | [05:69](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-A11Y-007 | P3 | Required fields not marked | `auth/register.blade.php` | [05:70](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-AI-004 | P3 | Dot.Brain linkage |  | [07:70](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-ARC-006 | P3 | Scout/TNTSearch indexes sync in-request onto local disk; header search does not use it | `config/scout.php:44,120` | [03:162](03_TECHNICAL_AUDIT.md) |
| INF-ARC-007 | P3 | Four hand-written outbox/retry tables; at least one carries its own retry logic | `app/Services/Platforms/EntitlementOutbox.php:147-200` | [03:176](03_TECHNICAL_AUDIT.md) |
| INF-ARC-008 | P3 | Unbounded `Model::all()`/`get()` in a few places (318 `->get()` in `app/`, 7 chunk/cursor uses) | `app/Services/Reputation/ReputationEngine.php:117` | [03:190](03_TECHNICAL_AUDIT.md) |
| INF-DB-005 | P3 | Only 4 soft-delete migrations; retention is by hard delete jobs, and those jobs are paused by ARC-001 | `database/migrations` | [03:246](03_TECHNICAL_AUDIT.md) |
| INF-DB-006 | P3 | Content is published from migrations (business packs); schema history mixed with data | `2026_12_03_100000_publish_the_first_ten_business_packs.php` | [03:260](03_TECHNICAL_AUDIT.md) |
| INF-DB-007 | P3 | Double-booking prevented by an application lock on one settings row, not by a constraint; proven only on SQLite | `app/Services/Booking/Bookings.php:75` | [03:274](03_TECHNICAL_AUDIT.md) |
| INF-DB-008 | P3 | `Schema::hasTable()` at run time (18 call sites), including on every scheduler tick | `app/Console/Kernel.php:62` | [03:288](03_TECHNICAL_AUDIT.md) |
| INF-EML-006 | P3 | Carried template and content risks not re-tested |  | [03b:309](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-FUN-003 | P3 | Revenue and Growth stages can never complete | `Journey.php:54,64`, `config/journey.php` | [06:85](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-FUN-004 | P3 | Two ways to mark "Solved", one-way and unreconciled | `Comments.php:62`, `AnswerService.php:184` | [06:87](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-FUN-005 | P3 | `GrowthController.php:20`, `DiscoveryController.php:25`, `GettingStarted.php:73` | `GrowthController.php:20`, `DiscoveryController.php:25`, `GettingStarted.php:73` | [06:89](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-FUN-006 | P3 | Public search results lead to a sign-in wall (R72 F-05 still open) | `routes/web.php:433-444` | [06:91](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-FUN-007 | P3 | `config/licensing.php:88`, `FinanceCheckout.php:30` | `config/licensing.php:88`, `FinanceCheckout.php:30` | [06:93](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-FUN-008 | P3 | `QuestionsController.php:20`, `SolutionsController.php:24` | `QuestionsController.php:20`, `SolutionsController.php:24` | [06:95](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-GOV-003 | P3 | Support and moderation response targets not defined |  | [03b:429](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-I18N-002 | P3 | `Gig.php:168`, `Seminar.php:88-90`, `Support/Money.php:19` | `Gig.php:168`, `Seminar.php:88-90`, `Support/Money.php:19` | [05:81](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-I18N-003 | P3 | UTC plus one display zone; no per-user zone found | `config/app.php:137-140` | [05:82](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-I18N-004 | P3 | `type=tel` only; no normalisation | `type=tel` only; no normalisation | [05:83](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-I18N-005 | P3 | Privacy / payments regionalism |  | [05:84](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-INV-010 | P3 | Admin transparency |  | [07:92](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-OPS-010 | P3 | HSTS 180 days, no includeSubDomains or preload; no CAA |  | [03b:189](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-OPS-011 | P3 | CLAUDE.md describes a different stack than production |  | [03b:204](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-OPS-012 | P3 | Archives are unauthenticated AES-CBC with a same-host passphrase |  | [03b:219](03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md) |
| INF-PERF-007 | P3 | Signed-in shell runs 3 count queries plus team lookups on every page, memoised per request only | `EnquiryService.php:308-324`, `InAppNotices.php:81-96` | [03:372](03_TECHNICAL_AUDIT.md) |
| INF-PERF-008 | P3 | Cache default is `file`; production value unknown; atomicity claims unverified | `config/cache.php:18` | [03:386](03_TECHNICAL_AUDIT.md) |
| INF-PERF-009 | P3 | Front end: 14 MB build, 2.9 MB of JS chunks, 600 KB+ hero images, no CDN evidence | `public/build` | [03:400](03_TECHNICAL_AUDIT.md) |
| INF-RES-003 | P3 | Outbound platform calls fail fast but only one has `retry()`; reliability rests on outbox tables that ARC-001 can stop | `grep -e "->retry("` = 1 site | [03:442](03_TECHNICAL_AUDIT.md) |
| INF-SEC-006 | P3 | Account deletion leaves authored posts with a dangling `user_id`; retention is not scheduled for several personal-data tables | Account deletion leaves authored posts with a dangling `user_id`; retention is not schedul | [04:157](04_SECURITY_AUDIT.md) |
| INF-SEC-007 | P3 | Journey "verify" reminders go to unverified third-party addresses with no unsubscribe |  | [04:170](04_SECURITY_AUDIT.md) |
| INF-SEC-008 | P3 | CSP keeps `unsafe-eval`, `connect-src https:`, `form-action https:`; HSTS has no subdomains or preload (R72 S-07) | CSP keeps `unsafe-eval`, `connect-src https:`, `form-action https:`; HSTS has no subdomain | [04:183](04_SECURITY_AUDIT.md) |
| INF-SEC-009 | P3 | Inter-service HMAC covers timestamp and body only; 5-minute replay window; static shared platform secrets not yet rotated (R72 B-14) |  | [04:196](04_SECURITY_AUDIT.md) |
| INF-SEC-010 | P3 | Registration still reveals whether an address has an account (R72 S-04, partly closed) |  | [04:209](04_SECURITY_AUDIT.md) |
| INF-SEC-011 | P3 | Sessions: database sessions stored unencrypted, remember-me lifetime is the framework default, 3-hour password-confirm window |  | [04:220](04_SECURITY_AUDIT.md) |
| INF-SEC-012 | P3 | Privileged money and review actions rely on a controller check, not the middleware; no second approver |  | [04:231](04_SECURITY_AUDIT.md) |
| INF-SEC-013 | P3 | Livewire update and upload endpoints are unthrottled at route level; upload preview list includes SVG |  | [04:241](04_SECURITY_AUDIT.md) |
| INF-SEC-014 | P3 | Delivery pipeline: actions pinned to tags, no `environment:` approval on deploy, no secret-scanning or SAST job in the repo (R72 O-15) | Delivery pipeline: actions pinned to tags, no `environment:` approval on deploy, no secret | [04:252](04_SECURITY_AUDIT.md) |
| INF-SEC-015 | P3 | Uploads have no malware scan; host-supplied seminar meeting link is an unrestricted redirect (R72 B-12) |  | [04:258](04_SECURITY_AUDIT.md) |
| INF-SEC-016 | P3 | `X-Perf-Key` Server-Timing gate: static key, no throttle on guesses | `X-Perf-Key` Server-Timing gate: static key, no throttle on guesses | [04:263](04_SECURITY_AUDIT.md) |
| INF-SEC-017 | P3 | OIDC `iss` is derived from the request host; `TrustHosts` middleware is disabled | OIDC `iss` is derived from the request host; `TrustHosts` middleware is disabled | [04:268](04_SECURITY_AUDIT.md) |
| INF-SEC-018 | P3 | Dotfile and log protection lives in host config, not in the repo's `.htaccess`; Livewire source map and server banner are public | Dotfile and log protection lives in host config, not in the repo's `.htaccess`; Livewire s | [04:272](04_SECURITY_AUDIT.md) |
| INF-SEO-004 | P3 | No canonical; `?from=` and `?f=` variants | No canonical; `?from=` and `?f=` variants | [05:74](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-SEO-005 | P3 | Organization lacks contact, sameAs; no SearchAction | `welcome.blade.php:21-28` | [05:75](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-SEO-006 | P3 | Misspelt URL in sitemap | `/complains` | [05:76](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-SEO-007 | P3 | Home title omits geography; long description | `public-layout.blade.php:11` | [05:77](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-SRCH-005 | P3 | Duplicate detection is advisory, depends on a TNT index nothing refreshes | `SimilarContent.php:93-97`, `QuestionsController.php:65` | [06:107](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-SRCH-006 | P3 | Three DB engines, three search behaviours; unescaped wildcards off MySQL | `PagesController.php:107-128`, `.env.example:12` | [06:109](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-STR-010 | P3 | Messaging claims |  | [07:56](07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md) |
| INF-TST-003 | P3 | 2,496 HTML-string assertions | `tests/Feature` | [06:117](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-TST-004 | P3 | Placeholder `assertTrue(true)` | Placeholder `assertTrue(true)` | [06:119](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-TST-005 | P3 | Local toolchain differs from the lock and from CI | `vendor/`, `php artisan test` | [06:121](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-TST-006 | P3 | Coverage is line-only, actual value unknown, no mutation testing | `coverage-floor.txt`, `ci.yml:107` | [06:123](06_BUSINESS_FUNCTIONALITY_AUDIT.md) |
| INF-UX-009 | P3 | Confirm-password, autofocus | `auth/register.blade.php` | [05:60](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-UX-010 | P3 | Placeholder example truncated at 375 px |  | [05:61](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
| INF-UX-011 | P3 | Layering of mail, panel and pop-ups; live state unknown | `JourneyMailer`, `config/journey_mail.php` | [05:62](05_UX_PSYCHOLOGY_DESIGN_AUDIT.md) |
