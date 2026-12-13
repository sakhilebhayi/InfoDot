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

## 5b: controllers

All 38 Medium-risk controllers nobody had read. All of them have a description, and most were already well covered. Six were changed. The Connect, sign-in and sign-out controllers were read closely and left whole where the order of checks is the rule.

**New tests** (106, committed before any change and run against the unchanged code):
- `Attachments/AttachmentStreamPinTest` (11, written in this session): every form of `Range` header (a part, the last bytes, open-ended, an end past the file, unsatisfiable, malformed), the headers on each answer, and which answers carry the sandboxing policy.
- `Controllers/*PinTest` (95, by an agent from a brief) for the five least-covered controllers: `BusinessCollectionController` (18, was 77%), `BusinessRelationshipController` (17, was 71%), `Onboarding/RecommendationsController` (13, was 71%), `Gigs/GigsController` (36, was 84%), `Gigs/GigModerationController` (11, was 75%). Every refusal, message word for word, and effect on the database.

**Changes (behaviour unchanged):**

| File | Change | Highest score | Longest method |
|---|---|---|---|
| `AttachmentController` | `stream()` reads the range with `byteRange()` and builds the headers with `headers()` | 17 → 9 | 66 → 37 |
| `Api/Connect/PersonContextController` | each company entry built by `company()`, the same keys in the same order | 15 → 11 | 70 → 54 |
| `Admin/Platforms/InfrastructureController` | the delivery counts into `outbox()`, the registry state into `registryState()` | 19 → 14 | 60 → 48 |
| `BusinessProfileController` | the profile save rules into `profileRules()` | 13 → 13 | 68 → 60 |
| `Api/Connect/TokenController`, `Api/Connect/ActiveCompanyController` | the "signed in to the calling platform recently" check was written in both; it is now `SsoPlatformSession::signedInRecently()` | unchanged | unchanged |

**No change, with reasons:**
- `PlatformLaunchController`, `Oidc/EndSessionController`, `Api/Connect/TokenController`'s main method, `ActiveCompanyController`, `ProcessStartController`: each is a list of checks whose order is the security rule, already short per check and fully covered.
- `CspReportController`: short, and it reads untrusted input defensively on purpose.
- The other 26: described, readable and covered.

**Found, not fixed:**
- Four messages people see contain a long dash, against the writing rule: the category limit on the business listing ("Choose up to ... categories — the ones ..."), the verification evidence message, and the reviewer messages on the verification and identity desks.
- `GigsController`: validation runs before the board and visibility checks in apply, deliver, changes, dispute, reply, rate, report and block, so with the board closed, or on a gig the person cannot see, bad input gets validation errors instead of the promised "not found". That reveals the gig exists. The same order as the review queues found in 4c.
- `GigsController::block`: for someone who does not manage the gig, the result of the action is thrown away and "Blocked" is always shown. Nothing refuses there today, so it is safe now but fragile.
- `BusinessRelationshipController::end` does not check the link's status: a pending, declined or already ended link is "ended" again, and who decided it and when are overwritten.
- `RecommendationsController::activate`: the 403 check can never fire, because the page already requires an owner or administrator (a plain member gets 404 first). The `platform_activated` event is recorded once per person and company, however many platforms are switched on, then or later.
- Some refusals are a bare error page instead of a message on the page: the collection limits (20 collections, 200 businesses) and "You have switched company since this page was opened".
- Money is written two ways: "R1 500.00" in the gig moderation limit, "R50" and "R20 000" in the posting messages.

**Checks:**
- full suite: 5,018 passed;
- PHPStan: clean, baseline 58 of 58;
- Pint: clean.

**Medium "Not reviewed" after 5b:** 159 files, down from 197.

## 5c: Points and Licensing

The 27 Medium-risk services in `app/Services/Points` (14) and `app/Services/Licensing` (13): Dot Points delivery and redemption, and company licences, seats, reminders and the Finance checkout. Money is involved, so every file was read in full. All 27 have a description; three were changed.

**New tests** (88 with their data sets, by an agent from a brief, run against the unchanged code and committed on their own):
- `PointsLicensing/RedemptionRecordPinTest` (8, was 71%): the statuses and their labels, and every malformed row the points service could send, skipped.
- `PointsLicensing/RedemptionRefusedExceptionPinTest` (18 with data sets, was 88%): every refusal's sentence word for word, the points numbers, and how the wait is read from the body or the header.
- `PointsLicensing/FinanceCheckoutPinTest` (18, was 88%): when payments count as connected, the exact body and signature of each call, every failure's sentence and log line, and every unusable checkout address refused.
- `PointsLicensing/LicenceBannerPinTest` (16, was 80%): who sees a banner, each banner's wording, which wins, and the 30-day window to the second.
- `PointsLicensing/LicenceRemindersPinTest` (28, was 89%): which reminder each company gets on which day, the wording, the record that stops a second send, and what happens when a send fails or is held back before live.

**Changes (behaviour unchanged):**

| File | Change | Highest score | Longest method |
|---|---|---|---|
| `Points/RewardOutbox` | `flush()` claims each row with `claim()` and records the ledger's answer with `settle()` | 11 → 8 | 54 → 39 |
| `Licensing/LicenceLifecycle` | `sweep()` is its four passes, in the same order: `closeUnpaid()`, `closePaidPeriods()`, `endGrace()`, `addTeamsToRebalance()` | 11 → 11 | 66 → 53 (`rebalance()`, one locked transaction, kept whole) |
| `Licensing/LicenceReminders` | who a reminder goes to is `recipients()` | 14 → 9 | 62 → 48 |

**No change:** the other 24 are described, readable and covered: small value objects and refusals, and services whose longest method is one transaction or one ordered list.

**Found, not fixed:**
- A licence reminder whose only recipient has no email address is recorded as sent, and the run counts it, though no email went anywhere.
- When one recipient's email fails and another's succeeds, the reminder counts as sent, so the person whose email failed never gets it. The code says this is deliberate (R-72 E-12).
- "renew with 1 licences instead": the scheduled-reduction line has no singular.
- The licence banner and the reminders write dates in UTC, not South African time, so a grace ending late in the evening shows the day before.
- The change and cancel calls to Finance reuse the checkout sentences "Nothing has been charged" and "could not start this just now", though they change or stop something.
- A points refusal with a wait of 0 in its body ignores a valid `Retry-After` header and says "Try again later.".
- For "not enough points", if only one of the two numbers comes back, the message shows neither.

**Checks:**
- full suite: 5,106 passed;
- PHPStan: clean, baseline 58 of 58;
- Pint: clean.

**Medium "Not reviewed" after 5c:** 132 files, down from 159.

## 5d: console commands, Jetstream and Fortify actions

The 12 Medium-risk console commands and the 15 Jetstream and Fortify actions: sign-up, passwords, and creating, joining and leaving companies. All 27 were read. Ten actions had no description and now have one; one command was changed.

**New tests** (71, by an agent from a brief, run against the unchanged code and committed on their own):
- `CommandsActions/JourneyMailCheckPinTest` (13, was 84%): the check table, every host warning word for word, the sample email and its failures, and the exit codes.
- `CommandsActions/LicenceReportPinTest` (13, was 80%): every column and JSON key, each reason a company needs attention, and the filters.
- `CommandsActions/ModeratorListPinTest` (4, was 71%) and `CommandsActions/PruneAttachmentsPinTest` (5, was 78%): what is listed, what is removed and what is kept.
- `CommandsActions/InviteTeamMemberPinTest` (23, was 87%) and `CommandsActions/JoinByInviteLinkPinTest` (13, was 88%): every refusal, the seat limit, the email that could not be sent, resending, and joining by link.

**Changes:**
- Class descriptions on `PasswordValidationRules`, `UpdateUserPassword`, `ResetUserPassword`, `CreateNewUser`, `InviteTeamMember`, `RemoveTeamMember`, `DeleteTeam`, `AddTeamMember`, `UpdateTeamName` and `CreateTeam`.
- `Console/Commands/JourneyMailCheck`: the host checks are `problems()` and the sample email is `sendSample()`, in the same order. Highest score 17 → 8, longest method 58 → 31.

**No change:** `CreateTeam` (56 lines) is one locked transaction followed by its onboarding records; the other actions follow Jetstream's contracts and are covered. The other commands are short and covered.

**Found, not fixed:**
- `licence:report` says it writes nothing, but it creates a missing licence row for any company that has none.
- Joining by link announces "adding a member" before the link is checked again, so a dead link or a full company still raises the event.
- "Already in the company" is checked with exact capitals, so inviting a member's address written differently creates an invitation; the in-app notice lookup ignores capitals.
- When an invitation email cannot be sent, the invitation is removed but the onboarding step "invited someone" stays.
- The validation wording is mixed: "The email must be a valid email address." next to "The email field is required.".
- The journey mail check accepts placeholder senders such as `example.org`, and counts people due even while journey emails are switched off.

**Checks:**
- full suite: 5,177 passed;
- PHPStan: clean, baseline 58 of 58;
- Pint: clean.

**Medium "Not reviewed" after 5d:** 105 files, down from 132.

## 5e: models, mails, policies, providers, listeners and jobs

The 47 Medium-risk models, mails, policies, service providers, listeners, the notice email job and the identity entity. All were read. They are small and nearly all covered; four had no description and now have one. No code changed.

**New tests** (47, by an agent from a brief, run against the unchanged code and committed on their own):
- `Phase5e/SmallModelsPinTest` (13): five models at 75% (`EarnerProfile`, `SupportMessage`, `BusinessFeature`, `AccountSuspensionEvent`, `ContentChange`): tables, casts, relations, scopes, and that the two trails refuse to be changed or deleted.
- `Phase5e/AccountMailsPinTest` (13): the account-closed email (was 78%) and the security notice (was 90%) for every kind, word for word.
- `Phase5e/TeamPolicyPinTest` (13): every company ability for the owner, administrator, manager, member, the old editor role, an outsider and a personal workspace.
- `Phase5e/RecordPlatformSessionPinTest` (8, was 80%): how a platform sign-in is recorded, and what records nothing.

**Changes:** class descriptions on `AuthServiceProvider`, `JetstreamServiceProvider`, `User` and `TeamPolicy`.

**No change:** `SendNoticeEmail` (complexity 16) is a list of guards, each one line, in the order they must run. `Team`, `User` and `UserNotice` are long but made of short methods.

**Found, not fixed:**
- The account-closed email shows the person's name without the clean-up it was meant to get: the class cleans it, but Laravel lets the public `$name` property overwrite the cleaned value. Blade still escapes it, so nothing runs; Markdown characters are just not stripped.
- An unknown security notice kind is sent with the "Two-factor sign-in was turned off" subject and text.
- Some security notices read awkwardly because the date is added at the end: "...and the old ones stopped working on 12 December 2026."
- Both emails say "Manage your notifications", though the security notice cannot be switched off and the account-closed email is the last one sent.
- A platform sign-in is recorded for a person id with no account and for a switched-off platform.
- A gig earner with no terms version counts as having accepted the terms when no version is configured.

**Checks:**
- full suite: 5,224 passed;
- PHPStan: clean, baseline 58 of 58;
- Pint: clean.

**Medium "Not reviewed" after 5e:** 58 files, down from 105.

## 5f: the remaining services and small classes

The last 58 Medium-risk files: services across processes, knowledge, booking, seminars, trust, enquiries, onboarding, operations and privacy, plus Livewire components and support classes. All were read. One component had no description and now has one; three long methods were split. **Every Medium-risk file has now been read.**

**New tests** (178, by two agents from a brief, run against the unchanged code and committed on their own):
- Six files below 76% coverage: `UpdateProfileInformationForm` (7), `PlatformCategories` (7), `Money` (5), `OnboardingEvents` (7), `ProfilePhoto` (13) and `SupportMailer` (19).
- Two more below 76%: `ProcessFormStarts` (24) and `MentionService` (22).
- The three files to be split, every branch: `StepNotices` (25), `OpsCheck` (22, every check and its wording) and `EntitlementOutbox` (27, every answer a platform can give and what is stored).

**Changes (behaviour unchanged):**

| File | Change | Highest score | Longest method |
|---|---|---|---|
| `Platforms/EntitlementOutbox` | `flush()` uses `claim()`, `send()` and `settle()`, as the points outbox does since 5c | 14 → 9 | 71 → 44 |
| `Processes/StepNotices` | `flush()` uses `claim()`, `stillWanted()`, `send()` and `settle()` | 18 → 10 | 79 → 53 |
| `Ops/OpsCheck` | `run()` is six named groups of checks, merged in the same order: outboxes, overdue queues, sign-in setup, commercial records, queued jobs, host | 16 → 5 | 74 → 31 |

Also a class description on `Livewire/Associates`.

**No change:** the other 54 are described, readable and covered. Several long ones (`Booking/Availability`, `Knowledge/ModerationService`, `Enquiries/EnquiryService`, `Trust/BusinessTrustService`) are long because they do many things, each in a short method.

**Found, not fixed:**
- `ops:check` prints three long check names with the count joined on (`ok      paid_entitlement_without_confirmation0`).
- `ProcessFormStarts`: the form list offers ids taken from each form's uuid, but linking refuses any id that is not digits, so if Dot.Forms ever sends real uuids no form can be linked. A missing Dot.Forms address says "Choose it again from the list", which is misleading.
- Process reminders to Dot.Notify are sent even when the secret is empty (signed with an empty key); a step due today gets neither a "due soon" nor an "overdue" reminder; 409 and 425 are refused for good here but retried by the entitlement outbox.
- `MentionService`: an unknown mention type throws part-way through, after earlier mentions in the same item were stored and told; the hourly limit counts calls that store nothing; a business mention tells the owner and at most four administrators.
- `SupportMailer`: when both emails fail only one reason is kept; an enquiry with no mailbox ("unrouted") is never picked up again by the retry command if a mailbox is set later.
- `Money`: an empty currency gives " 1.00" with a leading space, and currency codes are matched with exact capitals.
- `PlatformCategories::primary()` returns nothing for a collection.
- The entitlement outbox's slow retry for a refused signature becomes six hours from the sixth attempt, and a missing secret is never logged.

**Checks:**
- full suite: 5,402 passed;
- PHPStan: clean, baseline 58 of 58;
- Pint: clean.

**Medium "Not reviewed" after 5f:** 0, down from 58. All 322 Medium-risk files have been read; one, `TrustHosts`, stays "Improvement identified" because it is not approved to change.

## The Low-risk half: plan

839 files were not yet read after 5f: 820 Low-risk and 19 not rated. None is below 80% coverage, so tests are written first only for a method that is split. Five steps, by folder:

- 5g: HTTP and console (130): controllers, requests, responses, the kernel and commands.
- 5h: services, support classes and rules (143).
- 5i: models, mails, Livewire, events, listeners and the rest of `app/` (143).
- 5j: Blade views (392), read for wording and logic in templates; no visual change.
- 5k: scripts, stylesheets and route files (31).

## 5g: HTTP and console

All 130 read: 80 Low-risk controllers and 5 not rated, 39 commands, the HTTP kernel, requests and responses. Twelve had no description and now have one; two long methods were split.

**New tests** (21, by an agent from a brief, run against the unchanged code and committed on their own):
- `Phase5g/ContactStorePinTest` (15): every rule and message of the contact form, each refusal, and the order they are checked in.
- `Phase5g/CaptureStoredReportPinTest` (6): the stored-data report's table, counts, ids and JSON, and that it changes nothing.

**Changes (behaviour unchanged):**

| File | Change | Highest score | Longest method |
|---|---|---|---|
| `ContactController` | `store()` reads its rules from `rules()` and its messages from `messages()` | 7 → 7 | 63 → 39 |
| `Console/Commands/CaptureStoredReport` | each field is read by `check()` | 14 → 9 | 56 → 31 |

Class descriptions on `HomeController`, `Controller`, `TopicSuggestionsController`, `AchievementsController`, `Solutions/SolutionsController`, `Questions/QuestionsController`, the HTTP `Kernel` and five commands (`FlushParticipationOutbox`, `CronEssentialStatus`, `ExpirePendingBookings`, `ApplyBookingRetention`, `FlushLibraryOutcomes`).

**No change:** the other long ones (`Admin/Platforms/ConnectionsController` 56, `SolutionsController` 57, `SeedKnowledge` 60, `DemoInstall` 59) are one list or one ordered setup each.

**Found, not fixed:**
- The contact form gives one combined message for "too quick" and "too many links", so a person cannot tell which it was.
- Its max-length errors and the account email's format error use Laravel's default wording, unlike the rest of the form.
- `capture:stored-report --json` prints no "Nothing was changed." line.

**Checks:**
- full suite: 5,423 passed;
- PHPStan: clean, baseline 58 of 58;
- Pint: clean.

**Not reviewed after 5g:** 709 files, down from 839.

## 5h: services, support classes and rules

All 143 read: Low-risk and unrated services, support classes and validation rules. One had no description and now has one; four long methods were split.

**New tests** (127, by two agents from a brief, run against the unchanged code and committed on their own):
- `Phase5h/EventOutboxPinTest` (32) and `Phase5h/ParticipationOutboxPinTest` (27): every answer the Connect event outbox and the participation outbox can get, what is stored, the order rules and the switches.
- `Phase5h/ProcessInsightsPinTest` (37) and `Phase5h/ProcessRecommendationsPinTest` (31): every branch of the journey's process insights and recommendations, with the wording and each threshold either side of its boundary.

**Changes (behaviour unchanged):**

| File | Change | Highest score | Longest method |
|---|---|---|---|
| `Connect/EventOutbox` | `flush()` uses `claim()` and `settle()`, as the entitlement and points outboxes do | 14 → 14 | 64 → 51 |
| `Participation/ParticipationOutbox` | a refused event goes to `refused()`, an unavailable Memory to `unavailable()` | 12 → 11 | 58 → 49 |
| `Journey/ProcessInsights` | `process()` uses `plannedDays()`, `tally()` and `stepSuggestions()`, in the same order | 26 → 12 | 89 → 45 |
| `Journey/ProcessRecommendations` | `for()` uses `todo()` and `questions()` | 18 → 16 | 68 → 54 |

Also a class description on `Support/Broadcasting/WebsocketStrategy`.

**No change:** the other 138 are described, readable and covered. `Notifications/NoticeDigests` (64) and `Ux/FrictionReport` (60) are one ordered build each.

**Found, not fixed:**
- `WebsocketStrategy` is not used by the app, only by its own test.
- Connect events already queued are still sent after Connect is switched off or a platform is taken off the list.
- The participation outbox does not claim a row, so two overlapping runs can send an event twice (Dot.Memory removes repeats). It treats a busy Memory (5xx, 429) as unreachable, so three busy answers stop the run, and treats 202 and 204 as malformed. A 403 with an unknown reason is logged as a secret problem.
- `participation.enabled` must be exactly `true`; a `1` leaves it off.
- Process insights lower-case only the first letter of a step title ("Step 2, vAT return filed") and put a comma before "was".
- Process recommendations fill a placeholder for a fact not given with nothing, leaving gaps such as "is in  and sells  to"; titles in the questions are lower-cased whole ("emp201"); a rule with an empty reason hides the item but still takes the process.

**Checks:**
- full suite: 5,550 passed;
- PHPStan: clean, baseline 58 of 58;
- Pint: clean.

**Not reviewed after 5h:** 566 files, down from 709.

## 5i: models, mails, Livewire and the rest of `app/`

All 143 read: Low-risk models, mails, Livewire components, events, listeners, notifications, view components, providers and the exception handler. None has a method long or busy enough to split, so no new tests were needed. Fourteen had no description and now have one. **With this step every file under `app/` has been read.**

**Changes:** class descriptions on the route, broadcast and event service providers; the `ContentReport`, `ReputationAppeal`, `Folder`, `Membership` and `Comment` models; the exception `Handler`; the `Comments` and `Comment` Livewire components; the guest and app layout components; and the database notification channel. No code changed.

**No change:** the longest here are `Actions/Teams/TransferTeamOwnership` (47, one locked transaction), `Livewire/Comments` (46, one save with its attachments and mentions) and `Livewire/Moderation/Library` (43).

**Checks:**
- full suite: 5,550 passed;
- PHPStan: clean, baseline 58 of 58;
- Pint: clean.

**Not reviewed after 5i:** 423 files, down from 566: 392 Blade views and 31 scripts, stylesheets and route files.

## 5j: Blade views

All 392 Low-risk views read, as they stand on main (`54fd6b9e`), for wording people see and for logic that sits in a template. Nothing was changed: the brief keeps the look and the words as they are, so every finding below is for the owner to decide. One view on this branch, `partials/home-hero-panel`, is already gone from main.

**How:** every view was read, with a scan of the visible text (comments, `@php`, scripts and styles left out) for long dashes, the word "team" and the word "free", and of the whole template for database queries, large `@php` blocks and unescaped output.

**Found, not fixed:**
- **Long dashes in visible text** (the writing rule allows none), in 22 views. Most are in moderator pages (`moderation/verification`, `moderation/identity-conflict`, `moderation/trust-report`, `moderation/account`, `moderation/verifications`). The ones people outside InfoDot see:
  - the attachment uploader ("short videos (MP4/WebM) — drop them here");
  - the business directory placement note;
  - "Your own lists of businesses — suppliers, contractors...";
  - "These are people saying they implemented this and it worked for them — community-reported";
  - "You tried this — undo";
  - the solution improvement labels ("— the solution has moved on");
  - the similar-content panel and the ask-a-question hint;
  - the business trust report and standing pages;
  - the business verification code email;
  - the "— by" line under a recommended answer and in search results.
- **"Team" in customer copy:** the contact form says "Choose a team" and "Pick the team that fits best"; the booking pages say "Only your team sees this" three times; the business inbox says "add a note for the team"; the About page says "a task for your team in Dot.Tasks".
- **"Free":** only "R0 extra to start" on an Earn pack card, which is the price, and Jetstream's unused welcome text. Main's #566 removed the rest.
- **Logic in templates:** `solutions/view` runs a database query for "saved" from the view; `navigation-menu` has an 83-line `@php` block, `business-tools` 45 and `faqs` 35. All are covered by page tests. Moving them into their controllers or view models is a later refactoring step, with tests first.
- **Not used:** six components (`form/file`, `form/password`, `form/time`, `ix/skeleton`, `progress/ring`, `progress/steps`) and Jetstream's `api/index`, because its API feature is off. Reported, not removed.
- **Unescaped output:** 50 places. Each was checked: they escape first (`nl2br(e(...))`), print the app's own HTML (legal pages, Vite tags, mail layout slots) or print values the code builds. None prints a person's text unescaped.

**Not reviewed after 5j:** 31 files, down from 423: scripts, stylesheets and route files.

## 5k: scripts, stylesheets and route files

The last 31 files read, as they stand on main: 22 scripts, 3 stylesheets and 6 route files. Nothing was changed. **With this step every file in the register has been read.**

**What was checked:**
- **Scripts:** each one is used (loaded by `app.js`, a Vite entry or a page); none uses `eval`, `new Function` or leftover `console` calls. The one `innerHTML` (the confirm dialog in `feedback.js`) writes a fixed template; the message is set as text.
- **Stylesheets:** `app.css` imports the font faces and the Tailwind v3 palette; both are used.
- **Routes:** the private broadcast channel lets a person listen only to their own; the old `question` channel authorises nobody. Eight API routes carry no auth middleware: each is a callback from Dot.Finance, LiveKit or another platform and checks a signature or a shared secret in its controller (`CommercialMode`, `CompanyPlatforms`, `GigEscrowEvents`, `FinancePlatformPlans`, `PlatformSubscriptionEvents`, `SeminarTicketEvents`, `LicenceReconcile`, `SeminarRoomWebhook`).

**Found, not fixed:**
- `routes/console.php` still has Laravel's sample `inspire` command.
- Two scripts have a long dash in a code comment (`business-media.js`, `mentions.js`); nobody sees these.

**Not reviewed after 5k:** 0. Every file in the register (1,245) has been read.
