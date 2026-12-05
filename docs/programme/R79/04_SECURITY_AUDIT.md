# R-79 Security audit (CISO view), InfoDot

Date: 2026-12-05. Branch `audit-r79-full`. Read-only: no application code, config, tests or database were changed. Live checks were plain GET/HEAD requests and `dig`/`openssl`/`whois` only. No secret or personal data value is printed here.

Method: code traced from today's tree (routes via `php artisan route:list --json`, middleware, policies, controllers, services), `composer audit`, `npm audit --omit=dev`, one targeted test file (`PersonaAccessMatrixTest`, 9 passed, 74 assertions), live headers, DNS and exposed-file probes. Prior scores (R-72 6.9, R-73 7.3 to 8.0) were not used. "NOT VERIFIED" means the evidence needed is named.

## Summary

InfoDot's core is stronger than a typical Laravel app of this size. Authentication has layered throttling, a 12-character breached-password rule, mandatory two-factor for administrators and moderators, per-account limits on password and email changes, new-device mail, and a restricted OIDC provider (code plus S256 PKCE only, exact https redirect URIs, 15-minute tokens). Tenant isolation follows a consistent pattern (policy gate, then a "belongs to this team" check on every child record). Output escaping, SSRF defence (resolved-IP pinning, every redirect re-vetted), upload sniffing and the nonce-based enforced CSP all check out in code. `composer audit` and `npm audit` report zero advisories today.

No P0 or P1 finding. The open risk sits in four places: email authentication and deliverability just as journey emails go live, the absence of an authentication audit trail, POPIA data-subject and retention gaps, and thin encryption at rest. Several R-72 and enterprise-register items remain open (listed below).

Counts: P0 0, P1 0, P2 5, P3 12.

## Findings table

| ID | Severity | Title |
|---|---|---|
| INF-SEC-001 | P2 | DMARC `p=none` with no report address, SPF `~all`, no MTA-STS, CAA or DNSSEC, while journey email is about to go live |
| INF-SEC-002 | P2 | Journey email: bounces and complaints are suppressed by hand only; direct-marketing lawful basis not recorded |
| INF-SEC-003 | P2 | No server-side authentication audit trail (failed sign-ins, lockouts, 2FA failures, password and 2FA changes) |
| INF-SEC-004 | P2 | No account-level data export for access requests (POPIA s23); only five partial exports |
| INF-SEC-005 | P2 | Encryption at rest covers three verification columns and 2FA secrets only; contact data, enquiries, bookings and evidence files are plaintext |
| INF-SEC-006 | P3 | Account deletion leaves authored posts with a dangling `user_id`; retention is not scheduled for several personal-data tables |
| INF-SEC-007 | P3 | Journey "verify" reminders go to unverified third-party addresses with no unsubscribe |
| INF-SEC-008 | P3 | CSP keeps `unsafe-eval`, `connect-src https:`, `form-action https:`; HSTS has no subdomains or preload (R72 S-07) |
| INF-SEC-009 | P3 | Inter-service HMAC covers timestamp and body only; 5-minute replay window; static shared platform secrets not yet rotated (R72 B-14) |
| INF-SEC-010 | P3 | Registration still reveals whether an address has an account (R72 S-04, partly closed) |
| INF-SEC-011 | P3 | Sessions: database sessions stored unencrypted, remember-me lifetime is the framework default, 3-hour password-confirm window |
| INF-SEC-012 | P3 | Privileged money and review actions rely on a controller check, not the middleware; no second approver |
| INF-SEC-013 | P3 | Livewire update and upload endpoints are unthrottled at route level; upload preview list includes SVG |
| INF-SEC-014 | P3 | Delivery pipeline: actions pinned to tags, no `environment:` approval on deploy, no secret-scanning or SAST job in the repo (R72 O-15) |
| INF-SEC-015 | P3 | Uploads have no malware scan; host-supplied seminar meeting link is an unrestricted redirect (R72 B-12) |
| INF-SEC-016 | P3 | `X-Perf-Key` Server-Timing gate: static key, no throttle on guesses |
| INF-SEC-017 | P3 | OIDC `iss` is derived from the request host; `TrustHosts` middleware is disabled |
| INF-SEC-018 | P3 | Dotfile and log protection lives in host config, not in the repo's `.htaccess`; Livewire source map and server banner are public |

## Verified strong controls

Each was read in code; live items were fetched.

| Control | Evidence |
|---|---|
| Password hashing | `config/hashing.php`: bcrypt, 12 rounds; `FortifyServiceProvider::boot` rehashes old hashes at sign-in |
| Password policy | `AppServiceProvider.php:112` `Password::min(12)->uncompromised()`, used by `CreateNewUser`, `ResetUserPassword`, `UpdateUserPassword` via `PasswordValidationRules` |
| Sign-in throttling | `FortifyServiceProvider` limiter `login`: 5/min per email+IP, 30/min per IP, 20 per 15 min per account (lower-cased email); `two-factor` limiter 5/min per login id |
| Other auth throttles | `ThrottleAccountForms` (global): register 30, forgot 6, reset 10 per 10 min per IP, plus 5 per email; `ThrottledConfirmPassword`; `UpdateUserPassword` and email change allow 5 wrong passwords per 10 min per account |
| Email change needs the password; old address told | `UpdateUserProfileInformation::update` (`current_password` required when email differs, `EmailAddressChanged` to previous address, verification reset) |
| 2FA for privileged roles | `EnsurePlatformAdmin`, `EnsureModerator`, `User::hasSecuredSignIn()` (secret and confirmed); `Gate administer-platforms` in `AuthServiceProvider`; `isModerator()` and `isPlatformAdmin()` both include 2FA. Platform-admin role is granted only by CLI `platform-admin:grant`; no route grants it |
| New-device and security mail | `Login` listener in `AppServiceProvider` calls `SignInDevices::record` and `AccountMail::newSignIn`; 2FA enabled/disabled, recovery codes, other-browser logout, password changed all mail the user |
| Cookies and session | Live: `infodot_session` `secure; httponly; samesite=lax`; `XSRF-TOKEN` `secure; samesite=lax`; `config/session.php:173/186/201` |
| Transport | Live: TLS 1.2 and 1.3 only (1.0, 1.1 refused), Let's Encrypt cert to 2027-01-31, HTTP 301 to HTTPS, HSTS `max-age=15552000` |
| Enforced nonce CSP | `SecurityHeaders` sets `Content-Security-Policy` (not report-only; live header confirmed), `object-src 'none'`, `base-uri 'self'`, `frame-ancestors 'self'`, `script-src-attr 'none'`; nosniff, referrer, permissions policy |
| Host-header poisoning | `CanonicalUrl::apply` forces `APP_URL` as root for any non-own Host; reset and verify mails use it |
| IP trust | `TrustProxies::$proxies` unset, so `X-Forwarded-For` cannot spoof the rate-limit key (site is served directly by LiteSpeed) |
| OIDC provider | `routes/oauth.php` registers only authorize and token (Passport routes ignored); `EnforceOidcRules` requires `response_type=code`, `openid` scope, state and nonce length, `S256` PKCE; clients created confidential with exact https redirect and post-logout URIs (`SsoPlatform` command, `createAuthorizationCodeGrantClient`); access token 15 min, refresh 1 day; suspended accounts get no tokens; end-session redirects only to registered post-logout URIs and asks for confirmation without a valid `id_token_hint`. Discovery lists S256 only |
| Launch-token redeem | `EcosystemRedeemController`: platform secret by `hash_equals`, audience-bound token name, ability, expiry, email verified before spend, single use enforced by delete count (closes R72 S-08), suspended and entitlement checks. `/auth/ecosystem` is now an inert redirect (closes enterprise A-01/B-02, A-08) |
| API token abuse | `Sanctum::authenticateAccessTokensUsing` refuses launch-code tokens as bearer tokens and tokens of suspended users; `User::$hidden` includes 2FA secret and recovery codes (enterprise A-10) |
| Tenant isolation | `TeamPolicy` (owner, admin, manager separation; personal teams excluded); child routes call a `manage`/`owned`/`belongs`/`mine` helper (traced for booking types, providers, appointments, showcase items, relationships). Heuristic scan flagged 61 team routes; the ones inspected all enforce via helpers. `PersonaAccessMatrixTest` passes |
| File access | Attachments on a private `local` disk, served only through `AttachmentController` after `AttachmentService::canView` (per-attachable rules, own-unbound-only, evidence limited to owner/admin/moderator); `Content-Security-Policy: sandbox`, `nosniff`, ranges handled |
| Upload validation | `config/attachments.php`: type by content sniffing, extension must agree, SVG excluded, size caps, daily quota, decompression-bomb check (`max_image_pixels`) |
| SSRF | `SafeFetcher::vet`: http/https, ports 80/443 only, no userinfo, resolved IPs checked against private, reserved, ULA, link-local, 6to4, Teredo ranges, IPv4-mapped IPv6 judged as IPv4, DNS pinned with `CURLOPT_RESOLVE`, redirects re-vetted, https-to-http downgrade refused, 2 MB cap, per-user limit 10 imports a day |
| Output escaping | 58 `{!! !!}` usages reviewed; every user-text one passes through `e()` or `MailText::safe`; static markdown rendered from repo files; host agreement markdown uses `html_input => strip` |
| Email injection | `MailText::safe` used in 19 files, including the team invitation and journey emails (closes R72 E-05) |
| SQL | 92 raw-SQL sites sampled; user input is bound (`?` placeholders, `escape '!'` for LIKE, boolean-mode text built from letters and digits only) |
| Mass assignment | Writes use explicit field arrays (`GigBoard::post`, `SupportDesk::submit`); no `create($request->all())` pattern found by grep. Ten models have `$guarded = []` (listed under INF-SEC-013 dependencies) but none is fed raw request input in the paths read |
| Open redirects | All `redirect()->away` calls take URLs built from registry-trusted platform hosts (`EcosystemHandoff::endpointFor`, `safeRedirect`), Finance checkout URLs or registered logout URIs |
| CSRF | Global `VerifyCsrfToken`; exceptions are only `notifications/unsubscribe/*`, `journey/unsubscribe/*` and `csp-report`. Both unsubscribe routes require the `signed` middleware and are throttled; the GET shows a form, the POST acts |
| Signed machine endpoints | `Signature::valid`: digit-only timestamp, 300 s window, `hash_equals` on `sha256=HMAC(ts.body)`; fail closed when the secret is unset; separate throttle buckets (`knowledge-candidates`, `finance-callbacks`, `livekit-webhook`) |
| Mail-to-victim defences | Reset and verify links signed, reset email generic for unknown addresses (`GenericPasswordResetLinkResponse`) |
| Dependency hygiene | `composer audit`: "No security vulnerability advisories found"; `npm audit --omit=dev`: 0 vulnerabilities. CI gates (`tools/ci-composer-audit.sh` blocks unrated, medium and above, and fails if the audit did not run; `npm audit --audit-level=high`; PHPStan with baseline floor; Dependabot weekly) |
| Exposed files (live) | `/.env`, `/.git/HEAD`, `/storage/logs/laravel.log`, `/public/.env`, `/.env.backup` all 403; `composer.json`, `vendor/`, `artisan`, `phpinfo.php`, `telescope`, `horizon`, `_ignition/*`, `_boost/*` all 404; `/oauth/jwks` and discovery public by design |
| Disclosure | Live `/.well-known/security.txt` (RFC 9116, expires 2027-04-01) and `/security` policy; `ops:check` warns before expiry |
| Secrets in repo | `.env` is untracked; no secret literals found in tracked source by pattern scan; no private keys tracked (one public key, `tools/diagnostics-public-key.pem`); `release/*.tar.gz` is a 134-byte pointer, not an archive |
| Debug and error pages | Live 404 shows no stack or framework text; debug tooling routes not registered in production |
| Privacy by design in places | Support enquiry IP stored as salted hash; insight counters use hashed IP keys that expire daily; perf logs hold route and timings only; Sentry `send_default_pii` false; account deletion erases bookings, seminars, gigs, points account, Dot.Memory data, tokens and all owned teams inside a transaction, and tells other platforms |
| Ops alerting | `ops:check` (15 min) and `ops:alert` (10 min), scheduler heartbeat read by `/ready`, backups workflow, `failed_jobs` counted |

### New code requested: journey email engine and request timing

| Item | Result |
|---|---|
| Unsubscribe link | `URL::signedRoute('journey.unsubscribe', ['user' => id])` in `JourneyMailer::send`; routes GET (confirm page) and POST (acts) both `signed` and throttled. Link never expires and is bound to a numeric user id; acceptable for unsubscribe, and the POST only sets `journey_emails_off_at` |
| CSRF exception | `journey/unsubscribe/*` is exempt, which is required for RFC 8058 one-click POST from mail clients. The only protected action is unsubscribing, and the signature is the authority. Safe |
| List-Unsubscribe headers | `JourneyMail::headers` sends `List-Unsubscribe` and `List-Unsubscribe-Post: List-Unsubscribe=One-Click` for non-transactional sequences |
| Suppression | `EmailSuppression::covers` is checked inside `nextDue` for every sequence; written only by the console command `journey:suppress` (see INF-SEC-002) |
| Safe copy | Name and lines pass through `MailText::safe`; per-run cap 60; minimum gap 72 h; off by default (`JOURNEY_MAIL_ENABLED=false`); live setting NOT VERIFIED |
| Server-Timing | `RequestTiming::mayShow`: `hash_equals` against `PERF_KEY`, empty key never matches, `PERF_SERVER_TIMING` off by default; live responses carry no `Server-Timing` header; logs hold no person data |

## Findings

**Finding ID:** INF-SEC-001 | Category: Email authentication, infrastructure | Severity: P2 | Component: DNS for `infodot.co.za` (`_dmarc`, apex TXT, MX); `docs/programme/JOURNEY_MAIL_GO_LIVE.md` step 4
- Current condition: DMARC is `v=DMARC1; p=none;` with no `rua`. SPF ends `~all` and includes `+a +mx` and the hosting provider. One DKIM selector (`default`) exists. No MTA-STS or TLS-RPT TXT, no CAA, no DNSSEC DNSKEY. MX is the web host itself.
- Evidence: `dig +short TXT _dmarc.infodot.co.za` returned `"v=DMARC1; p=none;"`; apex TXT as above; `dig MX` returned `0 infodot.co.za.`; `dig CAA`, `dig DNSKEY`, `_mta-sts` returned nothing.
- Root cause: DNS owned by the hosting reseller; the go-live runbook asks for `rua=mailto:dmarc@infodot.co.za` first, and it has not been done.
- Business impact: anyone can send mail that claims to be from InfoDot's domain with no enforcement; reset, verify and journey emails are the phishing targets; a go-live without reports means complaints and spoofing are invisible. Prior item R72 E-01 stays open.
- Technical impact: spoofed mail passes to recipients that do not apply SPF softfail strictly; no visibility of alignment failures.
- Recommended correction: publish DMARC with `rua`, review for 2 to 4 weeks, move to `quarantine` then `reject`; SPF `-all` once all senders are enumerated; add CAA for Let's Encrypt; consider MTA-STS and TLS-RPT.
- Implementation approach: owner edits DNS at the reseller; create the `dmarc@` mailbox; parse reports (a free aggregator is enough).
- Dependencies: owner DNS access; mailbox.
- Acceptance criteria: `dig` shows `rua`, then `p=quarantine`, then `p=reject`; `-all`; CAA present; sample message passes SPF, DKIM and DMARC alignment in a mail-tester header.
- Verification method: `dig`, header inspection of `journey:mail-check --send-to`.
- Complexity: Low (owner time, 4 weeks elapsed).

**Finding ID:** INF-SEC-002 | Category: Email operations, POPIA | Severity: P2 | Component: `app/Services/Journey/JourneyMailer.php` (`nextDue`, `send`), `app/Models/EmailSuppression.php`, `app/Console/Commands/JourneyMailSuppress.php`
- Current condition: suppression rows are created only by an operator running `journey:suppress`; the runbook states "Bounces are not picked up automatically yet". Non-transactional sequences include win-back mail to existing, inactive users (`inactive`, `stalled`, `education`). The lawful basis (existing-customer exemption versus consent) and the opt-out wording at collection are not recorded anywhere in the repo.
- Evidence: `grep EmailSuppression` shows creation only in `JourneyMailSuppress.php`; `JOURNEY_MAIL_GO_LIVE.md` step 6; `config/journey_mail.php` sequences; `JourneyMailer::nextDue` sequence loop.
- Root cause: feature built behind a switch; feedback loop deferred.
- Business impact: hard bounces keep being retried (up to 3 attempts per step), harming sender reputation on a shared-host IP; a complaint is not honoured until a human acts; POPIA s69 compliance for electronic marketing is undocumented.
- Technical impact: shared IP reputation affects reset and verify email delivery too.
- Recommended correction: process bounces and complaints automatically (parse DSN or provider webhook) into `email_suppressions`; record the lawful basis and the unsubscribe text shown at sign-up; record unsubscribe time and source.
- Implementation approach: a scheduled command reading the mailbox for DSNs, or the SMTP provider's webhook with a signed route; extend `journey_emails_off_at` with a source column.
- Dependencies: INF-SEC-001; owner decision on s69 basis.
- Acceptance criteria: a test bounce lands in `email_suppressions` within 15 minutes and no further journey mail is sent to it; documented basis in `POPIA_READINESS.md`.
- Verification method: send to a known-bad address in staging; feature test on the command.
- Complexity: Medium.

**Finding ID:** INF-SEC-003 | Category: Security operations, logging | Severity: P2 | Component: `app/Providers/EventServiceProvider.php`, `AppServiceProvider.php` (`Login` listener), `config/logging.php`
- Current condition: the application records no server-side event for failed sign-ins, lockouts, failed two-factor challenges, password resets or password changes (users are emailed; nothing is stored for investigators). `user_login_days` and `user_devices` hold only the day and a hashed device label. No listener for `Illuminate\Auth\Events\Failed` or `Lockout` exists.
- Evidence: `grep -rn "Failed::class\|Lockout"` in `app` returned nothing; `Log::` calls with an auth, login or security prefix: none found. Admin and role changes are audited in `PlatformCatalogueEvent` (`PlatformAdministrators`, `Moderators`) which is good.
- Root cause: logging was built per feature, not for identity.
- Business impact: a credential-stuffing run or account takeover cannot be reconstructed or reported under POPIA s22 with evidence; no alert on a spike.
- Technical impact: detection relies on the user reading an email.
- Recommended correction: a security-events log (channel or table) for sign-in success and failure (hashed IP, user id when known), lockout, 2FA failure, password reset requested and completed, password changed, 2FA toggled, suspension, role grants; alert on thresholds through the existing `ops:alert`.
- Implementation approach: listeners for Laravel auth events plus Fortify events; table `security_events` with 90-day prune; counts added to `ops:check`.
- Dependencies: retention decision (INF-SEC-006).
- Acceptance criteria: ten failed sign-ins produce ten rows and an alert; no password, token or full IP stored.
- Verification method: feature test with the sqlite test database; review of the table columns.
- Complexity: Medium.

**Finding ID:** INF-SEC-004 | Category: POPIA, data subject rights | Severity: P2 | Component: routes `my-bookings.export`, `reputation.export`, `seminars.export`, `gigs.export`, `earn.export`
- Current condition: five partial exports exist. There is no export of the account itself (profile, questions, solutions, answers, comments, saved items, notice settings, devices, journey emails, consent records) in a portable form.
- Evidence: `route:list` export routes above; `config/jetstream.php` features have `accountDeletion` but no export feature.
- Root cause: exports were built per module.
- Business impact: an s23 access request cannot be served from the product; manual SQL by the owner is the only path.
- Technical impact: none in security terms; compliance exposure.
- Recommended correction: one "download my data" job that assembles all personal data held by InfoDot into a JSON or zip, password-confirmed, rate-limited, delivered to the signed-in session only.
- Implementation approach: extend the existing exporters behind one controller; list every table with `user_id`.
- Dependencies: INF-SEC-006 inventory.
- Acceptance criteria: export for a seeded user contains every table with their id (checked by a test that fails when a new `user_id` table is not registered).
- Verification method: test plus manual review.
- Complexity: Medium.

**Finding ID:** INF-SEC-005 | Category: Data protection, encryption at rest | Severity: P2 | Component: `app/Models/BusinessVerification.php:114-116`; user, enquiry, booking and attachment storage
- Current condition: only `registration_number`, `phone`, `address` on `BusinessVerification` carry the `encrypted` cast, plus Fortify's 2FA secret. User names and emails, support enquiries and messages, booking customer details, and uploaded evidence PDFs (private `local` disk) are plaintext. Backups are encrypted (BACKUPS.md).
- Evidence: `grep "'encrypted"` in `app/Models`; `Attachment::DISK = 'local'`; `config/filesystems.php`.
- Root cause: encryption chosen only for the most sensitive fields; searchable columns need blind indexes.
- Business impact: a database or host-file leak exposes identity documents and contact data in clear.
- Technical impact: a SQL injection or backup-mishandling event has full read value.
- Recommended correction: encrypt evidence files at rest (encrypted disk or per-file encryption) and enquiry message bodies; decide on contact columns with blind indexes.
- Implementation approach: encrypted-file wrapper in `AttachmentService`, `encrypted` casts on `SupportEnquiry::message` and booking free-text, key-rotation plan with `APP_KEY` backup.
- Dependencies: key custody (owner); the platform-wide `secrets:reencrypt` pattern in POPIA_READINESS.
- Acceptance criteria: a stored evidence file is unreadable without the key; a restore drill succeeds with the key.
- Verification method: inspect a stored file's bytes in staging; restore test.
- Complexity: Medium to High.

**Finding ID:** INF-SEC-006 | Category: Retention, POPIA | Severity: P3 | Component: `app/Actions/Jetstream/DeleteUser.php`; `database/migrations/2022_03_02_173743_create_questions_table.php`; scheduler in `app/Console/Kernel.php`
- Current condition: `DeleteUser` erases many things but questions, solutions and comments rely on rows left with a `user_id` that points to no user (the questions migration has no foreign key; the answers migration cascades). The policy text promises de-identification and removal of individual posts on request; no tool or runbook for the removal request was found. Scheduled prunes cover attachments, notices, UX signals, seminars, bookings, invitations, support and Sanctum tokens; nothing was found for `user_devices`, `user_login_days`, `journey_emails`, onboarding events or the `sessions.ip_address` column beyond session expiry.
- Evidence: migration files above; `Kernel.php` command list; `resources/markdown/policy.md` section 6.
- Root cause: no written retention schedule (POPIA_READINESS open decision 3).
- Business impact: policy and behaviour may diverge; text inside posts can still identify the person.
- Technical impact: orphan rows; no FK integrity.
- Recommended correction: write the schedule, add prunes, decide anonymise-or-delete for posts and build the removal path.
- Implementation approach: owner signs periods; add prune commands and an anonymise step in `DeleteUser`.
- Dependencies: owner decision.
- Acceptance criteria: after deletion a test shows no row referencing the user id outside the agreed list.
- Verification method: feature test over every table with `user_id`.
- Complexity: Medium.

**Finding ID:** INF-SEC-007 | Category: Abuse, email | Severity: P3 | Component: `config/journey_mail.php` sequence `verify` (`transactional => true`); `CreateNewUser`
- Current condition: registration does not prove address ownership, so a third party can register someone else's address; InfoDot then sends the standard verification mail plus two journey reminders (24 h, 72 h) without an unsubscribe link. Register is limited to 30 per 10 minutes per IP.
- Evidence: `JourneyMailer::send` sets `$unsubscribe = null` for transactional sequences; `ThrottleAccountForms::FORMS`.
- Root cause: reminders classed as transactional.
- Business impact: harassment mail from InfoDot's domain, complaint risk.
- Technical impact: reputation damage on the shared sending IP.
- Recommended correction: add a "this was not me" link that suppresses the address and deletes the unverified account; cap verification mail per address per day.
- Implementation approach: signed route that adds an `EmailSuppression` row and removes unverified users.
- Dependencies: INF-SEC-002.
- Acceptance criteria: link removes the account and stops all further mail.
- Verification method: feature test.
- Complexity: Low.

**Finding ID:** INF-SEC-008 | Category: Headers | Severity: P3 | Component: `app/Http/Middleware/SecurityHeaders.php`
- Current condition: `script-src` keeps `'unsafe-eval'` (documented Livewire/Alpine requirement), `style-src 'unsafe-inline'`, `connect-src 'self' wss: https:` and `form-action 'self' https:` allow any https origin. HSTS is 180 days, no `includeSubDomains`, no `preload`. No `Cross-Origin-Opener-Policy` or `Cross-Origin-Resource-Policy`.
- Evidence: live header dump 2026-12-05; middleware source. Open since R72 S-07.
- Root cause: stack requirement and pragmatic scoping.
- Business impact: if a script injection were found, exfiltration to any https host would not be blocked.
- Technical impact: reduced CSP depth; output escaping carries the load (verified strong).
- Recommended correction: restrict `connect-src` and `form-action` to `'self'` plus named hosts (Finance checkout, LiveKit); move to the Alpine CSP build when feasible; raise HSTS to one year once subdomains are confirmed https; add COOP `same-origin`.
- Implementation approach: allow-list from `config/ecosystem.php` and `config/seminars.php`.
- Dependencies: confirm every redirecting host; subdomain TLS status.
- Acceptance criteria: header shows named hosts only; `SecurityHeadersTest` updated; browser sweep shows no CSP console errors.
- Verification method: header fetch; existing Playwright signed-in sweep.
- Complexity: Medium.

**Finding ID:** INF-SEC-009 | Category: Service authentication | Severity: P3 | Component: `app/Support/Knowledge/Signature.php`; `app/Support/PlatformSecret.php`; `routes/api.php`
- Current condition: signature is `HMAC(timestamp.body)`; method, path and query are not covered and there is no nonce, so a captured signed request can be replayed for 300 seconds (a captured GET signature is valid for any GET on the same signing secret). Platform service secrets are static bearer values shared per platform; rotation support exists (`ECOSYSTEM_SECRET_<KEY>_NEXT`) but R-73 states the secrets themselves have not been rotated; their age is NOT VERIFIED.
- Evidence: source above; `docs/programme/enterprise/FINDINGS.md` B-14 Open; R73 round 3 note.
- Root cause: simple shared-secret design.
- Business impact: a leaked secret exposes company-platform lists and allows forged payment events if the Finance secret leaks.
- Technical impact: replay inside the window; event idempotency by `event_id` exists in the controllers read, but its enforcement in `PaymentConfirmations::apply` was not read, so NOT VERIFIED.
- Recommended correction: sign `METHOD\nPATH\nQUERY\nTS\nBODY`, add a nonce cache, rotate all platform secrets and the Finance, Brain and LiveKit secrets.
- Implementation approach: versioned signature header (v2) accepted alongside v1 during migration.
- Dependencies: all satellite repos.
- Acceptance criteria: replaying a captured request after first use returns 401; secrets rotated and dated in a register.
- Verification method: feature tests; rotation runbook execution.
- Complexity: Medium.

**Finding ID:** INF-SEC-010 | Category: Account enumeration | Severity: P3 | Component: `app/Actions/Fortify/CreateNewUser.php` (`unique:users`, `accountFromTheSameSignUp`)
- Current condition: forgot-password is generic (`GenericPasswordResetLinkResponse`), but registering with an existing address returns the validation message for taken email. Brute-force by address is limited to 30 per 10 minutes per IP.
- Evidence: source above. R72 S-04 half open.
- Business impact: low; membership of a business community can be probed.
- Recommended correction: accept registration generically and send "you already have an account" mail.
- Implementation approach: respond identically, mail the existing owner.
- Dependencies: UX wording.
- Acceptance criteria: identical status and body for new and existing addresses; timing within tolerance.
- Verification method: feature test.
- Complexity: Low to Medium.

**Finding ID:** INF-SEC-011 | Category: Sessions | Severity: P3 | Component: `config/session.php` (`'encrypt' => false`), `config/auth.php:117` (`password_timeout` 10800), no `setRememberDuration` in `app`
- Current condition: sessions live in the database unencrypted with a 120-minute idle life; the sessions table keeps `ip_address`; remember-me uses the framework default duration (long-lived) and is not disabled for privileged roles; the password-confirm window for changing 2FA and recovery codes is three hours.
- Evidence: files above; `grep remember` found only the login checkbox.
- Business impact: a stolen remember cookie bypasses 2FA on the next session; administrators are not exempt.
- Recommended correction: encrypt sessions, shorten the remember duration, ignore the remember cookie for users with a privileged role, set confirm timeout to 15 to 30 minutes.
- Implementation approach: `config` changes plus a check in `EnsurePlatformAdmin`/`EnsureModerator` for `viaRemember()`.
- Dependencies: none.
- Acceptance criteria: test that a privileged user authenticated via remember is asked to sign in again.
- Verification method: feature test.
- Complexity: Low.

**Finding ID:** INF-SEC-012 | Category: Authorisation, privileged actions | Severity: P3 | Component: `GigModerationController::moderator()`, `CopyAndChallengeController::reviewQueue`, `PackReview::canReview`, routes `moderation.gigs*`, `earn.models.*`
- Current condition: these routes sit outside the `moderator` middleware and check `isModerator()` inside the controller (which includes 2FA, so the protection is real, but it returns 404 rather than the 2FA prompt, and the pattern is easy to omit in a future route). The gig dispute decision shares held money on one moderator's decision with no second approver. Admin actions that change prices and grant free access need 2FA enrolment but no recent re-authentication. Gigs are off live (`/gigs` 404).
- Evidence: route list; controller source.
- Business impact: single-person fraud or error on held money once gigs open.
- Recommended correction: apply `moderator` middleware to every `moderation/*` route; add four-eyes for disputes above a threshold; require fresh password confirmation for admin commercial changes.
- Dependencies: gig launch decision.
- Acceptance criteria: a route-list test fails if a `moderation/*` route lacks `moderator` or `platform.admin`.
- Verification method: PHPUnit route-list assertion.
- Complexity: Low to Medium.

**Finding ID:** INF-SEC-013 | Category: Availability, uploads | Severity: P3 | Component: `POST livewire/update`, `POST livewire/upload-file`, `config/livewire.php` (`temporary_file_upload`)
- Current condition: `route:list` shows `livewire/update` with no throttle; upload middleware is `throttle:60,1` and `ExplainFailedUpload`, default rules (any file up to 12 MB), `preview_mimes` includes `svg`. Upload URLs are signed; whether a guest can obtain one from any public component is NOT VERIFIED (needs a check of public Livewire components for the file-upload trait). Per-action limits exist in comments, answers, search, confirmations and reports; verification and improvement proposals have none that was found.
- Evidence: route list; `grep RateLimiter app/Livewire`.
- Business impact: a signed-in user can generate load or disk use at modest volume.
- Recommended correction: add a route-level throttle on `livewire/update`, restrict upload rules and mimes, drop `svg` from previews.
- Dependencies: Livewire update behaviour.
- Acceptance criteria: 429 on bursts; uploads over rules refused.
- Verification method: feature tests; manual.
- Complexity: Low.
- Dependency note for mass assignment: models with `$guarded = []`: `PlatformCatalogue`, `ReferralEvent`, `Gig`, `SupportEvent`, `DemoRecord`, `EmailSuppression`, `PlatformBundleItem`, `EarnerProfile`, `GigEvent`, `SupportEnquiry`; the wide `$fillable` item A-13 is still open.

**Finding ID:** INF-SEC-014 | Category: Supply chain, delivery | Severity: P3 | Component: `.github/workflows/*.yml`, `deploy.yml`
- Current condition: third-party actions are referenced by version tag (none by commit SHA); `deploy.yml` has no `environment:` key so no approval gate is visible in the repo; no gitleaks, CodeQL or similar job exists in the workflows. Deployment is manual (`workflow_dispatch`), gated on CI, takes a backup, runs smoke checks.
- Evidence: `grep environment:` empty; `grep -c "@[0-9a-f]{40}"` zero; workflow file list. GitHub-side settings (branch protection, secret scanning, environments) are NOT VERIFIED; need repository settings access.
- Recommended correction: pin actions by SHA through Dependabot, add the `production` environment with a reviewer, add secret scanning push protection and a SAST job.
- Complexity: Low. Acceptance: workflow lint shows pinned SHAs; deploy waits for approval.

**Finding ID:** INF-SEC-015 | Category: Uploads, redirects | Severity: P3 | Component: `AttachmentService::upload`; `SeminarsController::join`; `MeetingLinkCheck`
- Current condition: no antivirus scan on any upload (PDF, mp4, images); a seminar host's meeting link is followed by a 302 for registered attendees after a DNS-safety check only (R72 B-12 open).
- Recommended correction: scan on upload (ClamAV or provider), show an interstitial naming the destination host before leaving, keep the report path.
- Dependencies: host capability for ClamAV. Complexity: Medium. Acceptance: EICAR file rejected; interstitial shown. Verification: test upload, feature test.

**Finding ID:** INF-SEC-016 | Category: Instrumentation | Severity: P3 | Component: `RequestTiming::mayShow`, `config/perf.php`
- Current condition: when `PERF_KEY` is set, any request with the right `X-Perf-Key` gets timing data. The comparison is constant-time but guesses are not throttled (the middleware runs before the throttle layer). Live: no header returned, so the key is unset or not presented. Whether it is set on the host is NOT VERIFIED (needs the host `.env` key name check, not its value).
- Recommended correction: require a long random key (32+ bytes) and keep it unset outside measurement windows; or throttle by IP. Complexity: Low.
- Acceptance: documented minimum length; test that an empty or short key is refused.

**Finding ID:** INF-SEC-017 | Category: OIDC, host trust | Severity: P3 | Component: `config/openid.php` (`'issuedBy' => 'laravel'`), `app/Http/Kernel.php` (TrustHosts commented out)
- Current condition: the library derives `iss` from the incoming request while discovery publishes `url('/')`. A relying party calling the www host or an alias gets a different `iss`. `TrustHosts` is disabled; `CanonicalUrl` covers generated links.
- Recommended correction: set `issuedBy` to the fixed canonical issuer and enable `TrustHosts` for the two own hosts. Complexity: Low. Acceptance: `iss` equals discovery issuer from either host; foreign Host gets 400.

**Finding ID:** INF-SEC-018 | Category: Exposure hygiene | Severity: P3 | Component: `public/.htaccess`; live `/livewire/livewire.min.js.map`
- Current condition: the repository's `.htaccess` does not deny dotfiles; the live 403 on `.env`, `.git` and `storage/logs` comes from host configuration that is not in the repo (and docroot arrangement documented separately). The Livewire source map returns 200, and `server: LiteSpeed` is disclosed.
- Recommended correction: keep a repo copy of the host deny rules in the deploy checks (extend the smoke test to assert 403/404 for `.env`, `.git/HEAD`, logs); drop the source map. Complexity: Low.

## Could not verify

| Item | Evidence needed |
|---|---|
| Live state of `JOURNEY_MAIL_ENABLED`, `PERF_KEY`, `PERF_SERVER_TIMING`, `SESSION_*`, `LOG_LEVEL`, `SENTRY_*`, `OPS_ALERT_ADDRESS` | Names-only check of the host `.env` (no values) |
| Whether live mail delivery and SPF/DKIM pass | Header of a test message from `journey:mail-check --send-to` |
| GitHub settings: branch protection, required reviews, secret scanning, `production` environment | Repository settings export |
| Host web-server rules (dotfile deny, directory listing, PHP version, `open_basedir`) | Host configuration read or an owner-run `php -v` and rule listing |
| Guest reachability of `livewire/upload-file` | Review of public Livewire components using `WithFileUploads` or an authorised guest test |
| Idempotency of `PaymentConfirmations::apply` and `LicenceBatchEvents::apply` on replayed `event_id` | Read those services and the unique index |
| E-08 (digest shows a private question title to a former member), A-13 wide `$fillable` on Seminar, SeminarRegistration, Team, Questions | Read `NoticeDigests` and the four models; trace request inputs |
| Real-user isolation across seven personas on live data | Seeded staging run (R73-V1 is in-process only) |
| Backup restore of the MySQL database (enterprise C-10) | `runbooks/mysql-restore-drill.md` executed and timed |
| Information Officer registration, s72 transfer analysis, PAIA manual | Owner documents |
| Penetration testing (authenticated), dependency licence and provenance of `jeremy379/laravel-openid-connect` | External test; package review |
| TOTP code reuse prevention in the pinned Fortify (v1.37.2) | Read `TwoFactorAuthenticationProvider` in `vendor` or a test |
| Whether `Questions::scopes` and Livewire `recommendedSolutions` apply visibility scope on private solutions (the code comment says yes) | A test with a private solution id posted in `recommendationsPayload` |

## Prior findings status

Re-verified against today's code unless marked otherwise.

| Prior ID | Prior claim | Status today |
|---|---|---|
| R72 S-01 | 47 unrated advisories pass CI | Closed: `composer audit` and `npm audit` report none; gate blocks unrated (`tools/ci-composer-audit.sh`) |
| R72 S-02 | Admins and moderators need only a password | Closed: `EnsurePlatformAdmin`, `EnsureModerator`, `isModerator()`/`isPlatformAdmin()` require confirmed 2FA. See INF-SEC-012 for consistency |
| R72 S-03 | 8-character passwords | Closed: 12 characters plus breach check |
| R72 S-04 | Account enumeration | Partly open: reset generic, registration still reveals (INF-SEC-010) |
| R72 S-05 | No throttle on confirm-password and password change | Closed: `ThrottledConfirmPassword`, `UpdateUserPassword` |
| R72 S-06 | No new-device mail | Closed: `SignInDevices`, `Login` listener |
| R72 S-07 | CSP and HSTS breadth | Open (INF-SEC-008) |
| R72 S-08 | Launch-code redeem not atomic | Closed (delete-count gate) |
| R72 S-09 / enterprise A-13 | Wide `$fillable` | Open, not re-traced (INF-SEC-013, Could not verify) |
| R72 S-09 / enterprise B-12 | Meeting-link redirect | Open (INF-SEC-015) |
| R72 S-09 / enterprise B-14 | HMAC scope | Open (INF-SEC-009) |
| R72 S-09 / enterprise B-01 | Committed Pusher credentials | Source clean today; whether the old Pusher credentials were revoked: NOT VERIFIED (owner) |
| R72 F-02 | Insight counter inflation | Closed: per-session plus hashed-IP daily key in `BusinessInsights::bump` |
| R72 F-03 | Cashier webhook | Closed: `Cashier::ignoreRoutes`; no stripe route in the route list |
| R72 E-05 | Markdown injection in mail | Closed: `MailText::safe` in 19 files (spot-checked invitation) |
| R72 E-07 | Email change without password | Closed |
| R72 E-08 | Digest leaks private title | NOT VERIFIED |
| R72 E-01 | DMARC/SPF tightening | Open (INF-SEC-001) |
| R72 O-15 | GitHub production environment | Open in repo (INF-SEC-014); GitHub side NOT VERIFIED |
| R73 S1 | Members-only business page open to unconfirmed users | Not re-traced line by line; `PersonaAccessMatrixTest` passes |
| R73 S2 | Company delete without password | Not re-traced; `DeleteTeamForm` registered as password-asking component |
| R73 S3 | Invitation accepted by wrong account | Not re-traced; invitation POST is signed |
| R73 owner decisions 1-4 | Admin-on-admin, gig roles, GET invites, platform secret scope | Built per round 3; secrets not rotated (INF-SEC-009) |
| Enterprise A-01/B-02, A-08/B-05 | SSO audience and login CSRF | Closed: `/auth/ecosystem` is an inert redirect |
| Enterprise A-10/B-04 | `/api/user` leaked 2FA data | Closed: `$hidden` lists the 2FA fields |
| Enterprise B-03, B-06, B-07, B-09, B-13, B-16 | Host header, form limits, headers, throttle buckets, `.env.example` | Verified closed (`CanonicalUrl`, `ThrottleAccountForms`, limiters, `.env.example` has `APP_DEBUG=false`) except trusted-proxy setup, which is owner and unneeded while the site is served directly |
| Enterprise B-11 | Link-checker SSRF | Closed in code (`SafeFetcher`; `MeetingLinkCheck` not re-read) |
| Enterprise C-10 | MySQL restore never rehearsed | Open (owner) |

## Security remediation register

| Order | ID | Action | Owner | Effort | Blocks |
|---|---|---|---|---|---|
| 1 | INF-SEC-001 | Publish DMARC `rua`, then quarantine; SPF `-all`; CAA | Owner (DNS) | 1 hour plus 4 weeks | Journey go-live step 4 |
| 2 | INF-SEC-002 | Automate bounce and complaint suppression; record s69 basis | Engineering + owner | 2 days | Journey go-live |
| 3 | INF-SEC-003 | Security events table, auth listeners, alert thresholds | Engineering | 2 days | Incident evidence |
| 4 | INF-SEC-007 | "Not me" link for unverified addresses | Engineering | 0.5 day | None |
| 5 | INF-SEC-012 | Route-list test for `moderation/*`; fresh password step-up on admin commercial changes | Engineering | 1 day | Gigs launch |
| 6 | INF-SEC-011 | Encrypt sessions, privileged users ignore remember-me, 30-minute confirm window | Engineering | 0.5 day | None |
| 7 | INF-SEC-009 | Signature v2 with method, path and nonce; rotate all shared secrets | Engineering + owner | 3 days | All satellites |
| 8 | INF-SEC-004, 006 | Account export; retention schedule and prunes; post anonymisation or removal path | Engineering + owner | 5 days | POPIA readiness |
| 9 | INF-SEC-005 | Encrypt evidence files and enquiry text | Engineering | 3 days | Key custody |
| 10 | INF-SEC-008 | Tighten `connect-src` and `form-action`; COOP; HSTS one year | Engineering | 1 day | Subdomain TLS audit |
| 11 | INF-SEC-014 | Pin actions to SHA, `production` environment, secret scanning and SAST | Owner (settings) + engineering | 0.5 day | None |
| 12 | INF-SEC-013, 016, 017, 018, 010, 015 | Livewire throttle, upload rules; perf key policy; fixed issuer and `TrustHosts`; smoke test for dotfiles; generic registration; upload scan and exit interstitial | Engineering | 4 days | None |

## Scores (0 to 10)

### Cybersecurity: 7.5
- Reasoning: no critical or high issue found by code reading; controls are layered and tested; supply chain scan is clean; SSRF, XSS, CSRF, upload and OIDC paths are well built. Held back by the missing audit trail, loose email authentication, a CSP that still allows `unsafe-eval` and any-https egress, unrotated shared secrets, and no authenticated external penetration test.
- Evidence: Verified strong controls table; composer and npm audits; live header and file probes.
- Missing evidence: authenticated pen test, live `.env` names, GitHub settings, host web-server rules, restore drill.
- For 9 to 10: INF-SEC-001, 003, 008, 009, 014 closed; an independent pen test with no High findings; security-event alerting proven by a drill; secret rotation register; deploy approval gate; tabletop incident exercise recorded (policy shows "not yet run").

### Identity and access management: 7.5
- Reasoning: strong password policy, layered throttles, enforced 2FA for privileged roles, correct provider restrictions, per-business role model with owner-only dangerous actions, single-use handoff. Held back by optional 2FA for all other users including company owners, remember-me bypass for privileged users, no step-up on admin commercial changes, registration enumeration, and no sign-in audit.
- Evidence: `FortifyServiceProvider`, `EnsurePlatformAdmin`, `TeamPolicy`, `routes/oauth.php`, `PersonaAccessMatrixTest`.
- Missing evidence: seven-persona run against a seeded staging copy; access review of existing moderator and admin lists on the host (`moderator:list`, `platform-admin` output); TOTP reuse test.
- For 9 to 10: INF-SEC-003, 010, 011, 012 closed; 2FA required or strongly prompted for company owners; quarterly access review recorded; live persona run recorded; passkeys or phishing-resistant factor for administrators.

### Data protection and privacy: 6.5
- Reasoning: good design instincts (hashed IPs, no PII in perf logs, escaping, private disk, deletion cascade with outside-system notices, a policy and Information Officer mailbox, encrypted backups) but encryption at rest is thin, no account-level export, no scheduled retention for several tables, post-deletion behaviour and policy text diverge on what is kept, and marketing email basis and feedback loop are not documented. Responsible-party registration and the incident rehearsal are owner items still open.
- Evidence: INF-SEC-002, 004, 005, 006; `POPIA_READINESS.md`; `INCIDENT_RESPONSE.md` ("not yet run").
- Missing evidence: signed retention schedule, Information Officer registration, s72 transfer analysis, regenerated POPIA inventory for InfoDot, restore drill.
- For 9 to 10: account export, retention schedule with automated prunes, encryption of evidence and enquiry data, documented lawful basis for each email stream, deletion test proving no residual identifiers, registered Information Officer, tabletop breach drill, restore drill with timings.
