# Digital business office: Phase 1 audit, integration matrix and layout proposal

Brief: `~/Dot/briefs/INFODOT_DIGITAL_OFFICE.md` (received 2026-12-10, with a reference image). This is Phase 1 only: no code
changes. Nothing below is built until the owner approves the layout and decisions in section 6.

The brief builds directly on the business workspace (W1 to W4, live): the workspace home on `/home`, the company activity
page, and the platform activity feed that Dot.Tasks, Dot.HR and Dot.Projects already report into. The office is the next
form of that same page, not a second homepage.

## 1. What exists today

**The logged-in home (`/home`, workspace switch on).** `HomeController::workspace()` renders
`resources/views/workspace.blade.php` in this order: the company gate (name, role, switcher), Your next steps, Today's
work, Customers waiting, Processes in progress, People (owners and admins), Business activity (6 lines), My Dot ecosystem
(platform names grouped by purpose, text links). Every block is real data; nothing is seeded.

**What a platform can tell InfoDot.**

| Channel | What it carries | Who uses it |
|---|---|---|
| Activity report, `POST /api/connect/v1/activity` (W4) | Per company: up to 100 items (title, what, link to the record, time, priority, audience everyone / approvers / one person), complete or partial, plus a "last reported" time | Tasks, HR, Projects (hourly) |
| Process events (R-81) | Work steps sent to a platform and their status coming back | Tasks, Files, HR, Forms, Finance, Notify |
| Summary / records providers (dot-connect contracts) | Counts and record lists InfoDot can ask for on demand | Files (documents, bytes), Sheet (workbooks), Forms (forms) |
| Notices | In-app notices to one person, now carrying the company and a priority | Every InfoDot feature |

**Identity and permissions.** Every platform links companies by `teams.infodot_team_uuid` and people by
`users.infodot_user_uuid` (Dot.Agents links organisations). InfoDot accepts a report only for a company that holds the
platform, links only to the platform's own https host, and names a person only if they belong to the company. Each
reader sees an item only if it is for everyone, for approvers and they are an owner or admin, or for them by name.

**Logos.** The official mark of every platform is already in InfoDot at `resources/img/apps/<key>.png` (25 files, used
by the switcher and the platform pages). No new assets are needed.

**The look.** The Yard already has a light mode (`--ix-bg: #e3e6e7`, soft grey) and a dark mode. The reference image's
light grey ground, white rounded panels and one blue accent sit close to The Yard's light mode, so the office can follow
the reference's composition without a new visual language.

## 2. Platform integration matrix

Read from each platform's trunk on 2026-12-10. "Reports" means it sends the hourly activity report today.

| Platform | Connected (dot-connect, company and person links) | Reports | Outstanding work it holds | Opens the exact record | Card |
|---|---|---|---|---|---|
| InfoDot (front desk) | itself | n/a | Bookings, enquiries awaiting reply or follow-up, process steps due, approvals | yes | yes, as the front desk |
| Dot.Tasks | yes | **yes** | Tasks overdue and due today, per assignee | yes (`TaskLink`) | yes |
| Dot.Projects | yes | **deploying now** | Project tasks and milestones overdue or due, automation approvals | yes | yes |
| Dot.HR | yes | **yes** | Leave awaiting a decision, onboarding and offboarding due, certifications expiring | yes | yes |
| Dot.Finance | yes | no (next, W4) | Invoices overdue, bills due, approvals pending | yes (`sales.documents.show`, `purchases.bills.show`) | yes, owners and approvers only for amounts |
| Dot.Engage | yes | no | Engagements awaiting you, signatures pending, approvals, contracts expiring | yes (`engagements.show`) | yes |
| Dot.Pulse | yes | no | Conversations (Lines) awaiting the business's reply, join requests | yes (`lines.show`) | yes |
| Dot.Forms | yes | no | New submissions, submissions in review, assigned to you | the submissions list per form | yes, counts only (answers hold personal data) |
| Dot.Emall | yes | no | Parcels to ship, returns awaiting the seller, escalated returns | yes (`seller.orders.show`) | yes |
| Dot.Assets | yes | no | Work orders overdue, support calls breaching their time, approvals, maintenance due | yes (`maintenance.show`, `support.show`) | yes |
| Dot.Files | yes, plus summary provider | no | Shares awaiting approval, flags to review, deletion requests | partly (`/approvals`) | yes |
| Dot.Sheet | yes, plus summary provider | no | Workbooks awaiting approval | yes | yes, small |
| Dot.Press | yes | no | Decks in review, reviews waiting on you, open comments | yes (`press.editor`) | yes |
| Dot.Design | yes | no | Design reviews waiting on you, open comments | the project | yes, small |
| Dot.Docs | yes | no | Access requests, open suggestions, share links expiring (no review workflow exists) | yes | yes, small |
| Dot.Agents | yes (organisation) | no | Agent approvals waiting, failed runs | index only | yes, approvals |
| Dot.Analytics | yes (trunk `feature/ecosystem-sso`) | no | Open alerts by severity, pending recommendations | no record pages yet | yes, alerts only; no invented metrics |
| Dot.Auction | yes, but lots belong to sellers, not companies | no | Lots ending, settlements overdue, reserve decisions | yes | later: needs seller-to-company mapping |
| Dot.Ehail | yes, fleets have no company link | no | Rides needing review, scheduled rides | yes | later: fleet owners only |
| Dot.Central | yes | no | Open alerts, shift handovers, exceptions | index only | mining customers only |
| Dot.Tutor | yes, but personal | no | Sessions to confirm | yes | no (personal, minors) |
| Dot.Notify, Dot.Memory | internal services | no | none for a business | n/a | no |

Every platform except Dot.Files is on Laravel 13 with the 9 December advisories open; each gets the fix already approved
for HR and Projects when its report is added.

## 3. What the current feed cannot do yet

The W4 report sends items, not the state of a department. The brief's cards need three small additions to the same
contract, all optional so the three live reporters keep working untouched:

1. **A summary block per report**: up to six honest figures, each `{label, count, tone, url, audience}`, for example
   "Active projects 4" (everyone) or "Invoices overdue 2, R 18 400" (approvers). The platform computes them in the same
   hourly run; InfoDot stores the latest and shows each reader only the figures their audience allows.
2. **`due` on an item**, so InfoDot can order by deadline across platforms, not only by priority and time.
3. **`kind` on an item** (for example `overdue`, `due_today`, `approval`, `reply`, `review`), so a card can say
   "2 overdue, 1 approval" without parsing titles.

No per-visit calls to the platforms: the office reads what is stored, so a slow or broken platform cannot slow or break
the page. Freshness comes from `reported_at`, which already exists.

## 4. Proposed layout

The office metaphor is carried by structure, not pictures: a reception at the top, one area that needs you, then
departments, each a row of the platforms that run that function.

```
+--------------------------------------------------------------------------------------+
| Reception: business logo and name, switcher, role                                    |
| "3 things need you today, across Dot.Finance, Dot.HR and Dot.Tasks."  Updated 10:05 |
+--------------------------------------------------------------------------------------+
| Needs your attention (the 5 to 8 most important items, all platforms)                |
|  [Finance logo] Invoice INV-104 is 12 days overdue   Needs you   Due 28 Nov  Open    |
|  [HR logo]      Leave for Thandi, 22 to 24 Dec        Needs you            Review    |
|  [Tasks logo]   Send the delivery note                Due today   You      Open      |
|  ... "See all 11"                                                                    |
+--------------------------------------------------------------------------------------+
| Work and operations       | Money and records                  | People              |
|  Dot.Tasks  card          |  Dot.Finance card                  |  Dot.HR card        |
|  Dot.Projects card        |  Dot.Files / Docs / Sheet (compact)|                     |
+--------------------------------------------------------------------------------------+
| Customers and communication: InfoDot front desk, Dot.Engage, Dot.Pulse, Dot.Forms,   |
| Dot.Emall                                                                            |
+--------------------------------------------------------------------------------------+
| Your business journey (the existing desk: level, next step, the tool for it)         |
+--------------------------------------------------------------------------------------+
| Performance and tools: Dot.Analytics alerts, Dot.Assets, Dot.Agents, Press, Design   |
+--------------------------------------------------------------------------------------+
| Business activity (existing, 6 lines, "All activity")                                |
+--------------------------------------------------------------------------------------+
```

**A platform card** (one shape, filled by each platform's own content):
- the official logo, the name, one line of what it runs ("Your money in and out");
- up to four figures from its summary, each a link, toned only when something is wrong;
- its top two or three items for this reader, each opening the exact record;
- one or two real actions (open, create), linking into the platform;
- a quiet freshness line ("Updated 10:05"), or "Not reporting since Tuesday, figures may be out of date" when stale;
- empty state in the platform's words ("No invoices need you. Create an invoice").

**Platforms the company holds that do not report yet** appear as one compact row per department ("Dot.Press: connected,
its work will show here once it reports"), never as an empty card with zeros. Platforms the company does not hold are not
shown; "Platforms suited to your business" stays as a link.

**Needs your attention** takes items with priority critical or high, plus anything due today, ordered by priority, then
due date, then age. The same item can be counted on its card and listed here, but it is one stored row, so its status is
always the same in both places. Nothing new outranks something old just for being new.

**Responsive.** Desktop: departments as columns as above. Tablet: two columns, attention full width. Phone: reception,
attention, then each department as a list of cards with its figures first, so the order of importance holds.

**Business switching.** Everything is keyed to the selected company already; switching re-renders the whole office for
that company, and no query mixes companies (tests prove it per platform, as for Tasks, HR and Projects).

## 5. Plan

| Phase | What | Where |
|---|---|---|
| O1 | Contract additions (summary block, `due`, `kind`), stored and shown per audience; tests for isolation and audiences | InfoDot |
| O2 | The office layout: reception, attention, departments, platform card, compact rows, journey department; Impeccable check; desktop, tablet, phone | InfoDot |
| O3 | Tasks, Projects, HR send summaries, `due` and `kind` | three small PRs |
| O4 | Finance report (the remaining W4 platform), with summaries | Finance, deploys last |
| O5 | New reporters, in order of value: Engage, Pulse, Forms, Emall, Assets, then Files, Sheet, Press, Design, Docs, Agents, Analytics | one PR each |
| O6 | The 12 scenarios of the brief, with test businesses only, plus permission and stale-platform checks | InfoDot |

Auction, Ehail and Central wait for the decision in 6.4. Quick actions that change a record from InfoDot (complete a
task, approve leave) are left out of this plan: each would need a new write API on the platform with its own
permissions and audit trail. Links to the exact record cover the brief's "take action" without that risk.

## 6. Decisions for the owner

1. **Contract.** Add the summary block, `due` and `kind` to the activity report (section 3). Recommended.
2. **Actions.** Cards link to the exact record and to create pages; no in-place changes to platform records in this
   brief. Recommended.
3. **Look.** Follow the reference's composition inside The Yard's own light and dark modes, with the official logos; no
   new visual language. Recommended.
4. **Which platforms.** Cards for the platforms marked "yes" in section 2. Auction (needs a seller-to-company link),
   Ehail (fleet owners) and Central (mining customers) later; Tutor, Notify and Memory never.
5. **Order.** O1 and O2 first (the office appears with Tasks, Projects and HR), then Finance, then the others one at a
   time.
