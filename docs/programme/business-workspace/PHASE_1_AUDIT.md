# Business workspace: Phase 1 audit and implementation plan

Brief: `~/Dot/briefs/INFODOT_BUSINESS_WORKSPACE.md` (received 2026-12-09). This audit also closes out
`INFODOT_GUIDED_PROCESS_JOURNEY.md`, most of which shipped as the business journey Phase C (#473 to #482).
Audited against `main` at 9e847dd8 on 2026-12-10. Nothing has been built for this brief yet.

## 1. Where things stand today

### The logged-in home page (`GET /home`, route `dashboard`)

In order, `resources/views/home.blade.php` shows:

1. A header with the company name, "Welcome back", the person's role and the number of people.
2. The business journey desk (Phase C): your next steps (at most five), the step up next, the processes of the
   current level, and the six levels. Shown when the `journey_desk` switch is on and at least one process is published.
   Otherwise the older R-78 journey panel.
3. A company summary: people, platforms held, links to processes and "steps given to you", two progress bars.
4. "Getting started" (five set-up steps) until it is put away.
5. "Questions waiting for an answer" across the whole community, plus two platform doors (Files, Documents).
6. Recent solutions (community wide) and the people roster.

About 25 to 45 queries a load. The heavy ones: `allUsers()` three times, the profile read twice, one template query per
journey level, and the older journey's `managedBusiness` walk over every company the person belongs to.

### What InfoDot already holds that the workspace can use

| Brief section | Data inside InfoDot today | On the home page today |
|---|---|---|
| A. Welcome and overview | Company, role, profile essentials, platforms held | Yes |
| B. Your next steps | `NextSteps` (approvals, steps given to me, journey), `BusinessFacts::recommendations`, journey levels and answers | Yes (desk) |
| C. Today's work | Bookings (R-63), enquiries with follow-up dates, process steps due, approvals | Steps and approvals only |
| D. Business activity | `user_notices` (per person), `process_notices`, `booking_events`, enquiry messages | No |
| E. Messages and customers | Enquiries inbox, appointment requests | No |
| F. Financial attention | Nothing. Invoices and payments live in Dot.Finance | No |
| G. Business processes | Processes, versions, runs, steps, reviews due | Partly (desk) |
| H. People and collaboration | Members, roles, pending invitations, steps given to each person | Roster only |
| I. My Dot ecosystem | Entitlements per company and per person, catalogue | Counts only |

### Roles

Owner, admin, manager, member (Jetstream roles in `JetstreamServiceProvider`, normalised by `TeamRoles`).
`ProcessAccess` already splits the work: owners and admins approve, managers draft and start, members work their own
steps. Platform access is per company (`platform_entitlements`) and optionally per person (`platform_user_access`).
There are no departments and no finance role anywhere in InfoDot.

### Cross-platform activity

- Connect (R-81) events go one way: InfoDot tells platforms about members and companies (`EventOutbox`, 7 event types).
  No platform sends general activity to InfoDot. There is no ingest route for it.
- What does come back: process-step status from Tasks, HR and Finance (`work-updates`, with a link to the record),
  and form submissions from Forms (`process-starts`). That is the only cross-platform deep link InfoDot shows today
  (the run page's "Open in ...").
- Read APIs: only Files and Sheet answer `summary`, `records` and `open`; Forms answers `records`. Every other platform
  answers 501. InfoDot never calls `summary`.
- Notices: `user_notices` has no priority and no company column; text and links are worked out when the page is shown,
  from what that reader may see. The bell polls every 45 seconds; nothing is broadcast.

### Public and private reading (brief section 10)

Today's model (from #439, "reading needs an account; finding does not"):

- A signed-out visitor never gets a solution's steps, files or full text. They see a preview: title, the first 150
  characters, the number of steps, the author and the date, with a sign-in invitation. The same is true of questions:
  a visitor gets a preview of a question, not the question and its answers.
- Titles and short excerpts reach visitors through search (`/solution-results`), the header search box, the sitemap,
  the preview page's Open Graph tags, business pages (five titles) and the landing page (six titles).
- One real leak: the landing page's hero panel shows up to three step headings of a solution.
- Attachments are private and never served to visitors. No page cache exists that could leak signed-in content.

So the brief's "solutions only for signed-in users" is already true for solution content. What differs is that
the brief wants questions and answers fully public, and today they are previews too.

## 2. Gaps against the brief

1. **Today's work and customer activity**: bookings and enquiries exist but are not on the home page.
2. **Company activity**: no feed. Notices are per person and cannot be grouped by company or ranked.
3. **Platform activity**: no route or contract for platforms to tell InfoDot "an invoice is overdue" or "a leave
   request waits for you". Financial attention (section F) has no source at all until Dot.Finance sends it.
4. **Role-aware views**: only approvals are role-aware. Members see the same company summary as owners.
5. **Company context**: the older journey panel describes the first company the person manages, which can differ from
   the company in the header. Everything new must use the current company only.
6. **Progress**: two progress bars (page essentials, platforms) and journey level counts. No milestones view.
7. **Questions and answers**: previews only for visitors, where the brief wants them public.
8. **Landing page**: shows solution step headings to visitors.

## 3. Proposed phases

Each phase is one or more PRs, behind a `workspace` switch in the platform catalogue (off), tested, merged on green.
InfoDot only until W4.

**W1. The workspace on the home page (InfoDot data only)**
- One page in this order: welcome and where the business stands (level, what is in place, one sentence);
  your next steps; today's work; processes in progress; customers waiting; people (owners and admins);
  my Dot ecosystem grouped by purpose (money, people, work, documents, customers).
- Today's work: bookings today and tomorrow, enquiries awaiting a reply or with a follow-up due, steps due or overdue,
  approvals. Each line opens the exact item.
- Next steps gain profile gaps (from `BusinessFacts`), customers waiting and bookings to confirm, still at most five.
- Role-aware: members see their own steps, their bookings and enquiries assigned to them; managers add what they run;
  owners and admins add approvals, people and setup. Uses `ProcessAccess` and team roles, nothing new.
- Current company only (fixes the older panel's mismatch). The community "questions waiting" and "recent solutions"
  move below the work, smaller.
- Cut the queries: one profile read, one member list, one template query for all levels.

**W2. Progress view**
- A "Where the business stands" page: milestones per level (from processes in place and runs completed), profile
  essentials, platforms in use, with what is established, in progress and outstanding. Says plainly that it measures
  development, not success. "Not for us" never counts against the business.

**W3. Company activity inside InfoDot**
- Add `team_id` and `priority` (critical, high, normal, information) to `user_notices`; set them for every kind.
- A company activity list on the home page and its own page: processes, bookings, enquiries, people joining, platform
  changes, grouped (several notices about one item become one line), newest first, filtered by what the reader may see.

**W4. Activity from the Dot platforms (Connect 0.5 "activity")**
- A new inbound Connect route: a platform sends an activity item with company, the people allowed to see it (decided by
  the platform from its own permissions), kind, priority, a short title, the exact link and a stable reference for
  grouping. InfoDot stores and shows it; it never copies the platform's record.
- One PR per platform, in this order: Tasks (due and overdue tasks given to me), Finance (overdue and unpaid invoices,
  approvals), HR (leave waiting for approval), Projects (deadlines), then the rest. Finance deploys last.
- When a platform has not reported recently, its section says so with the time of its last report, instead of showing
  stale items as current.

**W5. Public and private reading** (needs decision D1)

**W6. Testing across the 12 scenarios in the brief**, with a test company per scenario in the browser suite, and
documented evidence.

The guided process journey brief needs no separate phase: levels, step completion (by the person, verified by a
platform, awaiting approval, not applicable), platform links and "I'm stuck" are live. Its remaining asks (effort
estimates on processes, completed processes kept as the business's own procedures) fold into W1 and W2.

## 4. Decisions for the owner

- **D1. Questions and answers.** Make a question and its answers fully readable to visitors (and indexed), while
  solutions stay a preview? Recommended: yes, as the brief says. Answers that link to a solution show the link, not
  the solution's content.
- **D2. Solution previews.** Keep today's solution preview for visitors (title, first 150 characters, step count, with
  a sign-in invitation) so solutions stay findable, or remove solutions from every public surface (search, sitemap,
  landing page, business pages)? Recommended: keep the preview, remove the step headings from the landing page.
  Removing everything would undo #439's discovery and SEO.
- **D3. Platform activity.** Approve the W4 approach: platforms push activity items to InfoDot and decide who may see
  each one from their own permissions; InfoDot stores only the title, link and reference.
- **D4. Retire the older journey panel and "Getting started"** in W1, since the workspace replaces both.
- **D5. Departments and a finance role.** Not built: financial items are shown only to people Dot.Finance says may see
  them. Departments wait for a later brief.
- **D6. Order.** W1, W2, W3, then W4 platform by platform, with W5 able to run in parallel once D1 and D2 are decided.
