# Business Growth Digest: Phase 1 audit and plan

Brief: `~/Dot/briefs/INFODOT_BUSINESS_GROWTH_DIGEST.md` (owner, 2026-12-15). This is the audit and plan the brief asks for before any build (§13). Nothing has been built or sent. Figures are from read-only queries on live, 2026-12-15.

## 1. What InfoDot already has

| Need in the brief | What exists | Reuse |
|---|---|---|
| Email delivery | SMTP from the host; mail classes for guidance emails (`JourneyMail`), daily notice summaries (`NoticeDigest`), points digests, the Monday weekly numbers | Same mailer and layout conventions; a new `DigestMail` |
| Queue, retries | `QUEUE_CONNECTION=database`; `queue:work` runs every minute with `--tries=3` (0 queued, 0 failed today) | Queue every digest email; retries come with it |
| Scheduling | Laravel scheduler under the essential-only cron (`config/dot_cron.php`): only mail and notification jobs run | A `digest:send` command added to the essential list, like `growth:weekly-numbers` |
| Pacing, duplicates | `journey_mail.per_run` (60 a run), `min_gap_hours`, `journey_emails` unique per user, sequence and step | Same pattern: one send row per edition and person, unique |
| Unsubscribe | Signed one-click links, `List-Unsubscribe` and `List-Unsubscribe-Post` headers on guidance and summary emails | Same, for the digest only |
| Suppression, bounces | `email_suppressions` (0 rows); `journey:suppress {email} {reason}` adds one by hand | Respect it in every send. **Gap:** bounces are not read automatically |
| Preferences | `/notices/preferences`: per-category pop-up and email mode (instant, daily summary, off); a guidance-email switch (`journey_emails_off_at`) | Add a "Business Growth Digest" section to the same page |
| In-app | `UserNotice` (bell, per-category pop-up settings), the business home boxes | A digest notice kind and a "This week from InfoDot" box |
| Campaign attribution | `CaptureAcquisition` keeps `ref`, `utm_*` and referrer on arrival and ties them to sign-up | Tag every digest link with `utm_source=digest&utm_campaign=<edition>` |
| Analytics | Growth Centre (overview, funnel, channels, journey emails, pilot, weekly numbers) | A Digest tab |
| Sender reputation | SPF and DKIM published for infodot.co.za; DMARC `p=none` | Enough to start; tighten DMARC later |

## 2. What is missing

1. **Marketing consent.** Sign-up asks only to accept the Terms and Privacy Policy. Nobody has agreed to marketing email, and the Privacy Policy says only that people may object to direct marketing; it does not say InfoDot sends any. Under POPIA section 69, electronic direct marketing needs the person's consent, or, for a customer, an opt-out offered when their details were collected, which InfoDot did not offer. So **no existing user can be enrolled**; each must opt in.
2. **RSS.** No feed of any kind exists.
3. **Editions.** No model for an edition, its sections, approval or history.
4. **Content discovery.** Content exists (below) but nothing gathers it into candidates.
5. **"What's new" record.** Nothing records when a feature went live. `platform_features` has 17 rows (10 available, 7 in development) with a state but no date it changed.
6. **Bounce handling.** Bounces land in the sending mailbox; nobody reads them into the suppression list.
7. **Click and action tracking per email.** Campaign tags exist at arrival, but clicks per item and actions after a click are not counted.

## 3. Content supply (live)

| Source | All | Last 30 days | Fit |
|---|---|---|---|
| Public questions with researched answers | 1,488 | 1,487 | Wednesday; every edition's "something useful" |
| Solutions | 61 | 61 | Wednesday |
| Process templates (published, with steps, sources and Dot tools) | 112 | 112 | Monday and Wednesday; the knowledge → process → template → platform chain |
| Platform features with a state | 17 | 17 | Friday, only rows in `available` |
| Business announcements | 0 | 0 | Later |
| Seminars | 2 | 0 | Later |

The library alone can fill Monday and Wednesday for a long time. Friday has little genuinely new each week, and Sunday's external opportunities (funding, procurement, programmes) need research with sources each week. The brief already says usefulness beats filling slots; the plan below skips an edition rather than pad it.

## 4. Audience today

19 accounts, 13 with a confirmed email, none suppressed, none who stopped guidance emails. Until people opt in, the list is empty. With 13 possible readers, four emails a week costs little in sending, but it is a lot to ask of so few people: the first goal is that the people who opt in keep opening and clicking.

## 5. Architecture

Publish once, distribute to every channel:

1. **Candidates.** A nightly job gathers what is new or relevant from each source (questions and answers, processes, solutions, platform features that became available) into `digest_candidates`, with its link, theme fit, stage and industry tags. External items are added by the editor with a source URL and attribution; nothing external is scraped.
2. **Draft.** Each Thursday the system drafts the next week's four editions from unused candidates, by theme, in the five-part structure (opening, main story, something useful, what's happening, take action). The publishing history excludes anything already sent.
3. **Edit and approve.** Growth Centre, new Digest tab: edit, preview (email and web), send a test to yourself, approve. An edition that is not approved by its send time does not go.
4. **Publish.** At send time an approved edition becomes public on `/digest/{slug}` (archive at `/digest`), appears in the Atom feeds (`/digest/feed`, plus per-theme feeds), and becomes an in-app notice.
5. **Email.** A queued `DigestMail` to each person who opted in and chose email, honouring suppression, at most one send per edition and person, paced per run, retried by the queue. Its own From name and the `List-Unsubscribe` headers. Kept apart from transactional mail: unsubscribing from the digest touches nothing else.
6. **Measure.** Every link goes through `/d/{token}` (signed, per send and item), which counts the click and redirects with campaign tags; actions within 7 days after a click (a process adopted, a run started, a template opened, a question asked or answered, a platform opened) are attributed to the edition.

Personalisation (brief §6): where the business has a stage and industry set, the "something useful" section is chosen from candidates tagged for that stage or industry; otherwise everyone gets the same edition. One edition per day is written; only that section varies.

Feeds are Atom XML rendered from Blade: no new dependency. Email HTML is table-based with inline styles (the site's nonce CSP does not apply to email).

## 6. Weekly editorial calendar

| Day | Edition | Main source | Default send (SAST) |
|---|---|---|---|
| Monday | The Business Week Ahead | Processes for the stage; a planning question | 07:00 |
| Wednesday | Business Knowledge and Solutions | A researched answer or solution, its process and template | 07:00 |
| Friday | What's Happening at InfoDot | Features that became available, new processes, new answers | 12:00 |
| Sunday | Business Growth and Opportunity | Growth processes; attributed external opportunities | 17:00 |

Send times are settings, not code.

## 7. Phased plan

Each phase is its own pull request, merged and deployed only with your go.

| Phase | What | Sends anything? |
|---|---|---|
| D1 | Editions, sections, approval and history; Growth Centre Digest tab with preview and test send to yourself; public archive and Atom feeds | Test to you only |
| D2 | Consent and preferences: an unticked opt-in at sign-up, an opt-in on the preferences page and a one-time in-app invitation, email or in-app; one-click unsubscribe; Privacy Policy wording for your approval | No |
| D3 | Candidate gathering and automatic drafts, no repeats, stage and industry choice | No |
| D4 | The email template (mobile and desktop), queued delivery, pacing, duplicate prevention, delivery log, suppression, `digest:send` on the essential cron | Only to opted-in people, only approved editions |
| D5 | In-app notice and the business home box | In-app only |
| D6 | Click and action tracking; Digest tab metrics against a baseline taken before the first send | No |
| D7 | Rollout: two weeks to you and named test readers, then the people who opted in | After your go |
| Later | Bounce reading into the suppression list; recording when a platform feature goes live, so Friday can announce it without guesswork | |

## 8. Decisions for you

1. **Consent route.** Recommended: an unticked opt-in at sign-up, an opt-in on the preferences page, and a one-time in-app invitation to existing users. POPIA allows one email asking for consent; whether to send it is yours.
2. **Who approves.** Recommended: you, in the Growth Centre; editions not approved by send time are skipped.
3. **Sender.** Recommended: "InfoDot Business Growth Digest" from a dedicated address such as digest@infodot.co.za, which needs a mailbox on the host.
4. **Send times.** The defaults in §6.
5. **External content.** Recommended: I research and draft Sunday's external items with sources for your approval; no automatic external content.
6. **Cadence while the list is small.** The brief says four a week; recommended: build for four, and let each reader choose all four or one weekly pick.

## 9. Owner decisions, 2026-12-15

1. **Consent:** opt-in only, no email asking for consent: an unticked box at sign-up, a switch on the notification settings page, and a one-time invitation inside InfoDot for existing users.
2. **Approval:** any platform admin may approve an edition in the Growth Centre. An edition not approved by its send time is skipped.
3. **Sender:** digest@infodot.co.za, kept apart from account and security email. The mailbox is created by the owner in cPanel.
4. **Cadence:** all four editions for everyone who opts in; the choice is to stay subscribed or unsubscribe. The theme choice and the one-weekly-pick option are dropped from D2.
5. **Send times and external content:** not answered, so the recommendations stand: §6 defaults (settings), and external items researched and drafted with sources for approval, never added automatically.
