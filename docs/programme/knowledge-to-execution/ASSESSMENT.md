# Knowledge to execution: assessment and roadmap

Owner brief: `~/Dot/briefs/INFODOT_KNOWLEDGE_TO_EXECUTION.md`, received 2026-12-08.

This document is the assessment and phased roadmap the brief asks for before any build. It was written from the code on each repository's default branch on 2026-12-08 (InfoDot `746524b3`; Tasks `d48aa40`, Projects `e82de9c`, Forms `ed43a1b`, Notify `333ec9e`, Engage `860a262`, Files `585efdd`, Sheet `06f9a1a`, Finance `dba4064`, HR `26a9be4`, Analytics `d13be7f` on `feature/ecosystem-sso`, Brain `a09ee20`, Agents `a503627`). Nothing has been built.

## 1. The short version

- **InfoDot already holds most of the Discover stage and part of Structure.** Solutions are ordered steps with versions and an approval flow. Packs, starter kits, the journey and the getting-started list are process-like. Nothing is named, stored or run as a business process.
- **The Execute stage has almost nothing to stand on today.** Connect (R-81) carries identity, membership and company changes from InfoDot to the platforms. It has no route on any platform that creates work. Of the platforms the brief names, only Dot.Files accepts a record from outside (documents, versions, links). Tasks, Projects, Forms, HR, Finance, Engage and Analytics have no route another platform can call to create or read their records. No platform tells InfoDot when work is finished.
- **Dot.Brain is not an assistant.** It is a set of scheduled operations services with no inbound door and no text generation for users. Dot.Agents is the platform that runs language models for businesses.
- **So the order matters.** The first build has to stand on InfoDot alone: a process a business can define, approve, run as a checklist with owners and dates, and look back on. Each Dot platform then joins the process one at a time, once it can accept work from InfoDot and report back. That second part needs new code in each platform, through the Connect package.

## 2. What exists in InfoDot

### Knowledge (Discover)

| What | Where | Process-relevant facts |
|---|---|---|
| Solutions | `solutions`, `solutions_step` (`app/Models/Solutions.php`, `Steps.php`) | Ordered steps, each a heading and a body, with attachments. A `duration` and step count. No role, approval, time limit or KPI per step. Company-only or public (`visibility`). |
| Solution versions and improvements (R-16) | `solution_versions`, `solution_improvements` (`app/Services/Knowledge/ImprovementService.php`) | Full snapshot per version; proposals approved by the author under a row lock. This is the pattern a process version should copy. |
| "Tried it" confirmations | `solution_confirmations` | Industry, part applied, result, timeframe, would recommend. Evidence a process template worked for someone. |
| Knowledge library (R-14, R-77) | 61 markdown files in `database/knowledge/stage-1..4`, loaded as solutions by `KnowledgeSeeder`; `library_entries` | Curated, source-checked content. Natural first source for process templates. |
| Topics, questions, answers, seminars | `topics`, `questions`, `answers`, `seminars` | Discovery only. |

### Process-like features (part of Structure)

| What | Where | Facts |
|---|---|---|
| Business packs (R-76) | `business_packs`, `app/Services/Earn/PackReview.php` | Global, reviewed and published by a moderator or a platform admin with two-factor, versioned. Steps are "Step N:" lines in a text column. Ticks live in the browser only. |
| Starter kits | `starter_kits`, `app/Services/Earn/StarterKits.php` | The only server-side checklist a business ticks. InfoDot's own steps tick themselves from real data; platform steps open the platform and are ticked by hand. The code states that nothing is created on another platform. |
| Journey | `config/journey.php`, `app/Services/Journey/Journey.php` | Stages worked out from facts in the database; can be set aside. |
| Getting started | `app/Support/GettingStarted.php` | Five computed steps. |
| Platform recommendations | `app/Services/Platforms/PlatformRecommendations.php`, `config/platform_recommendations.php` | Rules engine using industry, objectives, stage, size band and member count. The pattern for process recommendations. |

Nothing named process, procedure, playbook, SOP, workflow, routine or task exists in InfoDot.

### What InfoDot knows about a business (for recommendations)

`TeamProfile`: industry, category, business type, products and services, size band, stage, objectives, challenges, offering, location. `teams.industry` uses `config/industries.php`. There is no employee count, only a size band and the number of InfoDot members. Platforms held: `platform_entitlements`, `team_licences`.

### Permissions and audit

Team roles: owner, admin, manager, member (plus a legacy editor). `TeamPolicy` gives profile changes to the owner and administrators. Audit tables exist per area (`business_profile_events`, `content_changes`, `moderation_actions`, and others). A process would follow the same pattern: its own events table, written on every change.

### AI

No language model is called anywhere in InfoDot. The library's recommendations come from Dot.Brain's rules engine through Dot.Memory, and a moderator decides each one.

## 3. What each platform can do for a process today

"Create" means another platform can make a record there through a route; "Report" means it tells someone when something is done.

| Platform | Useful features already there | Create from outside | Read from outside | Report when done |
|---|---|---|---|---|
| Dot.Tasks | Tasks with one assignee, due dates, subtasks, checklists, recurrence, templates, approvals, automation rules | No | No | No (assigned, due soon, escalated, mentioned go to Notify as notices) |
| Dot.Projects | Projects, tasks, milestones, stage gates with approvers, change requests, templates, automation | No | No | No |
| Dot.Forms | Forms, templates, submissions with status, assignee and approve or reject | No | No | Partly: `form.submitted` to a webhook a person types in and an approver approves |
| Dot.Notify | Rules, templates, channels, schedules | Yes: `POST /api/ingest/events`, per-platform shared secret; InfoDot has no secret set in the example settings | No | No |
| Dot.Engage | Agreements, approvals, e-signing, meetings | No | No | No |
| Dot.Files | Documents, versions, links to records elsewhere | Yes: `/api/connect/v1/documents` with a person pass (create, new version, link) | Yes | No |
| Dot.Sheet | 15 templates (task tracker, incident register and others), workbook approval | No | Partly: workbook list, one tab as CSV | No |
| Dot.Finance | Expense claims, an approvals engine with limits and separation of duties | No | No (Connect summary answers 501) | No |
| Dot.HR | Onboarding and offboarding checklists with owners and due dates, leave approval, policies people must acknowledge | No | No | No |
| Dot.Analytics | A fixed catalogue of daily figures pushed by platforms | Only catalogued platforms, per-platform secret; no custom measures | No (API tokens cannot be issued) | No |
| Dot.Brain | Operations monitoring | No inbound door | No | No |
| Dot.Agents | Language-model agents, workflows, approvals of agent actions | Yes, with an organisation API key a person creates by hand | Yes, the same key | No |

Three facts behind the table:

1. **Connect has no "do work" route.** The shared package gives every platform `events` (InfoDot tells the platform), `health`, `summary`, `records` and `open`. Only Files and Sheet answer `summary`, `records` and `open`; the others answer 501.
2. **InfoDot is not a caller.** `config/connect.php` lists Sheet, Finance and Analytics as callers. InfoDot signs passes but no InfoDot code calls a platform's data routes.
3. **People exist on a platform only after they sign in once.** Tasks, for example, cannot assign work to someone who has never opened Dot.Tasks.

## 4. Architecture

### Where a process lives

**In InfoDot.** No platform owns "how this business does things", the ownership matrix in `config/connect.php` gives it to nobody, and InfoDot already holds the business, its people, its roles and the knowledge a process comes from. Each platform stays the authority for its own records: a task stays in Tasks, a form in Forms, a document in Files. InfoDot keeps a reference to them (platform, uuid, label, status), never a copy.

### Progressive complexity

One process can run at three levels, and the business chooses per step:

1. **Documented:** the procedure is written down, approved and versioned. Nothing runs.
2. **Checklist:** each time the process starts, InfoDot creates a run with the steps, an owner and a due date for each, and records who did what and when. People tick steps in InfoDot. This is the level most small businesses need, and it duplicates no platform: it has no comments, attachments, boards or recurrence, which stay in Dot.Tasks.
3. **Connected:** a step hands its work to a Dot platform (a task in Tasks, a checklist in HR, a form in Forms, a notice through Notify), and the step closes when the platform reports the work done.

A step offers level 3 only for a platform that has passed the integration tests in section 6. A platform that cannot accept work is never shown as an option, so there are no placeholder buttons.

### Data model (InfoDot)

- `business_processes`: team, uuid, name, purpose, trigger, category, owner (a person), status (draft, approved, retired), review interval and next review date, current version, source (a solution, a template, or written from scratch).
- `business_process_versions`: the full snapshot of one version (steps with title, instructions, responsible role or person, due after N days, needs approval, documents, chosen tool; expected outcome; measures), change summary, drafted by, approved by and when. An approved version is never edited: a change makes the next version, as solution versions do today.
- `process_runs` and `process_run_steps`: one run per time the process is used, pinned to the version it started from; per step the assignee, due date, done by and when, approval by and when, and for a connected step the platform, its record uuid and last known status.
- `process_templates`: the curated library, global, reviewed and published the way business packs are.
- `business_process_events`: every change and decision, with who and when.

Permissions (proposed): owner and administrators approve, publish and retire; managers draft and start runs; members see approved processes and work the steps assigned to them. A draft is visible to its author and to those who may approve it.

### Execution contract (Connect package, version 0.4)

Added once to `packages/dot-connect`, then switched on per platform:

- `POST /api/connect/v1/work` on a platform: InfoDot asks it to create one piece of work (title, instructions, assignee by InfoDot person uuid, due date, checklist, and a source reference: InfoDot, process run step, uuid). Needs an on-behalf-of pass for the person starting the run, with a new scope `work.create`, and the platform applies that person's own permissions. Idempotent on the source reference.
- A new inbound route on InfoDot, `POST /api/connect/v1/work-updates`: the platform reports a status change (started, done, refused, cancelled) for work that carries an InfoDot source. Signed with the platform's service pass. Today events only flow from InfoDot to platforms; this is the first flow back.
- A platform that receives work for a person who has never signed in creates that person locally from InfoDot's person context, so work can be assigned before their first visit.
- `config/connect.php` gains InfoDot as a caller, one platform at a time.

### Monitoring

From the run and step records InfoDot already holds: runs started and finished, time to finish, steps overdue, the step where runs wait longest, approvals waiting, runs per person. This needs no other platform. Sending process measures to Dot.Analytics needs a change there (it accepts only fixed measures from listed platforms) and comes later.

### AI drafting

InfoDot calls no language model, and Dot.Brain cannot draft text for a user. Two routes are possible, and both need the owner's decision (section 8): give Dot.Agents a Connect door so InfoDot can ask it for a draft, or add a model provider to InfoDot itself. Either way an AI draft is only ever a draft: it is shown as such, and a person with the right role approves it.

## 5. Roadmap

Each phase is one or more pull requests, merged on green and deployed only on the owner's go, as for all InfoDot work. Each phase can stop where it is and still leave something a business can use.

### Phase 1: Processes in InfoDot (Structure, the checklist level)

**Scope**
- The data model in section 4, with the events table.
- A business's Processes page: list, create from scratch, edit a draft, approve, retire, version history with what changed and who approved it.
- "Make this a process" on any solution with steps: copies its steps into a draft process for the business, keeping a link to the solution.
- Start a run of an approved process; assign steps; tick steps; approval steps that only the named role can tick; overdue shown.
- Review reminders through InfoDot's existing notices when a review date passes.

**Depends on:** nothing outside InfoDot.

**Acceptance**
- A business owner turns a solution into a draft, edits it, approves it, starts a run, and the assigned member sees and ticks their step.
- An approved version cannot be changed; editing makes a new draft version.
- A member cannot approve, retire or edit an approved process; a person outside the business sees nothing.
- Every change and decision appears in the history with a name and time.

**Risks:** overlap with starter kits and the journey (kept separate in this phase, decided in section 8); building too much (no comments, files or recurrence in InfoDot).

**Tests:** feature tests for each role and each state change, version immutability, a run pinned to its version, cross-business isolation; browser check at three widths; the design skills and the Impeccable detector on every new view.

### Phase 2: The process library (Structure, templates)

**Scope**
- `process_templates` with the same draft, review and publish rules as business packs.
- A first set of templates written from the existing knowledge library and packs, each with the brief's ten parts and a maturity level (getting started, growing, established). Only true content, source-checked like the library; no invented figures.
- Browse by business function and maturity; adopt a template as a draft process.

**Depends on:** Phase 1.

**Acceptance:** a template can be adopted, edited and approved by a business without changing the template; an unpublished template is invisible; every published template names its sources.

**Risks:** content quality; a long list that overwhelms (the library shows a short list first, by maturity).

**Tests:** review and publish permissions; adoption copies, never links; content checks like the library seeder's.

### Phase 3: Execution, one platform at a time

**Scope**
- The Connect 0.4 contract in section 4, built once in the package and InfoDot.
- **Dot.Tasks first:** create a task for a step (assignee, due date, checklist), report done back. Tasks has assignees, due dates, checklists and approvals already.
- **Dot.Notify second:** reminders and overdue notices through its existing ingest door, once InfoDot has an ingest secret.
- **Dot.Files third:** a process's approved version saved as a procedure document in the library, linked back (Files already accepts this).
- Then, each on its own: Dot.HR (onboarding and offboarding checklists already exist), Dot.Forms (a form submission starts a run), Dot.Finance (an expense or approval step).

**Depends on:** Phase 1; new code in each platform's own repository; the owner's go per platform to merge, deploy and switch on.

**Acceptance per platform:** a step handed to the platform creates exactly one record there even if sent twice; the record shows where it came from; finishing it there closes the step in InfoDot within a minute; a person without the right role on that platform is refused there and the step says so; switching the platform off returns the step to the checklist level with nothing lost.

**Risks:** the platform's own users must exist (solved by creating them from person context); failures between platforms (handled by retries and a visible "could not reach" state, never a silent loss); cron limits (the essential-only cron must carry the retry job, as Connect's outbox does).

**Tests:** contract tests in the package against each platform's real routes (as `PackageContractTest` does today); feature tests on both sides; a browser check of the full journey once per platform.

### Phase 4: Monitoring and improvement

**Scope**
- Per process: runs, time to finish against the target, overdue steps, the slowest step, approvals waiting.
- Reviews: a due review shows what happened since the last version; the owner records the outcome and, if needed, starts a new version.
- Feedback on a step from the people who work it, kept with the version.
- Later, after a change in Dot.Analytics: process measures sent there as custom figures.

**Depends on:** Phases 1 and 3 for figures worth showing.

**Acceptance:** figures match the run records exactly; nobody sees another business's figures; a member sees only their own steps' figures unless their role allows more.

### Phase 5: Recommendations and assisted drafting

**Scope**
- "Your next process": one to three recommendations from the business's industry, stage, size band, objectives, challenges, platforms held and the processes it already has, using the rules-engine pattern of `PlatformRecommendations`. Never a long list.
- Describe-what-you-want drafting, through the route the owner chooses in section 8. Always a draft, always labelled, never published without a person's approval.

**Depends on:** Phase 2's templates; the owner's AI decision.

**Acceptance:** a recommendation always says why it was made; dismissing one keeps it away; an AI draft cannot be approved by the system or by a role that could not approve a hand-written one.

## 6. Safeguards carried through every phase

- Nothing is shown as connected until the integration tests for that platform pass on live.
- No platform's records are copied into InfoDot; only references and statuses.
- No existing data is changed. Starter kits, packs, the journey and solutions keep working as they do.
- An AI draft is never published or enforced without a person's approval.
- Each phase is small, tested, and reversible by switching it off.

## 7. What I could not check

- Host settings: whether each platform's Connect switch and the HMAC secrets for Notify and Analytics are set (the R-81 record says Connect is on for every platform since 2026-12-08).
- Signed-in screens on any platform.

## 8. Decisions needed from the owner

1. **Where processes live.** Recommended: in InfoDot, with each platform keeping its own records (section 4).
2. **The first build.** Recommended: Phase 1 on InfoDot alone, then Phase 2, before any platform work. The alternative is to start Phase 3's package contract in parallel, which touches every platform and is the riskiest part.
3. **First platform to run work.** Recommended: Dot.Tasks, then Notify, then Files.
4. **Who may approve a process.** Recommended: owner and administrators approve and retire; managers draft and start runs; members work their steps.
5. **Starter kits and the journey.** Recommended: leave both as they are in Phase 1, and decide in Phase 2 whether a starter kit becomes a process template.
6. **Who writes the first templates.** Recommended: I draft them from the existing library and packs, and each goes through the same moderator review as a pack before it is published.
7. **AI drafting (Phase 5 only).** Dot.Agents gains a Connect door so InfoDot can ask it for a draft (no new provider; uses the one Agents already has), or InfoDot gets its own model provider (a new dependency and a new outside service that receives what people type). Recommended: Dot.Agents, decided when Phase 5 starts.

## 9. Decisions taken

Owner, 2026-12-08 ("Yes, start Phase 1", answering whether to go with the recommendations on all seven): all seven recommendations in section 8 are taken. Processes live in InfoDot; Phase 1 on InfoDot alone, then Phase 2; Tasks, Notify, Files are the first platforms; owner and administrators approve and retire, managers draft and start runs, members work their steps; starter kits and the journey stay as they are; I draft the first templates and each goes through moderator review; AI drafting goes through Dot.Agents, confirmed when Phase 5 starts.
