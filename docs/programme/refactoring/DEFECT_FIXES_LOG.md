# Defect fixes log

The defects found while reading (Phase 4 and Phase 5 close-out reports, section F), fixed smallest first on the owner's go of 2026-12-12. Each batch commits its tests first, on their own, failing on the unchanged code; then the fix. Wording that needs the owner's own words, and anything that needs a decision, is left for the owner.

## Batch 1

| Defect | Found in | Fix |
|---|---|---|
| A licence reminder whose recipients had no email address was recorded as sent and counted | 5c | A reminder that reached nobody is never recorded; the next run tries again, so it goes once the owner has an address |
| "renew with 1 licences instead" | 5c | "1 licence" in the singular (email wording) |
| "Already in the company" was checked with exact capitals, so a member's address written differently got an invitation | 5d | Compared without regard to capitals, as the in-app invitation lookup already did |
| An unknown security notice kind was sent as "Two-factor sign-in was turned off" | 5e | Every kind is listed; an unknown one is refused when the mail is made. No caller passes one today |

**Tests edited, not just added:** four Phase 5 pins recorded these defects as they were, and now expect the fix: `LicenceRemindersPinTest` (two), `InviteTeamMemberPinTest` (one), `AccountMailsPinTest` (the `unknown_kind` rows replaced by a refusal test).

**Left alone, related:** the invitation's "already invited" rule and the clean-up of expired invitations still compare addresses as the database does (exact capitals on PostgreSQL). Changing them widens the fix; reported for a later batch.

**Checks:** full suite 5,551 passed; PHPStan clean, baseline 58 of 58; Pint clean on the changed files.

## Batch 2

| Defect | Found in | Fix |
|---|---|---|
| Ending a business link did not check its status: an ended link or a declined request was "ended" again, and who decided it and when were overwritten | 5b | An ended link and a declined request are refused with a message and kept as they were. A waiting request can still be withdrawn by ending it, as before |
| Joining by link announced "adding a member" before the link was read again, so a dead link or a full company still raised it | 5d | Announced inside the seat lock, after the link is read again and accepted |
| When an invitation email could not be sent, the invitation was removed but the onboarding step "invited someone" stayed | 5d | The step is recorded only once the email went out |
| `licence:report` said it changes nothing but created a missing licence row | 5d | It reads inside a transaction that is always rolled back; the rows it prints are the same |

**Tests edited, not just added:** `LicenceReportPinTest` (one, replaced), `JoinByInviteLinkPinTest` (two), `InviteTeamMemberPinTest` (one line), `BusinessRelationshipControllerPinTest` (two added; one of them, withdrawing a waiting request, passes on the unchanged code and guards behaviour kept on purpose).

**New wording:** two refusals on the business links page: "That link has already ended." and "That request was declined, so there is no link to end."

**Checks:** full suite 5,553 passed; PHPStan clean, baseline 58 of 58; Pint clean.

## Batch 3

| Defect | Found in | Fix |
|---|---|---|
| The gig board validated input before checking the board is open and the person can see the gig, so validation errors revealed that a hidden gig exists | 5b | The board and visibility check runs first in every action that takes input (apply, deliver, changes, dispute, reply, rate, report, block); a closed board or hidden gig answers "not found" whatever was sent |
| Queued Connect events still went out after Connect was switched off or a platform was taken off the list | 5h | Held, not dropped: nothing is sent while Connect is off, and a platform not on the list is not sent to. They go if Connect is switched on or the platform listed again; meanwhile they show as "waiting" on the admin Connections page |
| The participation outbox did not claim a row, so two overlapping runs could send the same event twice | 5h | Each row is claimed for five minutes before it is sent, as the Connect, entitlement and points outboxes already do |

**Tests edited, not just added:**
- `GigsControllerPinTest`: the two "validation before the board check" pins now expect "not found" (one test added: a visible gig still gets validation errors).
- `EventOutboxPinTest`: "flush sends even while Connect is switched off" replaced by two holding tests; the untrusted-address pins now use a listed platform, and an unlisted one is held.
- `ParticipationOutboxPinTest`: the two "no claim" pins now expect the claim; two pins on parked rows expect the claimed next attempt, as Connect's do. One overlap test added.

**Checks:** full suite 5,556 passed; PHPStan clean, baseline 58 of 58; Pint clean.

## Batch 4: process reminders wait for the secret (owner decision 2026-12-12)

| Defect | Found in | Fix |
|---|---|---|
| Process reminders already queued were sent to Dot.Notify even when the shared secret was empty, signed with an empty key | 5f | The owner's decision: nothing goes to Dot.Notify until the secret is set. Queued reminders wait untouched and go once it is. New reminders were already not queued without the secret |

**Tests edited, not just added:** `StepNoticesPinTest`: "flush sends even with an empty secret" replaced by "flush sends nothing while the secret is empty and the reminders wait", which failed on the unchanged code.

**Checks:** full suite 5,556 passed; PHPStan clean, baseline 58 of 58; Pint clean.

## Unused code removed (owner request, 2026-12-12)

Removed, each with no caller in `app`, `resources`, `routes`, `config` or `database`, and either broken or meaningless for its model:

- `Associates::user()`: `belongsToMany` on a link table that does not exist, so calling it threw.
- `File::sizeForHumans()`: never called; labelled petabytes "pd".
- `Like::scopeParent()` and `Like::children()`: copied from comments; likes are not threaded.
- `RelatesToTeams` (trait on `Obj`): its one scope was never called and threw with nobody signed in.
- `App\Support\Broadcasting\WebsocketStrategy` and its unit test: only the test used it.
- The `inspire` sample command in `routes/console.php`.
- Jetstream's `welcome` component: never rendered, and it carried "free" wording.

Kept, with the reason:

- The six components `form/file`, `form/password`, `form/time`, `ix/skeleton`, `progress/ring` and `progress/steps`: no page uses them yet, but they are part of the R-64 component kit, with their own tests.
- Jetstream's `api/index` view: the API feature is off, but its route and menu item come back if it is switched on.
- Relations that are correct but have no caller yet (for example `SolutionRecommendation::recommender()`, `Like::likable()`, `UserAchievement::isActive()`). Re-checking the Phase 4 list also showed several are in use after all: `Referral::referred` (`Referrals`, `ReferralsAdvance`) and `JourneyAnswer::answerer` (`JourneySetup`). Relations named `user`, `team`, `answer` or `solution` cannot be proved unused by a search, so they stay.

Test first: `UnusedCodeRemovedTest`, committed alone, failed on the unchanged code. Pins for the removed methods were dropped from `SmallModelsAPinTest` and `SmallModelsBPinTest`.

## The two flaky tests (owner request, 2026-12-12)

- **`SeminarVideoTest`, "never prints a token":** it failed if the room page contained the three letters `eyJ` anywhere, and random strings on the page (the CSRF token, nonces) can. It now looks for the shape of a JWT (three base64url parts, the first two starting `eyJ`), and the same test proves that pattern matches a real token the room issues, so a real leak is still caught.
- **`AdminInfrastructureTest`:** the tests saved a time, then formatted `now()` again for the expected text, so a minute passing in between (or midnight, for the date) failed them. The clock is now frozen for the whole class.

Both files passed 10 runs in a row. Only test files changed.

## TrustHosts decided: removed (owner asked for a decision, 2026-12-12)

`TrustHosts` was written but commented out in the HTTP kernel, so the app has never refused a request for its Host header. The danger it would guard against, a password-reset or invitation link built on an attacker's host, is already handled by `CanonicalUrl`: on the live site a request on any host other than the site's own (or its www form) gets every generated link fixed to `APP_URL`. `SecurityFixesTest` pins this. `TrustProxies` trusts no proxies, so a forwarded host header is ignored too.

Switching `TrustHosts` on would add a way to break the site (every request refused if `APP_URL` on the host, or an address the host uses for checks, did not match) without closing anything still open. So the file and its commented-out line were removed. `UnusedCodeRemovedTest` was written first and failed before the removal. The register rows for `TrustHosts` and the two files #589 removed are now Complete.

## Review-queue order decided (owner asked for a decision, 2026-12-12)

In both review queues (process templates and business packs), publish, publish all and withdraw read the form before checking that the person is a reviewer. Someone who is not a reviewer and sent a bad form got the form's errors, which showed the queue exists; with a good form they got "not found". Save and suggestion already checked the reviewer first.

Decision: the reviewer is checked first in all five actions, so anyone who is not a reviewer gets "not found" whatever they send. Reviewers see no difference. Tests first: `PackReviewGapsTest` (its pin of the old order replaced) and `TemplateReviewUpdateTest` (new) failed on the unchanged code.

## Verification protection decided (owner asked for a decision, 2026-12-12)

A verified business's identity is protected: other businesses are checked against it, and a close match is flagged. Expiry (`sweepExpiry`) and revocation already took protection away, but three routes did not: suspension never did, reinstating a suspended business to expired never did, and a re-confirmation protected the identity even when the result was expired. So a suspended or lapsed business could still flag others.

Decision: an identity is protected only while its business is verified, or verified and being checked again after an identity change (`identityChanged`), so an impersonator cannot slip in during that check. Suspension takes protection away; reinstating or re-confirming protects again only when the result is verified, and an expired result leaves it unprotected.

Tests first: two new tests in `BusinessVerificationTest` failed on the unchanged code (suspended still protected; re-confirmed but expired still protected).

Not changed: businesses already suspended or lapsed this way on the live site keep their active protection until a reviewer next acts on them. Clearing those rows is a change to live data and needs its own approval.

## Dot.Forms ids decided (owner asked for a decision, 2026-12-12)

The Phase 5 finding: InfoDot's form list takes each form's id from a field called `uuid`, but linking refuses any id that is not digits, so real uuids could never be linked. Dot.Forms' own code (main) settles it: its forms have number ids (`$table->id()`), its record list sends `(string) $form->id` in the `uuid` field, and its link endpoint (`InfoDotProcessStartController`) also accepts digits only. Both sides agree, so nothing is broken. The digits check stays and the contract is now written next to it; if Dot.Forms ever moves to real uuids, both of its endpoints and this check change together.

The other half of the finding was a real defect: with no trusted Dot.Forms address, linking said "Choose it again from the list", which cannot help. It now says "Dot.Forms is not connected here yet, so no form can be linked. Try again later." Test first: `ProcessFormStartsPinTest` changed and failed on the unchanged code.

## Laravel Cashier decided: removed (owner asked for a decision, 2026-12-12)

Cashier (Stripe) was installed but unused: InfoDot takes no Stripe payments, payments are Dot.Finance's, and the commercial plan uses Paystack. Its only uses were the `Billable` trait on `User`, which nothing called, and `Cashier::ignoreRoutes()`, which kept its webhook switched off.

Phase 1 guessed that production holds Cashier's tables. It does not: every lock file in the history holds Cashier 16, which only publishes its migrations and never runs them itself, and this app never published them (no Cashier migration in `database/migrations`). So there is nothing to drop on the live database.

Removed: `laravel/cashier` and the three packages only it needed (`stripe/stripe-php`, `moneyphp/money`, `symfony/polyfill-intl-icu`); the trait and the provider call. `UnusedCodeRemovedTest` was written first and failed before the removal; `SecurityFixesTest` still proves `/stripe/webhook` answers "not found". `composer audit` clean.

## Leftover protection cleared (owner request, 2026-12-12)

Before #594, a suspension, a reinstatement to expired or a re-confirmation after expiry left a business's name protected. The migration `2026_12_17_100000_end_protection_for_businesses_no_longer_verified` ends that protection on the live site: every active protected identity whose verification is not verified (or verified and being checked again) is switched off. Each one gets a "Name protection ended" line in that business's verification history, with no actor, because no person acted. The verification itself is not changed. A reviewer reinstating or re-confirming the business protects it again.

It runs inside the normal deploy, after the database backup the deploy takes first. Running it again finds nothing. `EndStaleProtectionMigrationTest` was written first and failed before the migration existed. How many businesses it touches is not known here: the live database is not read from this side.

## Batch 5: the rest of the quiet failures (owner request, 2026-12-12)

| Defect | Found in | Fix |
|---|---|---|
| The account-closed email showed the name without its clean-up, because Laravel hands public properties to the view over the cleaned value | 5e | The name and date are private, so the view gets only the cleaned name |
| A platform sign-in was recorded for a person id with no account | 5e | It is not recorded |
| A mention of an unknown kind was refused only after the mentions before it were stored and told, and the refused call still counted against the hourly limit | 5f | Every mention is read first; a bad one refuses the lot before anything is stored, told or counted |
| The participation switch had to be exactly `true`, so `1` left it off | 5h | Read as a yes or no, so `1` and "true" are on |

**Tests edited, not just added:** `AccountMailsPinTest` (one, now expects the cleaned name), `RecordPlatformSessionPinTest` (one replaced by two: no record for a missing account; a switched-off platform still recorded, and why), `MentionServicePinTest` (one, now expects nothing stored or told), `ParticipationOutboxPinTest` (one: the switch now reads `1` as on). Added: one in `ParticipationClientTest`, one in `SupportMailerPinTest`.

**Checked and not a defect:**
- "An enquiry with no mailbox is never retried once a mailbox is set" (5f). The retry command already picks it up. The new `SupportMailerPinTest` test passed on the unchanged code and stays as a guard.
- "The participation outbox treats 202 and 204 as malformed" (5h). Dot.Memory's events endpoint answers 200 or 201 with JSON and nothing else (read in Memory's `ParticipationController`), so any other answer is rightly not taken as a recording. A first version of this batch counted them as recorded; that was taken out, because a 204 would have skipped the check against a proxy's page.
- "A 403 with an unknown reason is logged as a secret problem" (5h). On the participation routes Memory sends 401 for a signature it refuses and 403 only for missing consent (read in Memory's `VerifyParticipationSignature` and `ParticipationController`), so no other 403 reaches this code today.
- "Process reminders refuse a 409 or 425 for good, though the entitlement outbox retries them" (5f). Dot.Notify sends neither answer (none in its `app/Http` on main), and the entitlement outbox talks to other platforms, so the two need not match.
- "A sign-in is recorded for a switched-off platform" (5e). That is right: the token was issued, and signing out everywhere (`BackchannelLogoutService`) must reach the platform if it is switched on again. A first version of this batch stopped recording it; that was taken out. The pin now says why.

**Left, with reasons:**
- A step due today gets no reminder (5f). Dot.Notify's "due soon" email says "due tomorrow", so sending it on the day would be wrong. This needs a "due today" wording in Dot.Notify first. The step still gets the overdue reminder the day after.
- Three busy answers from Dot.Memory stop the run (5h). This is intended: when Memory is under load the run backs off and tries again later. Nothing is lost.
- When both support emails fail, only one reason is kept (5f). The desk shows that the enquiry needs sending again either way, and each failure is logged on its own.

## Batch 6: wording people see (owner request, 2026-12-12)

| Defect | Found in | Fix |
|---|---|---|
| Process insights lowered the first letter of a step title even in an abbreviation: "Step 2, vAT return filed" | 5h | A new `SentenceStart::lower` lowers only the first letter, and leaves an abbreviation (VAT, EMP201) as it is |
| Recommendation questions lowered whole titles: "monthly payroll and emp201" | 5h | The same helper: "monthly payroll and EMP201" |
| The recovery-codes security notice ended "...and the old ones stopped working on 12 December 2026." | 5e | "New two-factor recovery codes were made for your account on 12 December 2026. The old codes no longer work." |
| "Manage your notifications" sat under the security notice and the account-closed email, which cannot be switched off (the notice itself says so) | 5e | Those two emails leave the link out; every other email keeps it |
| The contact form gave one message for "too quick" and "too many links" | 5g | Two messages, each saying what to change |
| The contact form's length and format limits used Laravel's wording | 5g | Plain messages for each limit (name, email, business name, account email, subject) |
| `ops:check` ran three long check names into their counts (`paid_entitlement_without_confirmation0`) | 5f | The column is as wide as the longest name |
| The licence banner and licence reminders wrote dates in UTC, so a grace ending late in the evening showed the day before | 5c | South African time. The conversion is made on a copy, so each reminder's once-only reference keeps the stored day and nothing is sent twice |

**Checked and not a defect:** "process recommendations fill a placeholder for a fact not given with nothing" (5h). None of the 36 shipped rules names a fact it does not require, so no sentence can have a gap. A guard test now fails if a future rule does.

**Left, with a reason:** the comma before "was" in "Step 2, VAT return filed, was late" (5h). The commas set the step's title apart and read correctly once the title keeps its capitals.

**Tests edited, not just added:** `ProcessInsightsPinTest` (one), `ProcessRecommendationsPinTest` (the expected title words), `AccountMailsPinTest` (the body now ends at the footer; two pins of the old recovery-codes wording), `AccountMailTest` (two: the security notice no longer carries the manage link), `ContactStorePinTest` (the one combined message became two), `LicenceBannerPinTest` (one: UTC day became South African day), `OpsCheckPinTest` (two: the column width). The two recovery-codes pins and the plain-text footer pin were updated after the change, as they recorded the old wording word for word. Added: a rule guard in `ProcessRecommendationsPinTest`, two in `AccountMailsPinTest` (one also checks a licence email still offers the link), one each in `ContactStorePinTest`, `OperationsTest` and `LicenceRemindersPinTest`.

## Batch 7: smaller logic issues (owner request, 2026-12-12)

| Defect | Found in | Fix |
|---|---|---|
| `Money` wrote an empty currency as " 1.00" with a leading space, and matched codes with exact capitals ("jpy" kept decimals) | 5f | The code is trimmed and written in capitals; an empty one leaves the amount on its own |
| `PlatformCategories::primary()` returned nothing for a collection | 5f | It reads a list or a collection |
| A recommendation rule with an empty reason hid its item but still took the process, so a later rule for the same process never showed | 5h | A rule with no reason is skipped |
| `PartnerCommission::create()` without a status returned a model with no status, so it read as not payable until reloaded | 4h | A new commission is held in memory too |
| `SafeFetcher` refused real names made of the letters a to f, such as `cafe.de`, as "not a web address" | 4g | As browsers do, a name is read as a number only when its last part is a number (`cafe.0x1`, `a.b.0xff` are still refused) |
| `SafeFetcher` reported every failure as "did not answer in time" | 4g | Only a timeout says so; any other failure says "The site could not be reached." |
| A person left out of a selected-people platform that is being got ready read "Active for selected people" | 4d | Being got ready is treated like maintenance: the row says "Getting ready" |

**Tests edited, not just added:** `MoneyPinTest` (one), `ProcessRecommendationsPinTest` (one), `SmallModelsBPinTest` (one), `PlatformCategoriesPinTest` (one, updated after the change: it recorded the old collection behaviour), `SafeFetcherPinTest` (the `cafe.de` refusal removed; the "any error is a timeout" pin now expects "could not be reached"). Added: one each in `PlatformCatalogueConsistencyTest`, `SafeFetcherPinTest` and `PlatformServicesPinTest`.

## Batch 8: demo removal, CI, long dashes, Finance wording, and the items that need a decision (owner request, 2026-12-12)

| Defect | Found in | Fix |
|---|---|---|
| Removing the demonstration cleared reset links from `password_reset_tokens` only, but the app keeps them in `password_resets` (`config auth.passwords.users.table`), so demo reset links stayed | 4 | Both tables are cleared by the demonstration users' emails, each only if it exists |
| A real person's mention on demonstration content was not counted as theirs, because mentions name their author in `mentioner_id`, not `user_id` | 4 | The remover reads each table's author column (`mentioner_id` for mentions), so the person is told before their mention goes |
| `tests/Js` was never run by CI | 4l | CI runs `node --test tests/Js/*.test.mjs` after installing from the lockfile. Node's own runner, no new packages |
| Long dashes in 21 strings in `app/` that people read: four controller messages counted in 5b, plus three more controllers, model labels, notices and messages | 5b | Each rewritten with a colon, a comma or a full stop. A new guard, `NoLongDashInAppStringsTest`, reads every string in `app/` (comments are not strings); the one exception is the document reader's pattern, which matches dashes in uploaded text |
| A change or a cancel sent to Finance used the checkout sentences when it failed: "could not start this just now. Nothing has been charged", and on Finance's 409 "already has a different purchase under this reference... Start the purchase again" | 5c | Read against Finance's cancel endpoint, which answers 409 for "not ready yet, try again" and 502 for "nothing changed, try again", and treats a repeat as "replayed". A refused change now says "could not make this change just now. Nothing has been changed."; a 409 says "is not ready to make this change yet. Nothing has been changed."; a timeout or an unreachable service only asks to try again, because the change may have reached Finance. A checkout keeps its sentences |

**Tests edited, not just added:** `DemoRemoverPinTest` (two: mentions now counted, both reset tables cleared), `FinanceCheckoutPinTest` (two: the change wording on a refusal and on an unreachable service; two tests added for a timeout and Finance's 409), `PlanPurchasesTest` (one line: the cancel wording), and `tests/Fixtures/notice-words.json` (two notice sentences without the long dash). Added: `NoLongDashInAppStringsTest`, one in `ReleasePipelineTest`.

**Checked and not reachable:**
- A points refusal with a wait of 0 in its body hides a valid `Retry-After` header (5c). Dot.Dopemine sends the same wait in the body and in the header, so a body of 0 means a header of 0. A first version of this batch changed it; that was taken out, and the pin now says why.
- The `DemoRemover` cases of a record registered under two spellings of its type, or under an alias. Every register row is written by `DemoRegistry::mark()` as `$model::class`, so neither can occur. No change.

**Needs an owner decision (not changed):**
- **The partner share inside the paid-activation transaction** (Phase 3). `LicenceBatchEvents::apply` calls `PartnerProgramme::onLicenceEvent` inside `DB::transaction`. Moving it out would mean a retry after the commit is refused as a duplicate, and the partner's commission would be lost. Keeping it in means a failure in the partner share undoes the activation, which is then retried. That trade is a business choice.
- **The misspelt foreign keys** (`contrained` in the files, folders and objs migrations, so no foreign key exists). Adding the keys now on production (MySQL) would fail on any orphan rows, so it needs a count of orphans on live first, which only the owner can run. The 2026-10-30 migration added the indexes only.
- **"Free for now" in the homepage hero and the phone bar** (found in 4m). The owner's rule is never to say InfoDot is free; the words are the owner's to choose.

**Not defects, still to do as refactoring (Phase 5 close-out P3.2, P3.4, P3.5):** the database query in `solutions/view` and the long `@php` blocks in the navigation menu, business tools and FAQs; the three long methods; the 31 repeated blocks.

## Batch 9: the findings left in the full Phase 5 log (owner request, 2026-12-12)

Batches 1 to 8 worked from the close-out's summary. This batch walked every "Found, not fixed" line in `PHASE_5_LOG.md` (5a to 5k) and gives each one not already settled a status.

| Defect | Found in | Fix |
|---|---|---|
| A page read that answered 422 was counted as a failed form | 5a | It is counted as a failed page view (`nav.view`, validation); a form sent still counts as a failed form |
| A page that is gone (410) recorded nothing | 5a | Counted as a page not found, like 404 |
| A form sent after its page expired (419) recorded nothing, so that friction was invisible | 5a | Counted as a failed form submit with the `timeout` kind, which the signal list already had and nothing used. The count is stored; the "Where people struggle" page does not show it yet, because its report reads only failed forms, empty searches, slow pages, missing pages and server errors. Shown since the follow-up below |
| Refusals the app writes itself as a 409 or 422 (the 20-collection and 200-business limits, "You have switched company since this page was opened") showed Laravel's bare page, so the message never reached the person | 5b | New `errors/409` and `errors/422` pages in the error-page layout show the app's own message and a "Go back" button; without a message they use general words. The status codes stay, so the security tests that pin them are unchanged |
| An earner's block whose refusal came back was still shown as "Blocked" | 5b | The block action catches a refusal and shows it on the gig page; only a block that happened sends the earner back to the board |
| Gig money was written two ways ("R1 500.00" in moderation, "R50" and "R20 000" when posting) | 5b | The moderation limit uses the pages' own `Gig::money`, so it reads "R1 500" |
| The journey mail check let placeholder senders through (`example.org`, `example.net`, `.example`, `.invalid`, `.localhost`) and warned about real domains that merely end in "example.com" | 5d | It checks the domain against the names set aside for examples and tests (RFC 2606, RFC 6761) |
| **P1: process steps could stop sending** (Phase 3, carried as P1 in Phases 4 and 5). Steps for a platform switched off for process steps stayed "sending"; each counted as unreachable, and three at the lowest ids ended every minute's round before any other platform's steps went | Phase 3 | `StepWork::sendWaiting` picks up only steps for platforms switched on for process steps. A switched-off platform's steps keep waiting and go when it comes back; they no longer fill the round or count as unreachable. No data changes |
| The entitlement outbox retried a platform with no secret or no trusted address without saying so, though its own notes treat it like a wrong secret, which is logged | 5f | A warning is logged once per platform per run |

**Tests edited, not just added:** `MiddlewarePinTest` (two: a 422 page read, and 401/410/419), `GigModerationControllerPinTest` (one line: "R1 500."). Added: one in `StepSendAnswersTest` (fails on the old code: nothing is sent), `RefusalPagesTest` (three), one in `MiddlewarePinTest`, one in `GigsControllerPinTest`, one in `JourneyMailCheckPinTest`, one in `EntitlementOutboxPinTest`.

**Checked and not a defect, or not reachable:**
- `RecordUxSignals` records nothing for 401 (5a). Pages send people to sign in with a 302; a 401 comes only from the signed API, which is not page friction.
- The slow-request count needs `LARAVEL_START` (5a). The web and console entry points define it, so it works where it is used; it only cannot be tested.
- `RecommendationsController::activate`'s 403 can never fire (5b). It is a second guard behind the page's own owner check; harmless, kept.
- `platform_activated` is recorded once per person and company (5b). It is an onboarding step, written once by design (`OnboardingEvents`).
- A licence reminder counts as sent when one recipient's email fails and another's goes (5c). Deliberate, R-72 E-12, as the code says.
- "Not enough points" with only one of the two numbers shows neither (5c). Dot.Dopemine always sends both (`PointsRedemptionController`).
- The journey mail check counts people due while the emails are switched off (5d). That is its purpose: it is the dry count for the first run, and its pin says so.
- A gig earner with no terms version counts as accepted when no version is configured (5e). The version is fixed in `config/gigs.php` as `v1`, never empty.
- A business mention tells the owner and at most four administrators (5f). A cap chosen so one mention never fans out widely, as the code says.
- The entitlement outbox's slow retry becomes six hours from the sixth attempt (5f). That is its stated schedule ("retried slowly").
- `capture:stored-report --json` prints no "Nothing was changed." line (5g). JSON output is for machines and carries no sentences.
- 50 places that print unescaped output (5j). Each was checked in Phase 5: none prints a person's text unescaped.
- Long dashes in two script comments (5k). Comments, which nobody sees.

**Needs owner wording:** the validation messages mix Laravel's old defaults ("The email must be a valid email address." next to "The email field is required.") (5d). They come from `resources/lang/en/validation.php`, which every form shares, so a plain-language rewrite of that file is one wording pass for the owner to approve, not a defect fix.

**Not defects, refactoring:** `TrustProxies` trusting no proxy (5a) is right while nothing sits in front of the site; revisit if a proxy or CDN is added. The template logic, long methods and repeated blocks are listed under Batch 8.

## Follow-up: expired forms on the friction page (owner request, 2026-12-12)

The "Where people struggle" page now has a rule for forms sent after their page expired (the 419 count added in Batch 9). A page with 5 or more in the window (`ux.rules.expired_form_count`) is listed as "Form had expired when sent", with the forms sent there as the base, the period before for the trend, and one suggestion: shorten the form, split it into steps, or save as people go. Tests first: two in `UxSignalsTest`, both failing on the code before.
