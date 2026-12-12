# InfoDot refactoring, Phase 5 log

Phase 5 follows the plan in `PHASE_4_CLOSE_OUT.md`, section F, approved by the owner on 2026-12-12: read the 222 Medium-risk files nobody has read yet, folder by folder, then the Low-risk ones. The rules are the same as in Phases 2 to 4: tests first, behaviour unchanged, one PR per step. Most files are expected to end as "Reviewed - no change required".

Planned steps for the Medium-risk files: 5a middleware (25), 5b controllers (38), 5c Points and Licensing (27), 5d console commands with the Jetstream and Fortify actions (27), 5e models, mails and policies (38), 5f the remaining services and small classes (about 67).

## 5a: middleware

All 25 Medium-risk files in `app/Http/Middleware`. Every request passes through them and most guard something, so each was read in full. They are in good shape: short, nearly all with a description, and 18 of them already fully covered.

**New tests:** `Http/MiddlewarePinTest` (26, by an agent from a brief, run against the unchanged code and committed on their own):
- `RecordUxSignals` (was 70%): the exact count recorded for each kind of outcome (not found, refused, rate limited, server error, validation, a form sent, a page viewed), what is recorded for nothing, and that a failure while recording is reported and never breaks the page.
- `EnforcePlatformEntitlement`: the warning for a platform whose name is in neither the access rules nor the registry, which still lets the request through; no client, an unknown client and a signed-out visitor pass through.
- `Authenticate`: a JSON request gets a 401; a page goes to sign-in; a platform's "create account" goes to registration; the platform's sign-in flow is kept in the address on `/oauth/authorize` only.
- The five framework middleware: the exact CSRF exceptions (the two one-click unsubscribe addresses and `csp-report`, nothing else), passwords never trimmed, no proxy trusted, no cookie left unencrypted, no address open during maintenance.

**Changes:** a class description on the seven files that had none (`VerifyCsrfToken`, `TrimStrings`, `TrustProxies`, `EncryptCookies`, `PreventRequestsDuringMaintenance`, `RedirectIfAuthenticated`, `Authenticate`). No code changed.

**No change, with reasons:** `RecordUxSignals` gives one outcome per status, read top to bottom; `EnforcePlatformEntitlement`'s order of checks is the rule; the other sixteen are short, described and fully covered.

**Found, not fixed:**
- `TrustProxies` trusts no proxy, so the address used for rate limits and logs is whatever connected directly. That is right while the site is served straight by its own web server. If a proxy or CDN is ever put in front, every visitor would share the proxy's address in the sign-in limits until the proxy is trusted. For the owner to keep in mind; nothing to change today.
- `RecordUxSignals` counts a page view that answers 422 as a failed form, because the 422 check comes before the read check.
- `RecordUxSignals` records nothing for 401, 410 and 419, so an expired session on a form (419) leaves no sign of friction.
- `RecordUxSignals`'s slow-request count depends on `LARAVEL_START`, which only the web and console entry points define, so it cannot be tested and is silent anywhere else.

**Checks:** full suite 4,912 passed; PHPStan clean, baseline 58 of 58; Pint clean.

**Medium "Not reviewed" after 5a:** 197 files, down from 222.
