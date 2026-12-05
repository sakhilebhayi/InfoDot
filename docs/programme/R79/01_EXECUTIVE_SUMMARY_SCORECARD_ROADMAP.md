# R-79: InfoDot full enterprise audit. Executive summary, scorecard, remediation priorities and roadmap

Audited: `main` at `eed2fb8` (2026-12-05), from scratch. Six read-only audits ran in parallel; the detail, evidence and per-finding fields are in the files listed in section 7. Nothing in production or in the code was changed. Only plain GET, HEAD, DNS and single-file read-only test runs touched anything.

## 1. Verdict

InfoDot is a well-built, honestly documented product that is **not yet enterprise-ready**. Overall **6.1 / 10** (unweighted mean of 27 category scores, section 3).

- **No P0.** Nothing found is an active exposure or data loss in progress.
- **149 finding IDs** across the six reports (single index: `09_REMEDIATION_REGISTER.md`): P0 0, P1 21, P2 68, P3 60. Some are the same issue seen from two reports (backups, DMARC, performance), so the P1 issues collapse to 8 merged priorities (section 4).
- **Strongest areas:** engineering discipline (CI gates, PHPStan level 5 with a halved baseline, 177 targeted tests green, strong test culture), visual design (8.0), security controls as enforced in code (7.5), a deploy path that backs up first.
- **Weakest areas:** scalability (4.0), performance (4.5), international readiness (4.5), AI (2.5), and everything that has never been *proven*: restore, live payment, live mail, load.

The pattern across all six reports is the same: **controls and designs exist, evidence that they work in production does not.** The score is held down far more by unproven recovery, delivery and speed than by bugs.

## 2. What I verified myself (not just relayed)

| Claim | Result |
| --- | --- |
| Nightly backups are paused by the cron switch | **Confirmed in code.** `config/dot_cron.php:8` defaults `DOT_CRON_ESSENTIAL_ONLY` to true and its header says backups are paused. What the host's `.env` sets is **not verified**: it needs one command on the host (`php artisan dot:cron-status`). |
| Positioning line missing from the homepage | **Partly wrong.** Live H1 is "A better, more connected way to build your business." (not the owner's "A better & connected way to build business."). "start, manage and grow" does appear in body copy, lower case, inside a sentence. The capitalised "Start. Manage. Grow." mark does not. |
| "Free" used loosely | **Confirmed live:** "free business answers and connected tools", "free account, so you can start, manage and grow", "free business answers, connected tools and a directory". Breaks the owner's rule to name what is free. |
| `/pricing` is 404 | **Confirmed live** (HTTP 404). |
| No `og:image`/`twitter:image`; card type `summary` | **Confirmed live** (0 matches; `twitter:card` = summary). |
| Solutions, library and questions disallowed to crawlers | **Confirmed** in live `robots.txt`. |
| DMARC `p=none` with no report address; SPF `~all` | **Confirmed** by DNS: `v=DMARC1; p=none;` and SPF ending `~all`. |
| CSP keeps `unsafe-eval` and `connect-src` allows any https | **Confirmed** in live headers. |
| Authors cannot edit or delete own questions or solutions | **Confirmed**: no edit/update/delete/withdraw route under question or solution paths. |
| Tenant global scope covers only a few models | **Confirmed in part**: `HasTeamScope` is used by 4 model files; the agent's "of 44 team-owned" denominator is not re-derived. |
| Typo search fails ("invoise" vs "invoice") | **Consistent with the live result**: "invoice" returns 4 solutions; "invoise" shows a no-results message. |

## 3. Scorecard (0 to 10, evidence-based; unverified never scores high)

| # | Category | Score | Main limiter | Source |
| --- | --- | ---: | --- | --- |
| 1 | Business strategy and product positioning | 5.5 | Positioning split; no pricing page; no traction evidence | 07 |
| 2 | Functionality and workflow completeness | 7.5 | No edit/delete of own content; two journey stages can never finish | 06 |
| 3 | User experience | 6.8 | "Free" wording, sign-in wall before value | 05 |
| 4 | Psychological design and onboarding | 7.0 | Journey rewards inbound enquiries; solo owners stall | 05 |
| 5 | Visual design | 8.0 | Faint field borders | 05 |
| 6 | Application architecture | 6.5 | Cron-pause switch, tenant isolation by convention | 03 |
| 7 | Code quality | 7.0 | Inline authorisation, oversized services | 03 |
| 8 | Database architecture | 6.5 | Money tables cascade-delete; MySQL-only SQL untested | 03 |
| 9 | Cybersecurity | 7.5 | No auth audit trail; DMARC `p=none` | 04 |
| 10 | Identity and access management | 7.5 | Static shared platform secrets, one admin boolean | 04 |
| 11 | Data protection and privacy | 6.5 | No account data export; narrow encryption at rest | 04 |
| 12 | Performance | 4.5 | Never measured; about 0.75 s floor even for `/up` | 03 |
| 13 | Scalability | 4.0 | Single shared host and one database for everything | 03 |
| 14 | Reliability | 6.0 | No SLO, single operator | 03b |
| 15 | Backup and disaster recovery | 5.0 | No restore ever evidenced; one off-host copy | 03b |
| 16 | DevOps and deployment | 7.0 | Manual, no environment gate, no rollback drill | 03b |
| 17 | Monitoring and observability | 5.5 | Alerts go to one inbox; Sentry unproven | 03b |
| 18 | Search and discovery | 5.0 | No typo tolerance, no relevance, narrow scope | 06 |
| 19 | Payments and billing | 5.0 | No live payment ever proven | 03b |
| 20 | Ecosystem integration | 6.5 | One login point for 22 hosts, no break-glass | 03b |
| 21 | Accessibility | 7.0 | Border and focus-ring contrast | 05 |
| 22 | International readiness | 4.5 | Copy hard-coded, ZAR and POPIA only | 05 |
| 23 | Administration and governance | 5.5 | One platform-admin role, no unified admin audit trail | 03b |
| 24 | AI and automation readiness | 2.5 | No AI, no AI policy | 07 |
| 25 | SEO and conversion | 5.5 | No share images; library not indexable | 05 |
| 26 | Testing and QA | 8.0 | 3 of 14 browser specs in CI; MySQL search untested | 06 |
| 27 | Documentation and operational readiness | 6.0 | Docs name three database engines | 03b |
| | **Mean** | **6.1** | | |

What reaching 9 means is spelled out per category in each source report.

## 4. Merged priorities (distinct P1 issues, de-duplicated)

| Rank | Issue | Reports | What closes it |
| ---: | --- | --- | --- |
| 1 | **No production MySQL restore has ever been shown to work; nightly backups may be paused; one off-host copy, on one laptop, passphrase custody unevidenced** | OPS-001/002/003, DB-001 | Check `dot:cron-status` on the host; run the restore drill into a scratch database and record RTO/RPO; second off-host copy and written passphrase custody |
| 2 | **Essential-only cron switch pauses payment sweeps, licence sweeps, outbox flushers and data pruning** | ARC-001 | Decide per job which are safe to resume; the owner order of 2026-11-27 is the cause, so this needs the owner |
| 3 | **Mail trust not set up for going live:** DMARC `p=none` with no report address, SPF `~all`, no MTA-STS/CAA; journey mail never proven on live SMTP; bounces by hand | EML-001/002/003, SEC-001/002 | Publish DMARC with `rua`, run `journey:mail-check`, automate bounce intake, record the POPIA direct-marketing basis |
| 4 | **No live payment has ever been proven; seat price and Finance link unset; free-seat default 3 vs target 1** | PAY-001, STR-002 | One real small test payment end to end with reconciliation, then set price |
| 5 | **Performance has never been measured; floor about 0.75 s TTFB; anonymous visits get a session cookie and `no-cache`** | PERF-001/002 | Read `perf:summary` after a day of traffic; stop session cookie on public pages; cache public pages |
| 6 | **Positioning and pricing are not public:** split messaging, no `/pricing` (404), no statement of what costs money | STR-001/002/003, UX-001/008 | One positioning line, a pricing page, and replace "free" with what is free |
| 7 | **Trust documents missing:** no SLA, DPA, sub-processor list or trust centre; no traction evidence | INV-001..005 | Publish the first four; collect customer evidence as it exists |
| 8 | **Knowledge is behind a sign-in wall and disallowed to search engines; no share images** | SEO-001/002, UX-002 | Publish a reviewed set of solutions openly; add `og:image`/`twitter:image` |

## 5. Roadmap

**Immediate (days; owner access needed for most).**
1. On the host: `php artisan dot:cron-status` and `php artisan journey:mail-check`. Report the output.
2. Run and record the MySQL restore drill (`runbooks/mysql-restore-drill.md`).
3. Publish DMARC with a reporting address; keep `p=none` until reports are clean.
4. Decide the cron switch: which paused jobs resume (backups first).

**Short term (weeks).** Server-side authentication audit trail (SEC-003); account data export (SEC-004); stop session cookies on public pages and cache them (PERF-002); fix the "free" wording and add `/pricing`; add share images; authors can edit and withdraw own content (FUN-001); search: typo tolerance, relevance, answers searched (SRCH-001..004); journey: make Customers, Revenue and Growth completable (FUN-002/003, UX-006); CI: run all browser specs, a MySQL search test, strict branch protection, fix the red dependency audit (OPS-005/007, TST-001/002); automated bounce handling (EML-002).

**Medium term (months).** Second operator and break-glass for sign-in (GOV-002, ECO-001); separate admin roles and a unified admin audit trail (GOV-001, SEC-012); environment-gated deploys with a rehearsed rollback (OPS-006); money tables restrict instead of cascade (DB-003); move tenant isolation to a default global scope (ARC-002); first public library and trust centre (INV-003); live payment reconciliation job (PAY-002); extract authorisation into policies (ARC-003).

**Long term.** Scale path past 10k users (separate database host, cache and queue off the database, CDN) driven by measured data and a staging load test (technical report section on scenarios); localisation architecture and regional payments (I18N-001..005); a grounded "ask the library" assistant with citations once an AI policy exists (AI-001/002).

## 6. Limits of this audit (read before relying on the scores)

- **Not signed in anywhere.** Signed-in screens were read from code, not rendered. No axe, Playwright or Lighthouse run.
- **No production host access.** Backup state, the live `.env`, cache and queue drivers, the search index, real licence data and the Sentry link were not seen.
- **No load test, no penetration test, no exploit attempts.** Scalability is reasoned from code and the 0.75 s floor.
- **Competitor facts** come from public pages; Sage, Brabys, SBP, SEDA and Stack Exchange could not be fetched.
- **About 10 of the 149 findings were re-checked by me** (section 2); the rest are the agents' evidence, cited by file and line in each report.
- **Some score arithmetic is mine.** The mean is unweighted; the earlier R-72 weighting (6.9) is a different model and is not comparable.

## 7. Files

| File | Contents |
| --- | --- |
| `09_REMEDIATION_REGISTER.md` | Single index of all 149 findings with severity, component and a link to the full finding |
| `02_SYSTEM_INVENTORY.md` | Measured inventory |
| `03_TECHNICAL_AUDIT.md` | Architecture, database, performance, scaling scenarios, load-test strategy (28 findings) |
| `03b_OPERATIONS_PAYMENTS_ECOSYSTEM_AUDIT.md` | Backups, CI/CD, email, payments, ecosystem, governance, RTO/RPO (26) |
| `04_SECURITY_AUDIT.md` | Security and data protection (18) |
| `05_UX_PSYCHOLOGY_DESIGN_AUDIT.md` | UX, accessibility, international, SEO (33) |
| `06_BUSINESS_FUNCTIONALITY_AUDIT.md` | Functionality, search, testing (20) |
| `07_STRATEGY_COMPETITION_AI_INVESTOR_READINESS.md` | Strategy, competitors, AI, investor and enterprise readiness (23) |
