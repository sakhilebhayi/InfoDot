# R-73: universal security, UX and design audit, InfoDot round 2

Brief: `~/Dot/briefs/UNIVERSAL_SECURITY_UX_AUDIT.md` (owner, 2026-12-04). Builds on `R72_ENTERPRISE_AUDIT.md` (6.9 / 10 at the start of R-72); R-72 findings are not repeated here.
Audited: `main` after PR 375 (pop-ups on saves) and with PR 376 (account emails sent at once) open.

## How this round was done, and what it is not

- Three read-only code audits ran in parallel: access control and company data isolation; wording and forms; performance, images and accessibility. Each claim in the fixed list below was checked against the code by hand before it was changed.
- These audits are static (reading code). No axe run, no response-time measurement, no live penetration test, and no testing of the seven user types against a running copy happened in this round. Where a score below depends on that, it says so.
- The local test suite shows 68 failures, all present on an unmodified `main` on this machine too (platform and environment tests); this round adds none. CI is the authority and runs clean.

## Fixed in this round (PR 377)

| ID | Severity | Finding | Fix |
| --- | --- | --- | --- |
| R73-S1 | Medium | A "members only" business page (and its brochures and pictures) was open to any signed-in account, including a throwaway sign-up whose email was never confirmed | Visible only to confirmed accounts, and to the business's own people before they confirm (`Team::isVisibleTo`, `scopeListedFor`) |
| R73-S2 | Medium | Deleting a company needed one click in an owner's open session, while handing it over needed the password | Password required (`App\Livewire\Teams\DeleteTeamForm`), with the wording on the form |
| R73-S3 | Low | An invitation was accepted for the account that owns the invited address, whoever clicked, and without that address being confirmed | The clicker must be that account and the address must be confirmed (`TeamInvitationController`) |
| R73-U1 | Medium | Error pages used long dashes against the house style; 503 said "scheduled maintenance" even for an outage | Reworded (419, 500, 503, shared layout title) |
| R73-U2 | Medium | Terse refusals ("Only moderators can open this page", "Declined.", "No business has that owner code") | Reworded to say what happened and what to do next (10 messages) |
| R73-U3 | Medium | Phone and address fields were plain text with no autocomplete hints | `type="tel"`, `autocomplete` and `inputmode` on phone, street, town, province, postal code, country |
| R73-U4 | Medium | Posting an answer or reply could be double-submitted with no feedback | Submit buttons disabled while the request runs |
| R73-U5 | Medium | "Withdraw" and "End link" on business relationships had no confirmation | Confirmation dialog that says the other business is told |
| R73-A1 | Medium | 49 table header cells had no `scope` (46 table heads) | `scope="col"` on every `<thead>` header |
| R73-A2 | Low | The solutions filter field had only a placeholder | Accessible name added |

## Open: decisions for the owner

1. (Decided, built in round 3.) **Administrators can demote or remove other administrators** and create new ones; only the owner is protected. Least privilege would make admin changes owner-only. This changes how companies run, so it is not changed without a yes.
2. **Gig board: a manager can choose an applicant and start a charge in the company's name.** Licence buying is owner-only. Unverified who completes the payment; the gig board is switched off for now, so decide before it opens.
3. **Invitation links change state on a plain link click (GET).** Signed and single-use, but a confirmation step ("Join this company") would be safer. Small build.
4. **A leaked platform secret exposes every company's platform list and member roles** (by design for the ecosystem API). Option: limit each platform to companies that have switched it on.

## Open: build work

| ID | Sev | Finding |
| --- | --- | --- |
| R73-P1 | High | Directory word search still loads every match with four relations and sorts in PHP; header search is `LIKE '%q%'` (R-72 P-20..P-23, still open) |
| R73-P2 | Medium | 10 photos over 300 KB (largest 675 KB); no WebP for most |
| R73-P3 | Medium | Lazy-load guard only logs in production, so N+1 regressions can merge unseen |
| R73-U6 | Medium | Required fields are not marked on the Jetstream forms (company, team members, profile); some placeholders carry the only hint |
| R73-U7 | Medium | Empty states missing on a few lists (referrals, booking reports, admin platform audit, some Earn pages) |
| R73-U8 | Low | Bare `abort(403/404/422)` with no sentence in about 15 places; contact-form mail subject says nothing about the message |
| R73-A3 | Low | Dropdown component has no Escape handler (R-72 B-02 still unverified); some images lack width and height |
| R73-V1 | Medium | The seven user types have not been run against a live copy; only code reading and the existing 3,200 tests back isolation |


## Round 3 (owner decisions of 2026-12-04, PR 378)

| Decision | What changed |
| --- | --- |
| Only the owner makes, demotes or removes administrators | `TeamRoles::canChange` and `assignableBy`; `UpdateTeamMemberRole` and `RemoveTeamMember` enforce it; the people list hides the buttons an administrator cannot use. Anyone can still leave. |
| Only the owner chooses someone for a gig and pays | `GigBoard::choose` and `resumePayment` refuse everyone else; managers and administrators see a line saying to ask the owner |
| Invitation links need a "Join this company" step | The emailed link shows the invitation and changes nothing; the button (a signed POST) joins. The invite-by-link flow already worked this way. |
| A platform's secret opens only what that platform needs | The platforms read answers only the caller's own line (and no member roles) for a company that does not hold the caller. A second accepted secret per platform (`ECOSYSTEM_SECRET_<KEY>_NEXT`) makes rotation safe; steps are in `runbooks/platform-secret-rotation.md`. **The secrets themselves have not been rotated: they live in host `.env` files and need the owner (see the runbook).** |

Other open items closed in round 3: ten photos recompressed (about 45 percent smaller, same pixel size); "(required)" shown on labels of fields marked required, and the company name field marked; Escape closes the dropdown; two 422 error pages became form messages; the contact-form mail subject now says what it is about; the business directory photo loads lazily; the home page no longer loads each question's company one by one.

Still open after round 3: **directory and header search in SQL** (the PHP scoring is kept on purpose: moving it to FULLTEXT changes result order and cannot be tested on SQLite, so it needs a measured before and after on the live data size, R73-P1); lazy-loading guard in tests (an experiment showed one real N+1, now fixed, and many single-request loads that would need no change); the seven user types against a live copy (R73-V1); empty states and the remaining bare aborts (the 403/404 pages already explain themselves).


## Round 4 (build work)

- **Directory search (R73-P1):** with words, the database now scores, sorts and pages (same weights and tie-breaks as before: a word counts once where it matters most; verified first on a tie; newest, then id). Only the 24 shown are loaded, with their reasons worked out in PHP. A test pins the order and shows the query count stays the same with 60 matches as with 3. The header search box is unchanged (it is capped and cached for 60 seconds); moving it to FULLTEXT is a MySQL-only migration that needs measuring on live data.
- **The seven user types (R73-V1), in process:** `PersonaAccessMatrixTest` runs owner, administrator, invited employee, plain member, a stranger with their own login and a signed-out visitor against five private company pages and the company's people powers. No leak found. Booking and licence pages sit behind feature switches and keep their own tests. This is not the same as a run against the live site with real accounts, which was not done.
- **Empty state** on the booking report's "most booked" list. The other lists the audit named are fixed option lists, not data.
- **Browser accessibility pass:** the Playwright and axe suite that opens every signed-in screen at three widths already runs in CI and has passed on every PR this week.


## Round 5 (the smaller items)

Reworded the last terse messages (verification review, sign-in refusal, recommended solutions, redemption status "Did not go through"); `abort()` calls in booking, inbox, comments and invitation-link code now carry a sentence (the error pages deliberately never show it: a test proves a secret in an abort message cannot reach the page); two mail subjects say more (notice, welcome); labels for the two moderation reason fields; `required` and autocomplete on the profile, company name and add-person fields; lazy loading on below-the-fold photographs and fixed size on the profile photo. Checked and found already fine: every table header has `scope`, the search fields all have names, and the 429 page already has a way back. **Left as it is, on purpose:** the header search (four results, cached for a minute; FULLTEXT needs MySQL-only SQL and measurement on live data), the unrouted notifications view and controller (a test uses the controller), the lazy-loading guard (logs in production; an experiment found one real N+1, fixed).


## Round 6 (the items left alone, now dealt with)

- **Header search:** on MySQL it asks the FULLTEXT indexes the tables already had (word starts, up to six words, three letters or more); under three letters, off MySQL, or if the database refuses, it is the plain match as before. The boolean-mode text is built from letters and digits only, so no operator can be passed through. The MySQL path could not be run locally (no MySQL here); it is guarded by a fallback and its text rules are unit tested. **Check one quick search on the live site after this deploys.**
- **Unused notifications controller and view:** removed, with the single test that only checked that the unused controller returned its unused view.
- **Lazy loading:** a real N+1 found and fixed (every comment on a question or solution asked the database for its parent; now it is told). A new test opens the busiest pages with several rows of everything and lazy loading forbidden, so one query per row fails the build. Making the guard throw for the whole suite was tried: it fails 50 more tests, most of them single loads in test set-up rather than page code, so it stays a log on the live site.

## Notifications and email (verified earlier in this session)

- Saves now raise a pop-up on every signed-in page (PR 375, live).
- Account emails (password changed, wrong-password attempt, two-factor, recovery codes, other browsers, new sign-in, suspension, role, membership, ownership, welcome, account closed) are sent at once, not queued (PR 376). **Delivery from the live host is unproven**: the host's mail settings cannot be seen from the repository, and the queue cron log for this app was last written about 2.5 days before the check on 2026-12-04.

## Scorecard (evidence-limited; not inflated)

Scale 0 to 10. "Basis" says what stands behind the number. None of these is an independent verification.

| Category | Score | Basis |
| --- | ---: | --- |
| Security | 8.0 | R-72 fixes, three more closed here; two owner decisions open; no live penetration test |
| Data protection | 8.0 | Private disk, byte-checked uploads, escaped output, nonce CSP (read, not attacked) |
| Authentication and authorization | 8.0 | Company routes traced clean by reading; admin-on-admin and gig roles open; seven personas not run live |
| UI/UX | 7.5 | Pack and settings pages reworked; signed-in screens not yet rendered at three widths |
| Psychological design | 7.0 | Plain, respectful wording mostly; required-field and empty-state gaps |
| Copywriting and communication | 7.5 | Ten messages and four error pages fixed; about 15 bare aborts remain |
| Notifications and email | 7.0 | Coverage now complete and tested; live delivery unproven |
| Functionality | 8.0 | Full suite green in CI; no live journey run this round |
| Performance | 5.5 | Search still PHP-side; nothing measured |
| Accessibility | 7.0 | Static checks clean on motion, labels, headings; axe not run this round |
| Cross-platform consistency | 6.5 | InfoDot only in this round |
| Overall enterprise readiness | 7.3 | Weighted by the above; the live-delivery, performance and live-persona checks cap it |

## Next round (one PR each)

1. Directory and header search in SQL with FULLTEXT, and a measured before and after (R73-P1).
2. Rendered pass of every signed-in screen at three widths with axe, and the seven personas against a seeded copy (R73-V1, R73-A3).
3. Required markers, empty states and the remaining messages (R73-U6..U8).
4. Image compression to WebP (R73-P2).


## Contact page and support desk notifications

Every step of an enquiry now tells people two ways, the email and the bell with its pop-up, and neither carries the message itself, only the reference.

| What happens | The person | Staff |
| --- | --- | --- |
| A message is sent | Pop-up on the thank-you page (signed in), a bell notice, the confirmation email | A bell notice for every administrator who can open the desk, and the email to the team's mailbox |
| Staff reply | Email with the reply, and a bell notice | none (nobody is told of their own act) |
| The person replies | none | Bell notice and email to the assignee, or to the team and every administrator when nobody is assigned |
| Marked in progress or open | Bell notice | none |
| Marked resolved or closed | Bell notice and an email | none |
| Assigned | none | Bell notice and an email to the person it was given to (not when they assign it to themselves) |

The notification settings page has a Support category. Replies to your own enquiry are emailed whatever you choose, because you asked for them.
