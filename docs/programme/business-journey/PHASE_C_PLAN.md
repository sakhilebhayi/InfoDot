# Phase C plan: the business journey on the business desk

Status: proposal for the owner's approval, 9 December 2026. Nothing here is built.

This plan replaces the Phase C section of `ROADMAP.md`. It merges three things:

- Phase C of the roadmap (the Start / Manage / Grow journey that replaces the nine-stage R-78 journey);
- `~/Dot/briefs/INFODOT_GUIDED_PROCESS_JOURNEY.md` (received 9 December 2026);
- the journey and "Your Next Steps" parts of `~/Dot/briefs/INFODOT_BUSINESS_WORKSPACE.md` (received 9 December 2026).

The rest of the workspace brief (the cross-platform activity centre, role-aware views and solutions for signed-in people only) is placed in later phases at the end of this document.

## 1. Where things stand

The process library is written: 112 templates in code (38 Start, 46 Manage, 28 Grow), every step marked Essential, Structured or Advanced. 81 are live in the moderator queue; 31 more wait for the held deploy. **None is published yet.** The journey can only show published templates, so moderation has to start before Phase C can be switched on.

What the audit found in the code (origin/main, 9 December 2026):

| Area | Today | File |
|---|---|---|
| Signed-in home | `/home` is the desk. Plain Blade: welcome, the R-78 journey panel, company summary, getting started, questions waiting, recent solutions, people. No activity feed. | `HomeController.php`, `home.blade.php` |
| Which company | The header uses the current company; the journey uses "the company you own or run", which can differ for a manager or member. | `HomeController.php:26`, `GettingStarted::managedBusiness()` |
| R-78 journey | Nine stages worked out from facts; set-aside stages in `journey_skips`; hourly journey emails; persona tests. | `app/Services/Journey/*`, `config/journey.php` |
| Processes | Draft, approve, run. A step can only be ticked inside a run of an approved process. "Done" is just a date: no "not applicable", no "awaiting approval", no evidence. | `ProcessService.php`, `process_run_steps` |
| Platform completion | Tasks, HR and Finance report a step done through `/api/connect/v1/work-updates`, which ticks the step. That is the only verified path. | `StepWork.php` |
| Links to platforms | `/go/{platform}?redirect=&company=` signs the person in and opens a page in the right company. There is no list of which page does what, and template steps carry no tool or link. | `PlatformLaunchController.php`, `EcosystemHandoff.php` |
| Ask a question | `/questions/ask?question=&topic=` fills the title and topic. No description prefill, no link back to anything, and questions are company-only unless "publish" is ticked. | `QuestionsController.php:55-128` |
| Switches | Processes and the journey panel have no switch; they are always on. | |

## 2. The six levels

The guided journey brief asks for six levels. The library has three stages. They fit together: each level sits inside one stage, so nothing in the library is rebuilt.

| Level | Stage | What it holds (templates in the library today) |
|---|---|---|
| 1. Business foundations | Start | The idea, research, plan, legal structure, registration, name, tax and VAT decisions, licences, insurance (about 19) |
| 2. Setting up the business | Start | Bank account, bookkeeping, prices, quotes, enquiries, first customers, records, suppliers, premises, software, first policies, organisation chart (about 19) |
| 3. Running the business | Manage | Monthly close, VAT and tax returns, payroll, stock, orders, service jobs, complaints, customer records, equipment, data, continuity (about 29) |
| 4. Taking on and managing staff | Manage | Hiring, onboarding, leave, performance reviews, discipline, grievances, leavers, staff meetings, departments, appointing a manager (about 14) |
| 5. Improving performance | Manage and Grow | Management accounts, pipeline reviews, dashboards, yearly goals, risk register, fraud checks, SOPs, quality, keeping customers, automation (about 14) |
| 6. Expansion and long-term growth | Grow | New products and markets, tenders, investors, grants, exporting, partnerships, second location, succession, selling or closing, board meetings (about 17) |

Each template gets one level (a new column, set by a mapping file in code that a moderator can change). The numbers above are from a first pass over the 112 titles; the mapping file is part of the first build stage and comes to the owner with it.

Rules from the brief that this design keeps:

- **Levels guide, they do not lock.** A business can open a process from any level. The desk shows its current level first and the next level as "coming up".
- **The current level is worked out, not ticked.** It is the lowest level whose "do first" processes are not yet in place. The owner can change it.
- **What does not apply is left out.** A business with no staff does not see Level 4 hiring processes unless it says it plans to hire. A business can mark a whole process "not for us" with a reason, and it stops counting against progress.
- **Running businesses do not start at Level 1.** The setup check from the roadmap (in place, done informally, not yet) marks what already exists.

## 3. Completing steps: one process system

The roadmap rule is "one journey, one process system", so the journey uses the processes and runs that already exist instead of a second checklist.

**Recommended model:**

1. On the desk, "Start this process" turns the template into the company's own process at the chosen level (Essential, Structured or Advanced).
   - For an owner or admin it is approved at once as version 1, because they are the approvers anyway, and a run starts.
   - For a manager it becomes a draft and goes to the owner for approval, as today.
2. The person works through the run's steps on the desk. Ticking a step on the desk is the same as ticking it on the run page.
3. When the run finishes, the journey item counts as done, and the approved process is already the company's own procedure: it can be run again, reviewed, given an owner and, with Dot.Files on, kept as a document. A later change to the template never changes it.

Each run step gets a **state** instead of only a date:

| State | Meaning | How it is set |
|---|---|---|
| Not started / in progress | Nothing ticked yet | Default |
| Done | A person ticked it | The step's tick, as today |
| Verified on a platform | Tasks, HR, Finance (and later others) reported it done | `work-updates`, as today, now shown differently |
| Awaiting approval | A manager or member says it is done and the step needs the owner's sign-off | New: a tick on an approval step by someone who cannot approve |
| Not applicable | It does not apply to this company | New: owner, admin or manager, with a short reason |

Clicking a platform link never ticks a step. An optional link or note can be added as evidence, never required.

## 4. Links to the Dot platforms

- A small register in code lists, per platform, the actions that exist today and the page each opens, for example Finance "new invoice", Forms "new form", Tasks "new task", Files "upload". Every entry is checked against the live platform before it ships; nothing is listed that the platform cannot do.
- Template steps can name one action from the register. The desk shows it as "Create your first invoice in Dot.Finance" and opens it through `/go/{platform}`, so the person stays signed in and in the right company.
- If the company does not hold that platform, the step says so and offers the existing activation page instead of a dead button.
- Where the platform already reports back (Tasks, HR, Finance), the step can be verified. Elsewhere the person confirms it on return.
- Adding actions to all 112 templates is moderation work, done a batch at a time after the register exists; templates without actions still work.

## 5. "I'm stuck, ask other businesses"

- Every step on the desk has "I'm stuck". It opens the existing ask form with the title, topic and a short description already filled from the process and step; the person edits everything before posting.
- The question records which run step it came from, and the step shows a link to it. When answers arrive, the notification links back to the step.
- **Visibility:** asking other businesses only works if other businesses can see the question. The recommended default is "public" with a clear note, a preview of exactly what will be posted, and the company name never added automatically. The person can switch to company-only.
- Answers are shown as other businesses' experience, never as professional advice.

## 6. The desk

The journey moves onto `/home` as the first section after the welcome, replacing the R-78 panel:

- **Your business journey:** the current level, its processes with progress (for example "3 of 6 steps"), and one "Up next" step with its action, its platform link and "I'm stuck". Other levels are collapsed. Processes expand in place; the full run page stays for detail.
- **Your next steps** (from the workspace brief): at most five items, from three real sources: steps given to me (`my-steps`), approvals waiting for me, and the journey's next step. No generic suggestions.
- Everything else on Home stays where it is until the workspace phases.
- **Company:** the journey always follows the company selected in the header. Owners, admins and managers can start processes and mark steps not applicable; members see the journey and tick steps given to them.
- Design goes through the design skills inside The Yard, with the Impeccable check before the desk is called done. The brief's example layout is a starting point, not a card grid.

## 7. Moving off R-78

As the roadmap already decided:

- Journey emails and knowledge ordering point at the new levels.
- Set-aside stages carry over as "not for us" where they map to a level.
- Old journey routes redirect to the desk.
- R-78 code is removed only after the new journey's tests cover what R-78's tests cover (the persona, controls and mail tests).

## 8. Build stages

Each stage is one PR with tests, behind one switch (`journey_desk`, an InfoDot `platform_features` row) that stays off until the owner turns it on. Wording on each PR comes to the owner before merge.

| Stage | What ships | Visible to users? |
|---|---|---|
| C1 | Level column and the mapping of the 112 templates; step states (awaiting approval, not applicable, verified) on run steps; a setup check (stage, staff, what is in place) | No (admin and moderator views only) |
| C2 | The desk journey: current level, processes, steps, start a process from the desk, tick, not applicable, progress at journey, level and process | Behind the switch |
| C3 | The platform action register, step actions, activation hints, verification shown | Behind the switch |
| C4 | "I'm stuck": prefilled question, link both ways, notification back to the step | Behind the switch |
| C5 | "Your next steps" on the desk; R-78 emails, knowledge order and set-asides moved; R-78 retired once parity is shown | Owner switches on |

Tests follow the brief's twelve journeys (idea only, new business, sole proprietor, first customers, staff, departments, mature processes, many platforms, no platforms, stuck user, several companies, restricted member), carried over from `JourneyPersonasTest` where they overlap.

## 9. Later phases from the workspace brief

Not in Phase C, listed so nothing is lost:

- **Unified activity and notifications centre.** R-81 only sends events out from InfoDot; platforms do not yet send activity in. This needs an inbound event endpoint on InfoDot and a sender on each platform, one platform at a time. Its own phase after Phase D.
- **Role-aware desk views** (owner, manager, employee, finance). Built on the existing roles once there is activity to show.
- **Solutions for signed-in people only.** This reverses the public solutions pages (#439) and their search traffic. It needs the owner's decision before any work.

## 10. What needs the owner

1. Approve the six levels inside the three stages (section 2).
2. Approve the completion model: the journey runs on the existing processes and runs, with owners' processes approved at once (section 3).
3. Choose the default visibility of "I'm stuck" questions (section 5).
4. Start moderating published templates, or name a reviewer: the journey shows nothing until templates are published.
