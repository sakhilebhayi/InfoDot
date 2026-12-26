# Evidence: what InfoDot and the Dot platforms have today

Two read-only code audits of 25 December 2026, behind [the audit and roadmap](PHASE_1_AUDIT_AND_ROADMAP.md). They describe code on each main branch, not
what is switched on in production. How roles travel between platforms is recorded separately and is not covered here.

## InfoDot audit against the Business Operating System brief

Read-only, nothing changed or run. Code read at `60483cc5` (main `c4073482` plus one content commit). Short names: `Proc/` = `app/Services/Processes/`, `WS/` = `app/Services/Workspace/`, `J/` = `app/Services/Journey/`.

**Headline.** The process engine, office homepage, platform feed and goals already exist. No department entity exists: no department members, managers, reporting lines or department permissions. The office's "departments" are five hard-coded display groups (`WS/Office.php:26-32`).

### 1. Roles and permissions
- The owner is `teams.user_id`. Everyone else has one `team_user.role`, unique per company and person (`database/migrations/2020_05_21_200000_create_team_user_table.php:23,26`). **One person cannot hold two roles.**
- Roles are admin, manager and member, plus hidden legacy `editor` (`app/Providers/JetstreamServiceProvider.php:62-88`, `app/Support/TeamRoles.php:18-31`).
- Processes (`Proc/ProcessAccess.php`):
  - Owner and admin approve (:54).
  - Managers draft, start and manage runs (:59, 98, 103).
  - Members work their own steps (:112-135).
  - Every member sees every approved process (:64-78).
- Goals: owner and admin set, managers record, every member reads (`J/BusinessGoals.php:34-47`).
- Insights: managers and above (`ProcessInsightsController.php:24`).
- Licence state: owner and admin see it, owner changes it (`app/Policies/TeamPolicy.php:143-152`).
- Platform figures and items: audience is `everyone`, `approvers` or `person` (`app/Models/PlatformActivity.php:29`). Finance confidentiality therefore depends on what Dot.Finance marks `approvers`. There is no finance role.
- Access to a platform can be limited to selected people (`WS/PlatformActivityFeed.php:266`).
- Approval is yes/no by role: no amount limits, delegation or named approver.

### 2. Processes
**Fields**
- `ProcessTemplate`: function, stage, journey_level, platforms, indicators, steps, 15 text sections (`app/Models/ProcessTemplate.php:15-25, 69-85`).
- `BusinessProcess`: free-text category, owner, review date, source (`app/Models/BusinessProcess.php:19-41`). Using a template copies the function label into category (`Proc/ProcessDrafts.php:75`), so it is not a reliable key.
- `BusinessProcessVersion`: immutable once approved (`:79-83`).
- `ProcessRun`: pinned to a version, with source label and link.
- `ProcessRunStep`: role, approval, assignee, due date, outcome, sign-off, hold, platform record (`app/Models/ProcessRunStep.php:12-36`).
- No structured document-template field or per-step KPI. A step's document is a platform action or work kind.
- Indicators are definitions only (name, unit, how); no values are stored (`app/Support/Processes/ProcessShape.php:153`).

**Templates in files: 137** (labels at `ProcessTemplate.php:36-57`)

| Function | Count | Function | Count |
|---|---|---|---|
| creative | 25 | succession | 5 |
| finance | 16 | recruitment | 3 |
| compliance | 14 | procurement | 3 |
| hr | 13 | performance | 3 |
| business_development | 9 | inventory | 3 |
| sales_marketing | 8 | administration | 3 |
| operations | 7 | quality | 2 |
| starting | 6 | documents | 2 |
| risk | 6 | continuity | 2 |
| customer_service | 6 | projects | 1 |

There is no IT, legal, or research function. "Setting up departments as the business grows" already exists, filed under hr (`database/processes/templates_batch_11_d.php:128`).

**Stages and levels**
- Stages: Start, Manage, Grow (`ProcessShape.php:27-31`). Files set start 57, manage 46, grow 22; the other 12 fall back from maturity.
- Six journey levels (`:39-46`) cover 112 templates: 14, 20, 33, 19, 13, 13. The 25 creative ones deliberately have none.
- Step levels (`:20-24`): Essential 864, Structured 208, Advanced 88.
- 390 template steps need approval.

**Creative areas** (`database/processes/creative_areas.php`): film 6, music 5, advertising 3, events 3, audio 2, performance 2, and digital, games, fashion, publishing 1 each. Pull request 697, merged the same day, raises 25 to 59 (171 templates in all).

**Work in other platforms**
- `Proc/StepWork.php:290-338` posts to the platform's `/api/connect/v1/work`, using source `infodot:process-step:<uuid>` so repeats make one record.
- The platform reports to `/api/connect/v1/work-updates`, and a minute-by-minute check catches misses (`:379`). `apply()` (:439) ticks or reopens the step.
- "Done" (person) and "verified" (platform) are kept apart.
- Approval steps always stay in InfoDot (`Proc/ProcessRuns.php:84`).
- Separately, `app/Support/Processes/PlatformActions.php:18` holds deep links that never tick a step.

### 3. Signed-in homepage
`HomeController::workspace` (`app/Http/Controllers/HomeController.php:92`) renders `resources/views/workspace.blade.php` with partials in `resources/views/office/`. It shows when the `workspace` switch is on and the person belongs to the current company (:45).

- **Blocks:** reception and building directory; this week; needs-attention tray; department rooms; growing the business (level, next steps, running processes); suggested platforms; people (owner and admin only); digest invitation; questions in your field; notice board.
- **Platform cards:** stored hourly reports, never live calls (`WS/PlatformActivityFeed.php:67,176`). Up to 6 figures are kept, 4 shown, with last week's value.
- **Needs your attention:** critical or high items, or anything due by today (`PlatformActivityFeed.php:203`), plus InfoDot's urgent items (`Office.php:71`).
- **Next steps:** at most five: approvals, blocked steps, own steps, journey (`J/NextSteps.php:29`).
- **Progress:** `WS/Progress.php`. **Activity:** `WS/CompanyActivity.php:59`, last 30 days.
- **InfoDot's own items:** `WS/Workspace.php` (appointments, customers, steps due).
- **Role-aware:** filtering by role only; no manager or department view.
- **Switching:** `current-team.update` in the menu (`resources/views/navigation-menu.blade.php:71`).

### 4. Goals, insights, maturity, recommendations
- **Goals (stored):** unit, start, target, due date, owner, dated figures typed by hand, linked templates (`app/Models/BusinessGoal.php`). No department link or automatic figures.
- **Process insights (computed, not stored):** median duration, on-time runs, late or held steps, suggestions; needs 3 finished runs (`J/ProcessInsights.php:24`).
- **Maturity:** no scored assessment. There are setup answers per process (`journey_answers`), a current level, and a six-band maturity computed for Dot.Brains (`app/Services/Brains/BrainContext.php:76`).
- **Recommendations:** rules in `config/process_recommendations.php`, computed by `J/ProcessRecommendations.php:72`.

### 5. Size and stage data
- **Three overlapping size fields on `team_profiles`:**
  - `size`: public, six bands (`app/Models/TeamProfile.php:56`), used by the directory.
  - `size_band`: solo, 2-5, 6-20, 21-100, 100+ (`config/onboarding.php:49-55`), used by recommendations.
  - `employee_count`.
- Merging the two size fields awaits owner approval (`2026_12_12_200000_add_employee_count…` comment).
- Stage: idea, starting, running, growing, established (`config/onboarding.php:41-47`).
- `journey_settings.employs` hides level 4 when nobody is employed.
- `teams.industry` has 12 keys (`config/industries.php`): no music, film or marketing agency. It does not join to creative areas.
- None of these activates structure; they only drive suggestions and hidden levels.

### 6. Platform connection
- Registry: `config/ecosystem.php:35-60`. Permissions between platforms: `config/connect.php:55-108`. Endpoints: `routes/api.php:47-96`.
- **Work sent to:** Tasks, HR (onboarding, offboarding), Finance (expense claim, invoice, bill), Docs, Sheet, Forms, Projects (`connect.php:173-207`).
- **Also:** Files stores approved procedures; Forms can start a process; Notify sends reminders; Brains answers questions (own switch).
- **Summaries are pushed to InfoDot** via `POST /connect/v1/activity`. InfoDot has no `summary.read` permission of its own (`connect.php:83-107`).
- Environment switches: `CONNECT_ENABLED`, `CONNECT_WORK_PLATFORMS`, `CONNECT_EVENT_PLATFORMS`, `CONNECT_PROCESS_DOCUMENTS`, `CONNECT_FORM_STARTS`, `CONNECT_PROCESS_NOTICES`.
- Ownership matrix (`:324-339`): HR owns employees; InfoDot owns people, membership and roles. **Nobody owns departments.**

### 7. Notifications and events
- InfoDot sends seven event types, all about members, companies and active business (`app/Services/Connect/EventOutbox.php:40-52`). None concern departments, sales or invoices.
- In-app notices include five process kinds (`app/Models/UserNotice.php:181-191`). Email reminders via Notify: assigned, due soon, overdue (`Proc/StepNotices.php:36-40`).
- No platform-to-platform business event flow, such as "quote accepted, so make an invoice", passes through InfoDot.

### 8. Overlapping plans
Several document headers still say "nothing built"; the status below comes from code.

| Plan | Status |
|---|---|
| `docs/programme/knowledge-to-execution/ASSESSMENT.md` | Phases 1-3 built; insights built |
| `docs/programme/business-journey/ROADMAP.md` A-F | Built in code |
| `business-journey/GUIDED_JOURNEY_CHECK.md` | Departments listed as not done |
| `docs/programme/business-workspace/PHASE_1_AUDIT.md` D5 | "Departments wait for a later brief" |
| `docs/programme/digital-office/PHASE_1_AUDIT.md` | O1, O2 built; O3-O5 live in other repositories |
| `docs/programme/templates/CONNECTED_TEMPLATE_LIBRARY_AUDIT.md` | T1-T4 part live; T5-T7 listed as next |
| Business Guide (PR #689, `origin/guide/phase1-audit`) | G1, G2 merged; G3-G7 planned |
| Creative industries library, second part (PR 697) | Merged the same day, 34 more templates |

No branch name or document I searched shows a department build under way.

### 9. Flags, design, guards
- **Switch pattern:** subclass `app/Services/Platforms/InfoDotFeature.php:12`, plus a migration adding a `platform_features` row in `development` (example: `2026_12_12_100000_register_the_workspace_feature.php`). A missing row means closed. It is on or off for everyone. **There is no per-company rollout**; the nearest precedent is Brains' pilot list (`connect.php:121`).
- **Reusable pieces:** `office/_card`, `_tray`, `_feed-line`; `business/_activity-list`; `business/processes/*`; `components/form/*`; `components/progress/*`; styles in `resources/css/infodot/` 11, 40, 41, 42.
- **Guards** (in `tests/Feature/` unless shown):
  - Wording: `NoFreeWordingTest`, `NoTeamInCopyTest`, `CompanyAndBusinessWordingTest`, `NoLongDashViewsTest`.
  - Isolation and access: `TenantIsolationTest`, `PersonaAccessMatrixTest`.
  - Speed: `Hardening/QueryBudgetTest`.
  - Page catalogue against real routes: `Guide/GuidePagesTest`.
  - Office: `Workspace/OfficeScenariosTest`.
  - Browser sweep, three widths: `tests/Browser/specs/n-signed-in-sweep.spec.ts`; stops in `tests/Browser/support/pages.ts`.
- "Department" already means support desks in copy (`NoTeamInCopyTest` comment).

### Requirements table

| Brief | Status | Evidence |
|---|---|---|
| 3.1 Overview | Missing | Only a label and one line (`Office.php:27`) |
| 3.2 Structure and roles | Missing | One role per person |
| 3.3 Processes | Partly | 137 templates by function, unmapped to departments |
| 3.4 Tools | Partly | Platforms per template; 5 room groupings |
| 3.5 Workflows | Exists per process; partly per department | `ProcessRuns.php:35`; no chaining |
| 3.6 Documents | Partly | Template links and work kinds; no department register |
| 3.7 KPIs | Partly | Definitions, manual goals, feed figures |
| 3.8 Dashboard | Partly | Rooms on home; no department page |
| 4 Connected departments | Missing | No cross-department flow or events |
| 5 Five size models | Partly | Size data and step levels; no models |
| 6 Industry departments | Partly | Creative start-up processes only |
| 7 Use Dot platforms | Exists | `connect.php:83-107` |
| 8 Central dashboard | Partly | Office home; no department performance or owner |
| 9 Assign people to departments, managers | Missing | No tables |
| 9 Multiple roles | Missing | `team_user` unique key |
| 9 Assign tasks, monitor work | Exists | Step assignee, `NextSteps`, `Progress` |
| 9 Approval authority | Partly | Owner and admin only |
| 9 Confidentiality | Partly | Three audiences |

### Five biggest technical risks
1. **Permissions.** Approval and visibility rest on one company-wide role in `ProcessAccess`, goals, the feed and the notices. A department layer added only to pages would leak processes, goals and figures.
2. **Duplicate ownership with Dot.HR.** HR owns employees, and its `Position` model already has free-text `department` (local copy of its `origin/main`). Ownership must be settled first. InfoDot members are also not the same as employees.
3. **Competing vocabularies.** 20 functions, 5 office rooms, 10 catalogue categories (`app/Support/PlatformCategories.php:11`), 3 stages, 6 levels, 3 size fields. Departments need one map, not another list.
4. **Thin, delayed platform data.** Items are capped at 100 per report and carry no department. Shared platforms (Docs, Files, Tasks) cannot be split by department without changing the contract and each platform.
5. **Rollout and page weight.** Switches are all-or-nothing, and home already runs many queries under a query budget. Existing processes with free-text categories also need careful mapping.

### Could not determine
- Which switches and environment values are on in production; rows register as `development` and `.env.example` has Connect off.
- How many templates are published; files load as `in_review`, and "112 published" comes from documents.
- Which platforms report today; the matrix dates from 10 December.
- Whether Dot.HR's current remote differs from the local copy.
- How many businesses filled in size or stage.
- Tests were not run.

## Dot platforms as InfoDot departments: read-only audit

**Read from:** each default branch as last fetched locally (I did not fetch). Finance b38fa06 (16 Dec 2026), HR 185889d (12), Engage 69f6ed2 (11), Assets 2dd8117 (14), Projects 9c3f5a0 (13), Tasks 0f6977f (14), docs 50f81aa (24), Sheet a161a46 (14), Forms c460c9b (14), Files 9fb0803 (23), Notify e5c007b (14), Analytics a2ba158 (23), Design 37bc46c (15), Press a050b82 (14), Agents 24b244c (23), InfoDot c4073482 (25). Several checkouts sit on other branches; paths below refer to these commits. Findings come from code and schema; no app was run.

### Headlines
1. **Engage is not a CRM or helpdesk.** It does agreements, negotiation, signing and meetings (`app/Enums/EngagementKind.php:7-18`, `routes/engage.php`). It has no customers, pipeline, quotes or tickets.
2. **No platform has purchase requisitions, purchase orders or goods receipt.**
3. **Nobody calculates pay.** HR holds no salary by design (`app/Services/Hr/PayrollInputs.php`).
4. **InfoDot already groups platforms into five "departments"** (`app/Services/Workspace/Office.php:26`), as a constant. It has no assignable departments or department managers.

### Shared server-to-server layer (Dot Connect)
**Platform side:** `packages/dot-connect/routes/connect.php:13-22` gives `/api/connect/v1/` events, health, summary, records, open, work and work/status. Without `DOTCONNECT_ENABLED` (default false) all answer 404.

**InfoDot side**
- Off unless `CONNECT_ENABLED` (`config/connect.php:17`).
- Work goes only to platforms in `CONNECT_WORK_PLATFORMS` (line 172, empty by default).
- Form starts need `CONNECT_FORM_STARTS` (306).
- Events need `CONNECT_EVENT_PLATFORMS` (162).

**Two separate data channels**
- **Pull summary:** InfoDot has no `summary.read` grant. Only Brains and Analytics do (65-79).
- **Hourly push:** platforms post items and figures to InfoDot's `/connect/v1/activity`. It keeps at most six figures per platform (`PlatformActivityFeed.php:38`). This feeds the Office page.

**Template and action links:** `app/Support/Processes/PlatformActions.php` has 55: Sheet 17, docs 14, Forms 9, Finance 3, HR 3, Projects 3, Files 2, Tasks 2, Design 1, Press 1. Engage, Assets, Analytics and Agents have none.

**Tenant model everywhere:** one team per InfoDot company (`infodot_team_uuid`), with admin/editor/viewer roles unless noted.

### Per platform

| Platform | Working features | To InfoDot | Roles, approvals | Missing |
|---|---|---|---|---|
| **Finance** | Quotes, invoices, credit notes, receivables, reminders, recurring (`routes/sales.php`); bills, suppliers, claims, payment runs (`routes/purchases.php`); budgets, forecasts, scenarios (`routes/planning.php`); ledger, bank, VAT, EMP201 | **Summary** (`FinanceSummary.php:71-86`): cash, owed by customers and to suppliers, overdue counts, items awaiting approval, tax deadlines. **Work** (`InfoDotWork.php:40-42`): claim, invoice, bill. **Activity** hourly | 6 roles. Approval policies and spend limits cover expense, bill, payment, journal, invoice, period close, budget (`ApprovalSubject.php:8-14`). Departments only as reporting dimensions | Requisitions, POs, stock (only a 1350 Inventory account, `ChartTemplates.php:75`), pay calculation |
| **HR** | Records, leave, attendance, shifts, timesheets, vacancies to offers, onboarding and offboarding, reviews, goals, training, cases, contractors, payroll inputs (`routes/web.php`) | **Summary** (`HrSummary.php:46-57`): people, on leave, leave waiting, vacancies, applications, certificates, open checklist tasks. **Work:** onboarding, offboarding (`LifecycleChecklist.php:33`). **Activity** also says who is away | Admin, manager, plus recruiter, hiring manager, supervisor and employee-relations grants (`HrGrant.php:29-32`). Admin decides leave | No `manager_id` on employees, so no reporting line. Department is free text on the position (`Position.php:24`). No pay |
| **Engage** | Parties, documents, amendments, approvals, e-signature, meetings, contract templates | Activity only: open engagements, signatures, changes, expiring. No summary or work receiver | Participant roles; document approvals (`routes/engage.php:93`) | CRM, tickets, start-from-InfoDot |
| **Assets** | Register with supplier, PO number, warranty, custodian, department; movements, disposals, maintenance, support calls with SLAs, incidents, problems, changes, vendor SLA contracts | Activity only. Own token API (`routes/api.php`) | 12 roles including department manager (`Role.php:15-26`). Real departments table. Asset, movement, disposal and change approvals | Customer-facing support, software licences, consumable stock, summary or work receiver |
| **Projects** | Schedules, gates, risks, issues, decisions, budgets, costs, time, portfolios | **Summary** (`ProjectsSummary.php:46-55`): open, late, on hold, awaiting closure, tasks, live risks. **Work:** 10 kinds | Manager/member/viewer per project; closure approval | No Finance link found; company-level risk register |
| **Tasks** | Boards, rules, approvals, recurrence, reports | **Summary** (`TasksSummary.php:38-46`): open, overdue, due, unassigned, mine, done. **Work:** a task | Named approver per task | Department, except as a custom field |
| **Forms** | Builder, submissions, approval chain (5 steps, 5 people each) | **Summary** (`FormsSummary.php:37-45`): forms and response counts. **Work:** form templates. Can start an InfoDot process, sending a reference and never the answers | Per-form roles | Turning a submission into a Finance or CRM record |
| **docs / Sheet / Files** | Documents and templates; workbooks and approval; storage and sharing | docs and Sheet: summary and work. Files: summary (count, bytes, last change) and document read/write | docs: `final` state. Sheet: workbook approval | Policy register with review dates (none found) |
| **Analytics** | Dashboards, metrics, alerts, signed snapshot ingest | Activity; platforms panel behind `ANALYTICS_BUSINESS_PLATFORMS` | Standard | Department scorecards |
| **Notify** | Rules, templates, delivery log | Event catalogue covers Tasks, InfoDot, Sheet, Projects, HR, Auction, Ehail | Standard | No Engage, Assets or Finance events in the catalogue. Finance has its own Notify client |
| **Design / Press** | Brand kits, templates, reviews / decks, deck reviews | Activity only | Standard | Campaign calendar |
| **Agents** | Agents, workflows, social campaigns, leads, conversations; lead stages at `LeadPipeline.php:50` | Activity only | Departments table with head and budget | Leads reach no other Dot platform |

### (a) Departments to platforms

"Template only" means a blank form or workbook, not a working function.

| Department | Covered by | Clear gaps |
|---|---|---|
| A Executive | InfoDot goals, processes, Office; Analytics; Finance forecasts | Company risk register, governance records, department targets |
| B Administration | docs, Files, Tasks, InfoDot bookings | Correspondence register, retention-led records register |
| C Finance | Finance: strong | Pay calculation; stock valuation |
| D HR | HR: strong | Reporting lines, department managers, hiring-request approval (not found), pay |
| E Sales | Finance customers and quotes; InfoDot enquiry inbox; Engage proposals and signing; docs proposals | **Pipeline and CRM** (only Agents' social leads), sales targets, online quote acceptance |
| F Marketing | Design, Press, Projects campaign plan, Agents social | Campaign budget and results, email campaigns, lead source |
| G Operations | Tasks, Projects, InfoDot process runs, Assets maintenance | Quality control and production are **template only** |
| H Procurement | Finance suppliers and bills; Engage supplier agreements | **Requisition (Forms template only), PO (none), goods receipt (none), stock (Sheet template only), supplier performance (none)** |
| I Customer service | InfoDot enquiry inbox with status, assignee and follow-up date; Forms complaint form | Customer tickets with SLAs, satisfaction tracking |
| J IT | Assets: strong register, support calls, changes | Software licences, access register |
| K Legal, risk | Engage agreements; Assets vendor contracts; HR cases; Projects risks | **One contract register, one company risk register** (Sheet template only), compliance calendar beyond tax |
| L Projects | Projects: strong | Posting project cost to Finance |
| M R&D | Projects launch template, Analytics, Forms | Ideas and experiment register |

**Approvals:** at least eight separate engines (Finance, HR, Engage, Assets, Projects, Tasks, Forms, Sheet, plus Agents). Finance, HR, Engage and Assets report waiting items to the Office, but a decision happens on each platform. There is no shared approval inbox or authority matrix.

**Stock:** the only real stock ledger is Emall's seller stock (`2026_11_09_100100_create_variants_and_stock_movements.php:55`), tied to shop products.

### (b) Cross-department flows

| Flow | Today | Missing |
|---|---|---|
| **Sales → Finance** | **Works, but wholly inside Finance.** An issued quote converts to a draft invoice once only (`DocumentLifecycle.php:155`, `routes/sales.php:46`), then issue, payment and ledger. InfoDot can also request an invoice as a process step | Customer cannot accept online: the shared page only shows and downloads, and staff record the answer (`sales.php:47`). Nothing passes from an Engage proposal or InfoDot enquiry to a Finance quote |
| **HR → Finance** | **Does not flow.** HR exports a CSV and signs off inputs (`PayrollController.php`). Finance has a signed receiver at `/api/tax/payroll-import` (`routes/tax.php:90`), which answers 503 without `FINANCE_PAYROLL_IMPORT_SECRET`. Its own comment says no sender exists (`PayrollImport.php`) | A pay calculator. Wiring HR to that endpoint is not enough: it needs gross, PAYE, UIF and SDL, which HR lacks. HR contractor invoices do not become Finance bills |
| **Procurement → Finance** | **Second half only.** Supplier, bill, approval, payment run. InfoDot can request a bill as a step | Requisition, approval against budget, PO, receipt, three-way match. A Forms purchase request can be approved and can start an InfoDot process, but the answers are not passed on |
| **Marketing → Sales** | **Does not flow.** Forms can send submissions to an outside webhook (`FormSubmissionIntegrationDispatcher.php`). Agents holds social leads | A pipeline to receive leads, source tracking, conversion feedback |
| **Operations → Procurement** | **Does not flow.** Only an InfoDot process run, or an Assets work order inside Assets | Shared request record, sourcing, delivery tracking, receipt confirmation |

One related live path in code: Emall sales into Finance (`/api/integrations/emall/sales`), off without `FINANCE_EMALL_SECRET`. I did not confirm Emall's sender.

### (c) Duplicates needing one owner

InfoDot already declares owners in `config/connect.php:324` (`owns`): customers and suppliers to Finance, employees to HR, agreements to Engage, companies and roles to InfoDot. It names no owner for departments, assets, contracts as a register, risks, leads, tickets, stock or approvals.

| Function | Where it exists | Suggested owner |
|---|---|---|
| Departments | Assets table, Agents table, HR text, Finance dimension, InfoDot constant; none linked | **InfoDot**, published through the Connect context; platforms hold references |
| Company roles and managers | InfoDot roles, HR, Finance and Assets local roles | InfoDot |
| Approvals | Eight or more engines | Keep decisions local; InfoDot owns the inbox and authority matrix |
| Contracts | Engage, Assets `sla_contracts`, HR documents | Engage |
| Suppliers and customers | Finance parties, Assets supplier text, InfoDot enquiries, Agents leads | Finance for trading parties; new CRM for prospects |
| Timesheets | HR, Projects, Assets | HR for pay; others for costing |
| Budgets | Finance, Projects, HR training, Sheet templates | Finance |
| Risks | Projects, Sheet template | New company register, linked to Projects |
| Tasks | Tasks, Projects, HR checklists, InfoDot steps | Tasks for general work |
| Support calls | Assets, InfoDot enquiries, HR requests | Assets for internal IT; InfoDot inbox (or a new desk) for customers |

**Suggested build order (my judgement):** roles and departments in InfoDot; summary and work receivers for Engage and Assets, plus a `summary.read` grant for InfoDot; requisitions, POs and receipts in Finance; a pipeline (new module, Engage is the nearest home); then stock and payroll, where buying or partnering may be better for payroll.

### Could not determine
- Which switches are on in production. I report code defaults only.
- Dot.Brain and Dot.Brains internals; I read only InfoDot's side.
- Whether Agents' social leads and departments work end to end.
- Exactly which Tasks features are gated by its `FeatureSwitch`.
- Pulse: its trunk is dated 10 Aug 2026 with newer branches unmerged, so I left it out.
- Absences rest on searches of tables, routes and key terms, not a full reading of every file.
