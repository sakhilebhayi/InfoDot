# R-79 audit 03b: operations, email, payments, ecosystem and governance

Date: 2026-12-05. Branch: audit-r79-full. Method: read-only. Code and workflows read from the working tree; GitHub read through `gh run list`, `gh run view --log` and `gh api` (branch protection, environments, rulesets); live checks were GET/HEAD and `dig` only. No workflow, deploy, backup, payment or email was triggered. No secret was printed. Prior scores (R-72, R-73) are not trusted; each prior finding is re-checked in "Prior findings status".

Rule used throughout: a claim is VERIFIED (evidence named), CARRIED (from a prior document, not re-tested today) or NOT VERIFIED (evidence needed is named).

## 1. Summary

InfoDot has a strong, honest operational toolchain for a one-operator shared-host estate: encrypted nightly-capable backups with a verify step, a pre-release backup inside the deploy, 11 required CI checks with admins enforced, a smoke check with a `/ready` probe, a 10-minute external uptime probe of 22 hosts, and signed, replay-protected, idempotent payment callbacks. The weaknesses are about proof and single points of failure, not missing design:

* No production-database restore has been evidenced end to end (only a SQLite app, Memory, was restore-tested, twice, on 2026-10-27), and no RTO is claimed.
* Whether the nightly backup still runs under the 2026-11-27 "essential cron only" order cannot be confirmed from here, and two repository documents disagree.
* The only off-host backup copy is one laptop; the passphrase copy is not evidenced.
* Email authentication is DKIM present, SPF soft-fail, DMARC `p=none` with no reporting address. Journey email has never delivered live.
* No payment has ever been taken live; the commercial path (price env empty, Finance live verification) is unproven. Money handling itself lives in Dot.Finance and is out of this repository.
* One operator holds everything (deploy, backup, alert inbox, passphrase, platform admin).

Finding counts: P0 0, P1 5, P2 16, P3 5 (26 total).

### Findings table

| ID | Severity | Category | Title |
|---|---|---|---|
| INF-OPS-001 | P1 | Backup/DR | Production database restore never evidenced; no RTO |
| INF-OPS-002 | P1 | Backup/DR | Nightly backup state unknown under the essential-cron pause; docs contradict |
| INF-OPS-003 | P1 | Backup/DR | Off-host copy is one laptop; passphrase copy not evidenced |
| INF-OPS-004 | P2 | Monitoring | Alert routing is one inbox and GitHub failure mail; Sentry and ops mailbox unproven |
| INF-OPS-005 | P2 | CI/CD | Weekly dependency audit red for at least three consecutive weeks |
| INF-OPS-006 | P2 | Release | Manual deploys, no environment gate, no automatic or drilled rollback |
| INF-OPS-007 | P2 | Release | Branch protection gaps (not strict, no code owners, UI checks not required) |
| INF-OPS-008 | P2 | Reliability | No availability objective, severity levels or status channel; 10-minute cadence drifts |
| INF-OPS-009 | P2 | Backup/DR | Backup scope gaps (outside storage/app, cron, DNS, mail, grants) |
| INF-OPS-010 | P3 | Security | HSTS 180 days, no includeSubDomains or preload; no CAA |
| INF-OPS-011 | P3 | Docs | CLAUDE.md describes a different stack than production |
| INF-OPS-012 | P3 | Backup/DR | Archives are unauthenticated AES-CBC with a same-host passphrase |
| INF-EML-001 | P1 | Email | DMARC `p=none` without rua; SPF `~all` |
| INF-EML-002 | P2 | Email | No automated bounce or complaint handling |
| INF-EML-003 | P2 | Email | Journey mail engine never proven on live SMTP |
| INF-EML-004 | P2 | Email | Ops alerts use the same SMTP they report on |
| INF-EML-005 | P2 | Email | Queue reliability and failed-job alerting unproven on production |
| INF-EML-006 | P3 | Email | Carried template and content risks not re-tested |
| INF-PAY-001 | P1 | Payments | No live payment ever proven; price and Finance link unset |
| INF-PAY-002 | P2 | Payments | No InfoDot-side scheduled reconciliation |
| INF-PAY-003 | P2 | Payments | Gig escrow and payout money flows have no live evidence; refund path unverified |
| INF-ECO-001 | P2 | Ecosystem | InfoDot is a single login point for 22 hosts with no break-glass |
| INF-ECO-002 | P2 | Ecosystem | OIDC signing keys single copy on host; no rotation drill |
| INF-GOV-001 | P2 | Governance | One boolean platform-admin role; no unified tamper-resistant admin audit trail |
| INF-GOV-002 | P2 | Governance | Single operator for every critical system |
| INF-GOV-003 | P3 | Governance | Support and moderation response targets not defined |

## 2. Findings

### INF-OPS-001
**Finding ID:** INF-OPS-001 | **Category:** Backup and disaster recovery | **Severity:** P1
**Component:** `docs/programme/BACKUPS.md` (RPO/RTO table), `docs/programme/runbooks/mysql-restore-drill.md`, `.github/workflows/backups.yml` mode `restore-test`
**Current condition:** The only restore evidence is two `restore-test` runs of Memory (SQLite, 9.9 MB archive) on 2026-10-27: 3.40 s and 1.25 s, `integrity=ok`. The InfoDot MySQL archive and the manual swap (BACKUPS.md section B) have no recorded drill. The table says "no RTO is claimed yet". The MySQL drill runbook exists but has no completed record.
**Evidence:** BACKUPS.md table rows dated 2026-10-27 19:36 and 19:46 (memory only); runbook is a procedure with no results section; R-72 O-01 raised the same gap.
**Root cause:** Drill needs a scratch MySQL database that the owner must create in cPanel; the task stayed an owner item.
**Business impact:** After data loss the recovery time and completeness for the hub that every platform logs in through are unknown.
**Technical impact:** A dump that verifies (footer check) can still fail on import (collation, grants, size, timeouts).
**Recommended correction:** Run the MySQL drill once, import into a scratch database, run real queries, time the swap rehearsal, and record the result.
**Implementation approach:** Create `restore_check` DB in cPanel; `dot-backup restore-test infodot --time`; import `database.sql`; compare row counts of `users`, `teams`, `licence` tables; record seconds; repeat quarterly.
**Dependencies:** Owner cPanel action; passphrase available.
**Acceptance criteria:** A dated row in the BACKUPS.md table for `infodot` (MySQL) with restore seconds, import seconds, row-count match and swap minutes; RTO stated from measurement.
**Verification method:** Read the Backups run log and the recorded row; re-run on a different date.
**Complexity:** S (about 1 hour of owner time).

### INF-OPS-002
**Finding ID:** INF-OPS-002 | **Category:** Backup and disaster recovery | **Severity:** P1
**Component:** `config/dot_cron.php:1-6`, `app/Support/EssentialCron.php:12-14`, `docs/programme/BACKUPS.md` (status header, "nightly schedule on since 2026-10-27")
**Current condition:** The config and class comments say that under the 2026-11-27 order "nightly backups included" are paused. BACKUPS.md says the nightly host cron line `40 2 * * *` is on. The two can both be true (the backup line is a separate crontab entry, not a Laravel scheduled event, so `EssentialCron` would not skip it), but the memory note says the shared crontab was deliberately reduced to mail and notify work on 2026-11-27. Nobody can tell from the repository which is current. The nightly line has never been evidenced as having run overnight (BACKUPS.md: "first overnight run ... not yet observed"). Backups run manually many times on 2026-12-05 (15 `workflow_dispatch` runs 08:20 to 09:27 UTC, the latest being mode `inventory`) but its host output was not retrievable from the log in this audit.
**Evidence:** `gh run list --workflow backups.yml` shows only `workflow_dispatch` events, never a schedule event (expected, host cron is not GitHub); `dot_cron.php` comment; BACKUPS.md header.
**Root cause:** Two controls on the same crontab with no single status view and no external check of backup age.
**Business impact:** If the nightly line was removed in the pause, RPO is "since the last deploy" (every deploy takes a backup), possibly days, with no alert.
**Technical impact:** Retention and pruning also stop; staleness is flagged only when someone runs `inventory`.
**Recommended correction:** Add `dot-backup` age to a monitored signal and state in one document whether the nightly line is on.
**Implementation approach:** Run `backups.yml` mode `inventory`, paste the age column into BACKUPS.md; add the newest-archive age to `/ready` or to `ops:check` (alert at 36 h) and ensure `ops:check` is in the essential list (it is).
**Dependencies:** Host crontab read (owner or `host-health.yml`).
**Acceptance criteria:** Inventory shows every app age under 36 h on three consecutive mornings; an alert fires in a test when age is forced over 36 h.
**Verification method:** `host-health.yml` crontab section shows `# dot-backup`; inventory ages.
**Complexity:** S.

### INF-OPS-003
**Finding ID:** INF-OPS-003 | **Category:** Backup and disaster recovery | **Severity:** P1
**Component:** `tools/pull-dot-backups.sh`, `tools/backup-pull-serve.sh`, BACKUPS.md "Off-host copy", `~/.dot-backup/offsite.sh` (not present)
**Current condition:** Off-host copy is a daily 04:15 rsync pull to the owner's Mac (no `--delete`, 180 day local retention, FileVault, unprivileged forced-command key). A cloud destination is "not chosen". The passphrase copy in a password manager is "not evidenced". The pull's health is a macOS notification and `~/Backups/pull.log` on that same laptop.
**Evidence:** BACKUPS.md status table rows "Off-host copy" and "Passphrase kept off the host"; first pull evidence dated 2026-10-27; no later pull evidence in the repository.
**Root cause:** Owner chose a bucket but has not provisioned one; passphrase custody is an owner action with no check.
**Business impact:** Laptop loss, sleep or travel means the only copy ages silently; without the passphrase every copy is unreadable.
**Technical impact:** Single off-host copy, single operator, no independent staleness alarm.
**Recommended correction:** Add a second destination (object storage with versioning and its own credentials) and a passphrase custody check.
**Implementation approach:** `offsite.sh` hook documented in BACKUPS.md; test restore from the bucket copy using the password-manager passphrase on another machine (`DOT_BACKUP_PASSFILE`).
**Dependencies:** Owner decision and bucket; host outbound access (NOT VERIFIED).
**Acceptance criteria:** Two independent copies, bucket copy decrypted successfully by a person other than the host, pull age alert reaches a second person.
**Verification method:** Dated restore log from the bucket copy; inventory `offsite status=ok` line in `manifest.log`.
**Complexity:** M.

### INF-OPS-004
**Finding ID:** INF-OPS-004 | **Category:** Monitoring and alert routing | **Severity:** P2
**Component:** `.github/workflows/uptime.yml:1-8`, `config/ops.php:16`, `app/Services/Ops/OpsAlert.php:41`, `config/sentry.php:11`, `.env.example:77`
**Current condition:** External uptime is good (22 hosts, `/up`, `/.env`, plus `/ready` for InfoDot, every 10 minutes, retry once). The alert is "GitHub emails whoever last edited the schedule", so one inbox. Ops alert goes to `OPS_ALERT_ADDRESS`, which logs "off" when unset. Sentry DSN is empty in `.env.example`.
**Evidence:** `gh run list`: last 40 Uptime runs 2026-12-05 12:38 to 19:25 UTC, 39 success, 1 failure at 18:45:15Z (no triage record found). Gaps between runs are 8 to 17 minutes (scheduled GitHub cron drifts). Live `/up` and `/ready` both returned 200 on 2026-12-05.
**Root cause:** No paging path, no second recipient, host-side settings unverifiable from the repo.
**Business impact:** Outages on a weekend or when the operator is away go unseen.
**Technical impact:** No alert on `/ready` degraded reason, backup age, failed jobs.
**Recommended correction:** Route failures to two recipients plus a push channel; prove Sentry and ops mail end to end; record triage of failures.
**Implementation approach:** Add a failure notification step (second email or chat webhook) to uptime.yml; set DSN and `OPS_ALERT_ADDRESS` on host; send one test event.
**Dependencies:** Owner secrets.
**Acceptance criteria:** A forced failure reaches two people in under 15 minutes; a test exception appears in Sentry with release tag.
**Verification method:** Test event screenshot ids; forced failure on a fake host.
**Complexity:** S.

### INF-OPS-005
**Finding ID:** INF-OPS-005 | **Category:** CI/CD | **Severity:** P2
**Component:** `.github/workflows/dependency-audit.yml`, `.github/dependabot.yml`
**Current condition:** The scheduled Dependency audit failed on 2026-11-16, 2026-11-23 and 2026-11-30 (the three most recent runs). The 2026-11-30 table shows advisories in other repositories (Dopemine 60 composer advisories, Charts 15, Design 15, Auction 6; npm high/critical 0). A Dependabot config now exists (R-72 said none).
**Evidence:** `gh run list --workflow dependency-audit.yml`; log table of 2026-11-30. InfoDot's own row was not in the extract read (NOT VERIFIED), InfoDot's CI gate `tools/ci-composer-audit.sh` fails on high or critical.
**Root cause:** Fleet-wide check goes red for repositories nobody is currently fixing (build freeze across the ecosystem).
**Business impact:** A permanently red check teaches people to ignore it; real new advisories hide.
**Technical impact:** InfoDot is the identity hub, so satellite vulnerabilities in SSO consumers matter to its risk.
**Recommended correction:** Split into per-repository checks with owners and an accepted-risk file with expiry dates; fix the framework advisories.
**Implementation approach:** Report-only for repos in freeze; fail only for InfoDot and the SSO-critical ones; bump `laravel/framework` and symfony packages.
**Dependencies:** Satellite repository work.
**Acceptance criteria:** Weekly run green or every red row has an owner and expiry.
**Verification method:** `gh run list` three consecutive greens.
**Complexity:** M.

### INF-OPS-006
**Finding ID:** INF-OPS-006 | **Category:** CI/CD and release | **Severity:** P2
**Component:** `.github/workflows/deploy.yml:44-60,138-146,226-240,603-632`
**Current condition:** Deploy is `workflow_dispatch` only, gated by CI (reuses a passed run for the same SHA), takes a rollback copy, runs `dot-backup run infodot` and `verify infodot` before maintenance mode, migrates, smoke-checks `/`, `/login`, `/up`, `/ready` and a harmless POST for debug pages. On smoke failure the release stays live by design; rollback is a manual restore of the copy and the archive. `gh api .../environments` returns zero environments, so no required reviewer or environment-scoped secrets. Eight recent deploys all succeeded (2026-12-03 to 2026-12-05, all from `main`).
**Evidence:** deploy.yml header and lines above; `gh run list --workflow deploy.yml`.
**Root cause:** Deliberate choice not to auto-roll back (previous false rollbacks); never drilled.
**Business impact:** A bad migration is recovered manually against an undrilled procedure.
**Technical impact:** Migrations are forward-only; no expand-contract guard seen; no release tag or Sentry release.
**Recommended correction:** Add a production GitHub environment with a required reviewer, tag each release, write a drilled "roll back one release" procedure, and add a migration safety check (destructive statements flagged).
**Implementation approach:** Environment `production`; `git tag` at deploy; one rollback rehearsal on a copy; CI step that greps new migrations for `dropColumn`, `drop`, `renameColumn`.
**Dependencies:** INF-OPS-001 drill.
**Acceptance criteria:** Rollback rehearsal log with minutes; environment shows required reviewer; tags exist per release.
**Verification method:** `gh api environments`; rehearsal record.
**Complexity:** M.

### INF-OPS-007
**Finding ID:** INF-OPS-007 | **Category:** CI/CD | **Severity:** P2
**Component:** `gh api repos/sakhilebhayi/InfoDot/branches/main/protection`; `.github/workflows/ci.yml:150` (browser job)
**Current condition:** Protected: 11 required checks (tests 8.4, migrations on MySQL, frontend build and advisories, coverage job, cron runner, docroot guard and inventory, access log review, personal data inventory, off-host pull, backup tool), admins enforced, no force pushes or deletions, 1 approving review. Gaps: `strict:false` (branch need not be up to date before merge), no code-owner review, conversation resolution off, signatures not required, and "browser accessibility and keyboard (Chromium)" is not a required check. How a solo owner satisfies 1 required review with admins enforced is NOT VERIFIED (a bypass list or second account would be needed).
**Evidence:** API output above; CI job list.
**Root cause:** Protection grown by checks, not reviewed as a whole.
**Business impact:** A regression in accessibility or an out-of-date merge can ship.
**Technical impact:** Test of "main plus branch" is not what runs after merge.
**Recommended correction:** Turn on strict status, require the browser job, add CODEOWNERS for `app/Http/Controllers/Api`, `config/licensing.php`, `.github/workflows`.
**Implementation approach:** Branch protection edit by owner; add `.github/CODEOWNERS`.
**Dependencies:** A second reviewer for code owners (see INF-GOV-002).
**Acceptance criteria:** API shows strict true and the browser check listed.
**Verification method:** Re-run the `gh api` call.
**Complexity:** S.

### INF-OPS-008
**Finding ID:** INF-OPS-008 | **Category:** Reliability | **Severity:** P2
**Component:** `docs/programme/RUNBOOK.md`, `docs/programme/runbooks/operational-continuity.md`, `.github/workflows/uptime.yml`
**Current condition:** No written availability objective, no incident severity levels, no status page or user-facing notice channel (grep for RPO, RTO, severity, SLO in the two runbooks found only the BACKUPS cross-reference). `/ready` exists and covers database, cache, storage and the scheduler heartbeat. Hosting is one shared cPanel host (1 GB RAM, 100 processes, 30 entry processes, per BACKUPS.md) with a history of CPU saturation (memory note 2026-11-27).
**Evidence:** greps above; uptime workflow comment lines.
**Root cause:** Programme focused on build, not operations targets.
**Business impact:** No promise can be made to paying companies (INF-PAY-001).
**Technical impact:** No error budget to steer decisions.
**Recommended correction:** Adopt the objectives in section 7; write severity levels into RUNBOOK.md.
**Implementation approach:** Doc change plus monthly availability computed from uptime runs.
**Dependencies:** None.
**Acceptance criteria:** Document exists; monthly availability reported from `gh run list` data.
**Verification method:** Read the document; recompute from runs.
**Complexity:** S.

### INF-OPS-009
**Finding ID:** INF-OPS-009 | **Category:** Backup and disaster recovery | **Severity:** P2
**Component:** `tools/backup-host.sh`; BACKUPS.md "What is backed up, and what is not"
**Current condition:** Not backed up: files outside `storage/app` (e.g. under `public/`, "not detected"), crontab and `~/.dot-cron.d`, DNS, mail, cPanel, MySQL users and grants, non-Laravel docroots. Uploads over 200 MB are skipped with a flag only. MyISAM tables are not snapshot-consistent.
**Evidence:** BACKUPS.md table.
**Root cause:** Tool scope chosen narrow; gaps documented but not closed.
**Business impact:** A rebuild on a new host would miss uploads and mail/DNS settings.
**Technical impact:** Recovery from host loss needs undocumented manual steps.
**Recommended correction:** Inventory what lives outside `storage/app`, raise or remove the cap with an alert, export DNS zone and crontab to the archive set.
**Implementation approach:** Extend manifest; add `uploads_over_cap` to the alert.
**Dependencies:** INF-OPS-001.
**Acceptance criteria:** A bare-host rebuild checklist passes a rehearsal.
**Verification method:** Table-top rebuild with timing.
**Complexity:** M.

### INF-OPS-010
**Finding ID:** INF-OPS-010 | **Category:** Security hardening | **Severity:** P3
**Component:** live response headers of https://infodot.co.za/
**Current condition:** `strict-transport-security: max-age=15552000` (180 days) with no includeSubDomains or preload visible; `dig CAA infodot.co.za` returns nothing. CSP uses nonces; `x-frame-options: SAMEORIGIN`. Server LiteSpeed.
**Evidence:** `curl -sI`; `dig +short CAA`.
**Root cause:** Carried R-72 O-12 and S-07, unchanged.
**Business impact:** Low; subdomain downgrade risk across 22 subdomains.
**Technical impact:** Certificates could be issued by any CA.
**Recommended correction:** Raise HSTS to one year with includeSubDomains after all subdomains are verified HTTPS; add CAA.
**Implementation approach:** Header config and DNS record.
**Dependencies:** Subdomain HTTPS check (uptime already probes them).
**Acceptance criteria:** Header and CAA present.
**Verification method:** `curl -I`, `dig CAA`.
**Complexity:** S.

### INF-OPS-011
**Finding ID:** INF-OPS-011 | **Category:** Documentation | **Severity:** P3
**Component:** `/Users/sakhilebhayi/Dot/InfoDot/CLAUDE.md` (Stack and Database sections)
**Current condition:** States PostgreSQL 16 shared database, "nothing has ever been executed against a real environment", and only Sanctum handoff. BACKUPS.md and deploy docs show MySQL for InfoDot, a live site and OIDC. The file also says "This file was stale, corrected 2026-08-02" and is stale again.
**Evidence:** CLAUDE.md lines under "Database" versus BACKUPS.md "MySQL / MariaDB database (InfoDot, Mines)".
**Root cause:** No doc-drift check in CI.
**Business impact:** New engineers and agents act on wrong facts.
**Technical impact:** Wrong assumptions about the shared DB and restore procedure.
**Recommended correction:** Rewrite from verified facts; add a docs freshness check.
**Implementation approach:** Single PR; CI test that asserts DB driver text matches `config/database.php` default.
**Dependencies:** None.
**Acceptance criteria:** CLAUDE.md agrees with production.
**Verification method:** Read and compare.
**Complexity:** S.

### INF-OPS-012
**Finding ID:** INF-OPS-012 | **Category:** Backup security | **Severity:** P3
**Component:** `tools/backup-host.sh`; BACKUPS.md "Encryption and key handling"
**Current condition:** AES-256-CBC with PBKDF2 200k, not authenticated; `.sha256` sits next to the archive, so someone who can write both can alter them. Passphrase file is on the same host as the archives.
**Evidence:** BACKUPS.md states both limits itself.
**Root cause:** `openssl enc` has no AEAD mode.
**Business impact:** Low for accidental damage, relevant for a hostile host.
**Technical impact:** Tampering undetectable if both files are changed.
**Recommended correction:** Use `age` or `gpg` with a public key whose private half never lives on the host; keep the checksum list on the Mac.
**Implementation approach:** Encrypt to a public key; pull verifies against a local manifest.
**Dependencies:** INF-OPS-003.
**Acceptance criteria:** Host cannot decrypt its own archives.
**Verification method:** Fake-host test.
**Complexity:** M.

### INF-EML-001
**Finding ID:** INF-EML-001 | **Category:** Email authentication | **Severity:** P1
**Component:** DNS for infodot.co.za
**Current condition:** `dig` on 2026-12-05: SPF `v=spf1 +a +mx +ip4:198.38.92.233 include:spf.mysecurecloudhost.com ~all`; DMARC `v=DMARC1; p=none;` (no `rua`, no `pct`); DKIM selector `default` present (RSA key, 417 chars returned); MX points to `infodot.co.za` itself (the shared host).
**Evidence:** `dig +short TXT infodot.co.za`, `_dmarc`, `default._domainkey`. R-72 E-01 was the same.
**Root cause:** Monitoring-only DMARC left in place; reporting address not published although JOURNEY_MAIL_GO_LIVE.md step 4 asks for it.
**Business impact:** Spoofed mail from InfoDot's domain is not rejected; deliverability reputation cannot be measured; matters before journey email goes live and before licence receipts are sent.
**Technical impact:** No DMARC aggregate data to prove SPF and DKIM alignment.
**Recommended correction:** Publish `rua`, observe 2 to 4 weeks, move to `quarantine`, then `reject`; change SPF to `-all` after the sender list is proven.
**Implementation approach:** `v=DMARC1; p=none; rua=mailto:dmarc@infodot.co.za` now; review reports; stage `pct`.
**Dependencies:** A mailbox that receives reports.
**Acceptance criteria:** Reports arriving; policy `quarantine` or stronger; SPF `-all`.
**Verification method:** `dig`; aggregate report sample.
**Complexity:** S.

### INF-EML-002
**Finding ID:** INF-EML-002 | **Category:** Email | **Severity:** P2
**Component:** `docs/programme/JOURNEY_MAIL_GO_LIVE.md` step 6; `app/Console/Commands` (`journey:suppress`)
**Current condition:** Bounces and complaints are suppressed by a manual command ("Bounces are not picked up automatically yet"). Journey mail has a one-click unsubscribe and opt-out; other mail types were not checked for suppression.
**Evidence:** go-live document; code search for "bounce" returned only journey files.
**Root cause:** Shared SMTP host exposes no webhook; no mailbox parsing.
**Business impact:** Repeated sends to dead addresses harm sender reputation on a shared IP.
**Technical impact:** Hard bounces keep consuming the per-run cap (60).
**Recommended correction:** Parse the bounce mailbox (VERP or DSN) daily and suppress hard bounces and complaints automatically; move to a transactional provider with webhooks when volume justifies.
**Implementation approach:** Scheduled `mail:bounces` command (essential list) reading the bounce mailbox.
**Dependencies:** INF-EML-003.
**Acceptance criteria:** A test bounce suppresses the address within a day.
**Verification method:** Seed address that bounces; inspect suppression table.
**Complexity:** M.

### INF-EML-003
**Finding ID:** INF-EML-003 | **Category:** Email | **Severity:** P2
**Component:** `config/journey_mail.php:12` (`JOURNEY_MAIL_ENABLED` default false), `app/Services/Journey/JourneyMailer.php`, `app/Console/Commands/JourneyMailCheck.php`, `routes` unsubscribe
**Current condition:** Off by default. Controls are good: global enable, per-run cap 60, 72 h minimum gap, 30 day max age, max 3 attempts with 6 h retry, one-click unsubscribe, transactional versus guidance split, admin tab. Live SMTP delivery has never been proven (go-live steps 1 to 3 have no recorded results). Not run: `journey:mail-check`, no sample sent (rules forbid sending here).
**Evidence:** config file; go-live doc; no evidence record.
**Root cause:** Owner go-live steps pending.
**Business impact:** Switching on untested could send to many people with a failing path or land in spam.
**Technical impact:** Unknown header alignment, link host, rate limits of the shared SMTP.
**Recommended correction:** Execute the go-live document and record the results; ramp with the cap.
**Implementation approach:** Sample to two seed inboxes (Gmail, Outlook) with header screenshots; then day-one cap 20.
**Dependencies:** INF-EML-001, INF-EML-002.
**Acceptance criteria:** SPF, DKIM and DMARC pass in headers; unsubscribe works; no spam placement in seed inboxes.
**Verification method:** Raw headers; admin tab counts.
**Complexity:** S.

### INF-EML-004
**Finding ID:** INF-EML-004 | **Category:** Email / monitoring | **Severity:** P2
**Component:** `app/Services/Ops/OpsAlert.php:69` (`Mail::to($address)->send`)
**Current condition:** Operations alerts are sent by the same mail transport that user mail uses. If SMTP fails, alerts about it also fail. Carried from R-72 E-09; still true in code.
**Evidence:** Code line; `config/ops.php`.
**Root cause:** One transport.
**Business impact:** Silent failure of both.
**Technical impact:** Mail failures counted at warning level (E-09) not re-tested.
**Recommended correction:** Send the alert over a second route (GitHub notification from uptime.yml, or a secondary SMTP/relay).
**Implementation approach:** See INF-OPS-004; add a `mail` probe to `/ready`.
**Dependencies:** INF-OPS-004.
**Acceptance criteria:** SMTP outage still reaches the operator.
**Verification method:** Point SMTP to a bad host on a fake environment.
**Complexity:** S.

### INF-EML-005
**Finding ID:** INF-EML-005 | **Category:** Email / queue | **Severity:** P2
**Component:** `.env.example:22-23` (`QUEUE_CONNECTION=database`), `config/dot_cron.php:11-14` (`queue:work` always allowed)
**Current condition:** R-72 E-06 (sync sending in the request) appears fixed in the example file and the essential-cron rule keeps the queue worker alive. Production `.env` value is NOT VERIFIED. Failed-job alerting (E-09) was not re-tested. Duplicate-send protection: licence and digest commands were not exercised.
**Evidence:** files above.
**Root cause:** Production configuration is not readable from the repository.
**Business impact:** A stuck worker delays verification and reset mail.
**Technical impact:** `failed_jobs` growth unseen.
**Recommended correction:** Add queue depth and oldest-job age to `/ready` and `ops:check`.
**Implementation approach:** Count `jobs` and `failed_jobs`; alert beyond thresholds.
**Dependencies:** INF-OPS-004.
**Acceptance criteria:** Test job stuck for 10 minutes triggers an alert.
**Verification method:** `php artisan queue:work` stopped on a copy.
**Complexity:** S.

### INF-EML-006
**Finding ID:** INF-EML-006 | **Category:** Email content | **Severity:** P3
**Component:** `app/Mail/*` (13 mailables), `app/Notifications/EmailAddressChanged.php`, `app/Http/Controllers/NotificationPreferencesController.php`
**Current condition:** Mailables exist for security notices, welcome, account closed, membership change, licence notice, digests. Preferences controller exists. R-72 E-03/E-04/E-05/E-07 items (security notices, markdown injection from company names, email change without password) were NOT re-tested this audit.
**Evidence:** file listing only.
**Root cause:** Out of the read-only time budget.
**Business impact:** Possible link injection in mail from the InfoDot domain.
**Technical impact:** Unknown.
**Recommended correction:** Re-test each carried item with a feature test.
**Implementation approach:** Tests using `Mail::fake()` for each template with hostile input.
**Dependencies:** None.
**Acceptance criteria:** Tests pass for escaping and security-notice sending.
**Verification method:** `php artisan test --filter=Mail`.
**Complexity:** M.

### INF-PAY-001
**Finding ID:** INF-PAY-001 | **Category:** Payments and commercial readiness | **Severity:** P1
**Component:** `config/licensing.php:34-41` (price env empty), `docs/programme/runbooks/paystack-live-verification.md`, `app/Services/Licensing/FinanceCheckout.php`, `app/Services/Seminars/FinanceMarketplace.php`
**Current condition:** InfoDot takes no card. Purchases go to Dot.Finance (Paystack lives there). Seats cannot be bought until `LICENCE_SEAT_PRICE_MINOR` and currency are set and Finance is connected; owner pricing note says R98 per user per month flat, no VAT. The live verification runbook states "None of these has been checked against Dot.Finance" and "No real Paystack call has been made on InfoDot's behalf". No payment initiated here.
**Evidence:** config and runbook text.
**Root cause:** Commercial go-live deliberately gated on owner decisions and a controlled live transaction.
**Business impact:** The company-licence revenue path is unproven, so revenue claims and R-53 cutover (one free seat) carry risk.
**Technical impact:** Success, cancel and decline paths, webhook redelivery and entitlement timing have no live evidence.
**Recommended correction:** Run the runbook window (R10 to smallest ZAR amount), once success, once cancel, once decline, plus webhook resend.
**Implementation approach:** Follow runbook sections 0 to 3; record references.
**Dependencies:** Dot.Finance live Paystack, owner window.
**Acceptance criteria:** One entitlement per paid event after a resend; failed attempts leave none; settlement reconciles.
**Verification method:** Paystack dashboard and Finance records matched to `team_licence_events`.
**Complexity:** M.

### INF-PAY-002
**Finding ID:** INF-PAY-002 | **Category:** Payments | **Severity:** P2
**Component:** `app/Http/Controllers/Api/LicenceReconcileController.php`, `routes/api.php:72-76`, `app/Services/Licensing/LicenceBatchEvents.php:20`
**Current condition:** Inbound money events are verified (HMAC-SHA256 over timestamp plus raw body, 300 s window, constant-time compare, 401 on bad signature, event id format check, one-time apply by unique `event_id` inside the same transaction, throttle `finance-callbacks`). Reconcile is a read-only GET that Dot.Finance calls; no InfoDot scheduled command compares its seat state against Finance. Cancellation actions exist (`release`, `reduce`, `cancel`, `close`) but refund handling is NOT VERIFIED.
**Evidence:** `PlatformSubscriptionEventsController.php:19-34`; routes.
**Root cause:** Reconciliation designed as a Finance-side pull.
**Business impact:** A missed callback leaves a paid customer without seats until someone notices.
**Technical impact:** Drift is invisible to InfoDot.
**Recommended correction:** Daily reconcile job per company with paid batches and an alert for mismatches.
**Implementation approach:** `licence:reconcile` calling Finance read API, added to the essential cron list.
**Dependencies:** INF-PAY-001.
**Acceptance criteria:** Injected mismatch alerts within a day.
**Verification method:** Feature test with Finance faked.
**Complexity:** M.

### INF-PAY-003
**Finding ID:** INF-PAY-003 | **Category:** Payments | **Severity:** P2
**Component:** `app/Services/Gigs/GigPayments.php`, `app/Http/Controllers/SeminarPayoutsController.php`, `app/Http/Controllers/SeminarPaymentsModerationController.php`, `/finance/gig-escrow-events`, `/finance/ticket-events`
**Current condition:** Gig escrow, partner commission transfers ("idempotent on the payout ref") and seminar payouts are built (R-76) and use the same signed channel. No live evidence of any money moving; R-76 report says built, not live. Refund and dispute path: not verified here.
**Evidence:** files listed; `routes/api.php:52-58`.
**Root cause:** Features built ahead of Finance live readiness.
**Business impact:** Escrow disputes without a proven refund path are a trust and legal risk.
**Technical impact:** Edge cases (partial payment, overpayment) held for review only in Finance (CARRIED).
**Recommended correction:** Keep these features off until INF-PAY-001 passes; add an escrow dispute runbook.
**Implementation approach:** Feature flags verified off in production (NOT VERIFIED), runbook.
**Dependencies:** INF-PAY-001.
**Acceptance criteria:** Flags documented; dispute path rehearsed on test mode.
**Verification method:** Read production flags via `config:show` by the owner.
**Complexity:** M.

### INF-ECO-001
**Finding ID:** INF-ECO-001 | **Category:** Ecosystem integration | **Severity:** P2
**Component:** `routes/oauth.php:40-50`, `app/Http/Controllers/Api/EcosystemRedeemController.php`, `config/ecosystem.php`
**Current condition:** InfoDot is the only login for every platform (R-54), OIDC discovery and userinfo exist, one-time handoff and launch codes are used. 22 satellite hosts probed by uptime. If InfoDot is down no one can sign in anywhere; no documented break-glass, offline session length or degraded mode. R-72 S-08 (non-atomic redeem) not re-tested.
**Evidence:** routes; uptime host list.
**Root cause:** Central identity by design.
**Business impact:** One outage is a fleet outage for new sessions.
**Technical impact:** Failure isolation depends on satellite session lifetime.
**Recommended correction:** Document session TTL per satellite, add an SSO-specific canary, make redeem atomic.
**Implementation approach:** Probe `/.well-known/openid-configuration` and a test token redemption from the uptime job; `Cache::lock` or DB delete-returning on redeem.
**Dependencies:** Satellite repos.
**Acceptance criteria:** Concurrency test passes; canary alerts.
**Verification method:** Parallel redeem test.
**Complexity:** M.

### INF-ECO-002
**Finding ID:** INF-ECO-002 | **Category:** Ecosystem integration | **Severity:** P2
**Component:** `docs/programme/runbooks/operational-continuity.md` (OIDC signing keys row)
**Current condition:** OIDC signing keys live as untracked files in `storage/oauth-*.key` on the host. Recovery is "regenerate", which invalidates issued tokens. Passport keys are not in the encrypted backup unless under `storage/app` (they are not; backup excludes everything outside `storage/app`), so a host loss means new keys and a forced re-login across all platforms. No rotation drill, no JWKS overlap.
**Evidence:** continuity table; BACKUPS.md scope.
**Root cause:** Keys handled as host files.
**Business impact:** Planned rotation causes a fleet-wide sign-out.
**Technical impact:** No key overlap period.
**Recommended correction:** Include keys in the encrypted archive; publish old and new keys in JWKS during rotation; rehearse.
**Implementation approach:** Add `storage/oauth-*.key` to backup set; two-key JWKS.
**Dependencies:** INF-OPS-009.
**Acceptance criteria:** Rotation without forced sign-out in a rehearsal.
**Verification method:** Rehearsal against a satellite test client.
**Complexity:** M.

### INF-GOV-001
**Finding ID:** INF-GOV-001 | **Category:** Administration and governance | **Severity:** P2
**Component:** `app/Http/Middleware/EnsurePlatformAdmin.php`, migration `2026_11_14_100100_add_is_platform_admin_to_users.php`, `app/Models/*Event.php`
**Current condition:** Platform admin is one boolean flag plus moderator role; both require two-factor sign-in to work (R-72 S-02 fixed and confirmed in the middleware). Audit trails exist as domain tables (account suspension, booking, gig, licence, platform entitlement, verification, support events). A single administrator can change entitlements, suspend accounts and view support data; no separation of duties or approval step, and no unified tamper-resistant trail (append-only guarantee NOT VERIFIED).
**Evidence:** file list; middleware text.
**Root cause:** Single-owner operating model.
**Business impact:** One compromised or mistaken admin can grant paid entitlements or suspend accounts without a second check.
**Technical impact:** Reconstructing "who did what" needs several tables.
**Recommended correction:** Split roles (support, billing, platform), require a reason and second approver for entitlement grants, and mirror events to an append-only log.
**Implementation approach:** Gate per ability; one `admin_audit` table with hash chaining.
**Dependencies:** INF-GOV-002.
**Acceptance criteria:** Every admin write produces an immutable record with actor, reason and request id.
**Verification method:** Feature test enumerating admin routes.
**Complexity:** L.

### INF-GOV-002
**Finding ID:** INF-GOV-002 | **Category:** Governance | **Severity:** P2
**Component:** `docs/programme/runbooks/operational-continuity.md` (opening paragraph)
**Current condition:** The continuity document states "InfoDot (and the Dot fleet) currently depends on one operator". Deploy keys, GitHub, backup passphrase, registrar, Paystack and the alert inbox are all with the owner. Domain renewed to 2027-11-27 (carried).
**Evidence:** document text.
**Root cause:** One-person company.
**Business impact:** Illness or lost access stops all operation and recovery.
**Technical impact:** Recovery requires the passphrase and SSH keys that only one person holds.
**Recommended correction:** Name a trusted second person with sealed break-glass access and a yearly drill.
**Implementation approach:** Sealed credential envelope or password-manager emergency access.
**Dependencies:** Owner decision.
**Acceptance criteria:** Second person completes a restore from the runbook alone.
**Verification method:** Drill record.
**Complexity:** M.

### INF-GOV-003
**Finding ID:** INF-GOV-003 | **Category:** Governance | **Severity:** P3
**Component:** `app/Http/Controllers/Admin/SupportDeskController.php`, `app/Models/SupportEvent.php`
**Current condition:** A support desk, moderation roles and POPIA documents exist (`POPIA_READINESS.md`, `POPIA_INVENTORY.md`). No documented response targets for support, takedown or data requests were found.
**Evidence:** file listing; no SLA text in the runbooks read.
**Root cause:** Pre-launch.
**Business impact:** Statutory (POPIA) response times are not operationalised.
**Technical impact:** None.
**Recommended correction:** Define targets (see section 7) and show an age-of-oldest-open ticket on the admin dashboard.
**Implementation approach:** Config values and a dashboard counter.
**Dependencies:** None.
**Acceptance criteria:** Targets published; counter live.
**Verification method:** Read admin page.
**Complexity:** S.

## 3. Verified strengths

* Branch protection on `main`: 11 required checks, admins enforced, no force push or deletion, 1 required review (`gh api`).
* CI gates: PHPStan baseline can only shrink, Pint, composer and npm advisory gates that fail closed (with a stub test), migrations on MySQL, build-asset host check, coverage floor file.
* Deploy: CI reuse for the exact SHA, rollback copy, backup plus verify before release (`deploy.yml:226-240`), smoke check including `/ready` and a POST for debug leakage, post-deploy probe of the application folder.
* Backup tool: fixed modes, no free-form remote command, secrets by SSH, scratch-only restore with refusing targets, tested against a fake host in CI, forced-command read-only pull key that cannot delete the Mac copy.
* Monitoring: external probe of 22 hosts and `/.env` exposure, `/ready` checks database, cache, storage and scheduler heartbeat (live `/up` and `/ready` 200 today).
* Payment callbacks: constant-time HMAC with timestamp window, idempotent per event, throttled, refuse when the secret is unset.
* Admin and moderator powers require two-factor.
* Email: DKIM selector present; journey engine has caps, gaps, retries, unsubscribe and a master switch.
* Honest documentation: BACKUPS.md labels what is measured versus planned.

## 4. Could not verify (evidence needed)

| Item | Evidence needed |
|---|---|
| Nightly backup currently running | `backups.yml` mode `inventory` output with ages, or crontab from `host-health.yml` |
| MySQL restore time and swap time | Completed `mysql-restore-drill.md` record |
| Off-host pull health since 2026-10-27 | `~/Backups/pull.log` excerpt |
| Passphrase held in password manager | Owner confirmation plus a restore test from that copy |
| Production `QUEUE_CONNECTION`, `MAIL_*`, `SENTRY_*`, `OPS_ALERT_ADDRESS` | Host `php artisan config:show` or redacted `.env` key list |
| Live SMTP delivery and spam placement | `journey:mail-check --send-to` result and headers |
| Paystack live transactions and webhook configuration | Dot.Finance records and Paystack dashboard |
| Who approves the required review on a solo repository | Branch protection bypass list or second account |
| Triage of the 18:45Z uptime failure | Run log and operator note |
| InfoDot row in the 2026-11-30 dependency audit | Full run summary |
| Production access logs and security headers on satellites | Not in scope of this file |

## 5. Prior findings status (R-72 and R-73, re-checked today)

| Prior | Status today | Basis |
|---|---|---|
| O-01 restore never drilled | **Still open** | BACKUPS.md table, only Memory SQLite |
| O-02 `/ready` unwatched, Sentry/alert mailbox unverified | **Partly closed**: `/ready` is probed in `uptime.yml`; Sentry and mailbox still unverified | uptime.yml, `.env.example` |
| O-03 deploy takes no snapshot | **Closed** | `deploy.yml:226-240` |
| O-04 smoke omits `/ready`, failed smoke leaves release live | **Partly closed**: `/ready` added; release still stays live by design | `deploy.yml:608,632` |
| O-05 flaky test | **NOT VERIFIED** | not re-run |
| O-06/07 browser and coverage not gating | **Partly closed**: browser job exists in CI but is not a required check; coverage job is "measured, not yet gating" | ci.yml, protection |
| O-08 dependency audit red | **Still open** (red 11-16, 11-23, 11-30); Dependabot config now exists | gh runs |
| O-09 single off-host copy, passphrase not evidenced | **Still open** | BACKUPS.md |
| O-10..O-15 | O-12 HSTS **still open** (180 days); others NOT VERIFIED | curl |
| E-01 DMARC p=none, SPF softfail | **Still open** | dig |
| E-06 sync queue in production | **Example fixed; production NOT VERIFIED** | `.env.example:23` |
| E-09 alerts use the same SMTP | **Still open** | `OpsAlert.php:69` |
| E-03/E-04/E-05/E-07 mail content and security notices | **NOT VERIFIED** (not re-tested) | see INF-EML-006 |
| S-02 admin needs two-factor | **Closed** | middleware text |
| S-08 non-atomic launch-code redeem | **NOT VERIFIED** | see INF-ECO-001 |
| S-09 HMAC does not cover method/path | **NOT VERIFIED** | signature is over timestamp and body only per controller comment |
| P-30 cron jobs vs 115 s kill | **NOT VERIFIED** | essential-only reduces the load |

## 6. Scores (0 to 10, earned by evidence only)

| Area | Score | Reasoning | Missing evidence | Needed for 9 or 10 |
|---|---|---|---|---|
| Reliability | 6.0 | Live health endpoints green, external probe of 22 hosts, rate limits, readiness checks; but shared host with past saturation, no objectives, 10 minute drifting probe, one failure untriaged | Monthly availability numbers, incident log, triage records | Written SLOs with measured availability for 90 days, second alert path, paging, load test |
| Backup and disaster recovery | 5.0 | Well-designed encrypted tool, verify, retention, pull copy, pre-release backup; no production DB restore, nightly state unknown, one laptop copy | MySQL drill, inventory ages, passphrase custody, bucket copy | Two off-host copies, quarterly drilled restore with measured RTO, backup-age alert, scope gaps closed |
| DevOps and deployment | 7.0 | Strong gates, backup before release, smoke checks, protected main; manual deploy, no environment, no tested rollback, weak review model, red dependency audit | Rollback rehearsal, environment config, review bypass explanation | Production environment with approver, release tags, drilled rollback, strict protection, green audit |
| Monitoring and observability | 5.5 | External uptime and `/ready`, ops alert command, 15 and 10 minute checks; single inbox, same SMTP, Sentry unproven, no queue or backup metrics | Sentry event, alert delivery test, failed jobs view | Two-channel alerting proven by test, queue, backup and bounce metrics, dashboards |
| Payments and billing | 5.0 | Signed idempotent callbacks, no card handling, honest runbook, priced via env; zero live transactions, no InfoDot reconcile job, refunds unverified | Live Paystack run, Finance records, reconciliation | Live controlled transactions evidenced, daily reconcile with alerts, refund and dispute path rehearsed |
| Ecosystem integration | 6.5 | OIDC discovery, handoff tokens, registry, uptime of satellites; single login point, key handling, atomic redeem unproven | Concurrency test, key rotation rehearsal | Break-glass, key overlap rotation, SSO canary, per-satellite contract tests |
| Administration and governance | 5.5 | Two-factor for privileged roles, many domain event tables, support desk, POPIA docs; single role flag, no separation of duties, one operator | Immutable audit proof, approval flow | Role split, dual approval for entitlements, append-only audit, second trusted operator |
| Documentation and operational readiness | 6.0 | Extensive, honest runbooks (BACKUPS, RUNBOOK, continuity, Paystack, drill); drift (CLAUDE.md), no severity levels, drills not recorded | Drill records, severity process | Single current index, severity and escalation, drill log with dates, doc freshness checks |

## 7. Proposed objectives

Targets proposed for owner approval (they are proposals, not measured values).

| Item | Proposal | Reason |
|---|---|---|
| RPO, InfoDot database | 24 h now (nightly); 4 h after a bucket copy and a second dump at 14:40 | Nightly cadence is the worst case today |
| RPO, off-host | 36 h | Age of the Mac copy after one missed pull |
| RTO, InfoDot (database only damaged) | 2 h, to be replaced by the measured value after INF-OPS-001 | Not measured |
| RTO, host loss (rebuild) | 24 h | Needs INF-OPS-009 and INF-OPS-003 |
| Availability, InfoDot public site and sign-in | 99.5 % monthly (about 3.6 h), measured from uptime runs | Single shared host |
| Availability, satellites | 99.0 % | Same host class |
| Alert time | detect within 15 minutes, acknowledge within 30 minutes in business hours | Probe every 10 minutes |
| Backup freshness | newest archive under 36 h, alert at 30 h | Existing inventory flag is 36 h |
| Mail | 95 % of transactional mail delivered within 5 minutes; bounce rate under 2 %; complaint rate under 0.1 % | Industry norms |
| Webhook handling | 100 % of signed events applied exactly once; unprocessed events older than 15 minutes alert | Finance contract |
| Support | acknowledge in 1 business day; POPIA requests within 30 days | To be confirmed against the statute |

Incident severity levels:

* **SEV1**: site or sign-in down, data loss or exposure, wrong money or entitlement applied, `/.env` exposed. Page the operator at once; update users within 30 minutes; review within 5 days.
* **SEV2**: a core feature degraded (mail not sending, queue stuck, one satellite down, backup older than 36 h). Respond within 2 hours; fix or workaround within 1 day.
* **SEV3**: single user or minor feature fault, dependency advisory with no exploit path. Next business day; fix within 2 weeks.
* **SEV4**: cosmetic or documentation. Planned work.

## 8. Order of work suggested

1. Run `inventory` and the MySQL restore drill, record both (INF-OPS-001, 002).
2. Publish DMARC `rua` and run the journey go-live steps 1 to 4 (INF-EML-001, 003).
3. Provision the second off-host copy and passphrase custody check (INF-OPS-003).
4. Second alert path and Sentry proof (INF-OPS-004, EML-004).
5. Controlled Paystack window through Dot.Finance (INF-PAY-001), then the reconcile job (INF-PAY-002).
6. Environment gate, strict protection, rollback rehearsal (INF-OPS-006, 007).
