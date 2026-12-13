# Business journey: merged roadmap

Status: proposal for the owner's approval, 9 December 2026. Nothing in this document is built yet.

Briefs merged here:

- `~/Dot/briefs/INFODOT_BUSINESS_JOURNEY.md` (the Start / Manage / Grow journey, received 8 December 2026).
- `~/Dot/briefs/INFODOT_KNOWLEDGE_TO_EXECUTION.md` (processes run on the Dot platforms, phases 1 to 3 live). Its assessment is `docs/programme/knowledge-to-execution/ASSESSMENT.md`.

From here on, this is the single roadmap for both. Knowledge-to-execution phases 4 and 5 are folded into phases E and F below.

## 1. Owner decisions (9 December 2026)

| Question | Decision |
|---|---|
| The existing nine-stage journey (R-78) | **Replace it** with a Start / Manage / Grow journey built on processes. What still works (journey emails, knowledge ordering, set-aside steps) moves across, then R-78 is retired. |
| Essential, Structured and Advanced | **One process, layered.** Each step is marked with the lowest level it belongs to. A business picks its level and can move up later without starting again. |
| Measuring goals | **By hand first, data later.** A goal has a target and a date, and the business records its own progress. InfoDot adds what it already knows. Platform figures are added later, one platform at a time. |
| Library size before launch | **The full catalogue, more than 100 templates**, across Start, Manage and Grow. |
| Order | **Foundation first:** process shape, then library, journey, recommendations, goals, and monitoring and intelligence. Platform connections are added where the journey first needs them. |

## 2. What already exists (origin/main 53f6d1f6)

| Area | What is there | Where |
|---|---|---|
| Processes | Draft, approve and retire, with versions. An approved version is never edited. Runs pin a version. Steps can be assigned, have due dates, and an approval step stays in InfoDot. Reviews are reminded. Every action is recorded. | `app/Services/Processes/ProcessService.php`, `ProcessAccess.php`, tables `business_processes*`, `process_runs`, `process_run_steps` |
| Process fields | name, purpose, trigger, expected outcome, measures (free text), review period. Each step has instructions, what it needs, a role, due days, an approval flag and an optional tool. | `business_process_versions` |
| Templates | 12 drafted, all waiting in the review queue. Tagged with 19 business functions and 3 maturity values. Moderators publish them; a business copies one into a draft. | `process_templates`, `database/processes/templates_batch1_*.php` |
| Running steps on the platforms | Dot.Tasks (a task per step) and Dot.HR (onboarding and offboarding checklists) use work contract 0.4. Dot.Notify sends reminders. Dot.Files keeps approved procedures as documents. Status comes back through `/api/connect/v1/work-updates`, with a sync every minute. | `app/Services/Processes/StepWork.php`, `StepNotices`, `ProcessDocuments` |
| Not merged | Dot.Forms: a form submission starts a run. Built and tested on branch `k2e/p3-forms` (5de71af7). | |
| Not started | Dot.Finance connection; process monitoring; recommendations; AI drafting. | |
| Journey (R-78) | Nine stages worked out from facts in the database: account, profile, discovery, planning, tools, operations, customers, revenue, growth. One "next action" on Home, set-aside steps, journey emails and 14 knowledge topics. No link to processes. | `config/journey.php`, `app/Services/Journey/*`, `JourneyMailer` |
| Other guidance | Getting started (five steps on Home); company setup (`/onboarding/business`, `/onboarding/recommendations`); starter kits built from business packs (kept separate from processes). | `GettingStarted.php`, `StarterKits.php` |
| What InfoDot knows about a business | Industry (12 keys), business type, stage (idea, starting, running, growing, established), offering, challenges (11 keys), objectives (fixed list), products and services (free text), platforms held. Size is stored twice and the two fields disagree (`size` and `size_band`). There is no employee count and no business model. | `team_profiles`, `teams.industry` |
| Recommendations | Platforms only: `PlatformRecommendations`, the onboarding recommender, and the growth "next steps". Nothing recommends a process. | |
| Measures | Only a count of open runs. Nothing is read back from the platforms except step status. | |

Of the 17 fields the brief wants on every process, 6 exist (name, purpose, outcome, trigger, steps, review), 8 partly exist, and 3 are missing (prerequisites, common mistakes, completion criteria). Several fields that partly exist live only on the template and are lost when a business adopts it (resources, documents, Dot tools, who is involved).

## 3. Principles that hold in every phase

- One journey, one process system. Nothing is built twice in InfoDot, and nothing is built in InfoDot that a Dot platform already does.
- The process guides the work; the platforms do it. A step goes to a platform only when that platform is on, the business holds it, and the connection is tested. There are no placeholder buttons.
- Existing permissions decide who can act: owners and admins approve, managers draft and start, members work their own steps. Checks happen on the server. Every change is recorded, and approved versions never change.
- Plain language for people without management training. No promise that a process will achieve a result.
- When InfoDot lacks information, it asks the user. It never guesses.
- Design work goes through the design skills inside The Yard, and the Impeccable check runs before a page is called done.
- New public wording needs the owner's approval before merge. Each merge and each deploy needs the owner's go. InfoDot's `main` is protected.
- Small stages, each with regression tests, behind a switch until the owner turns it on.

## 4. Phases

### Phase A: the full process shape and layered levels

**Scope.** Give every process and template all 17 fields, add the Essential / Structured / Advanced levels, and tag templates by lifecycle stage.

**Functionality.**
- New fields on a process version and on a template:
  - prerequisites;
  - required information (overall, alongside each step's "needs");
  - resources;
  - responsibilities (who is involved);
  - approvers (which role approves, not always owner or admin);
  - expected overall duration;
  - supporting documents and templates;
  - recommended Dot platforms (platform keys from the registry, not free text);
  - success indicators (a list, each with a name, a unit and how it is measured);
  - common mistakes;
  - completion criteria.
- When a business adopts a template, every field is copied into its process. Today resources, documents and tools are lost on adoption.
- Each step is marked with the lowest level it belongs to. A process records the level the business chose and shows only the steps up to that level. Moving up or down creates a new draft version, so approved versions stay unchanged.
- Templates get a lifecycle stage (Start, Manage or Grow) alongside their business function. The existing maturity values map across: getting started becomes Start, growing becomes Manage, established becomes Grow. The 12 drafted templates are converted to the new shape.

**Depends on.** Nothing new. Uses the existing process tables, `ProcessService` and the template review flow.

**Platforms.** None new. Steps keep their current tool choice.

**User journey.** A manager opens a template and reads all of its sections. They pick Essential, see the short version, adopt it and get a draft with every section filled in. A year later they switch to Structured and the extra steps appear in a new draft for approval.

**Acceptance.**
- Every field can be edited in a draft and is shown on an approved process.
- Adoption copies every field.
- Changing level never edits an approved version.
- The 12 templates pass review in the new shape.
- Existing processes and runs keep working unchanged: new fields are empty until a draft fills them.

**Security.** Same `ProcessAccess` checks; new fields go through the existing draft and approval flow; text is escaped.

**Tests.** Field round-trip; adoption copy; level filter; level change creates a draft; existing process and run tests stay green.

**Done when** merged, deployed and the owner has seen one full template live.

### Phase B: the process library (runs from Phase A until there are more than 100 published templates)

**Scope.** Write the full catalogue of templates across Start, Manage and Grow.

**Functionality.**
1. **The catalogue index first.** A list of every planned template with its title, stage, business function, the levels it covers and the platforms it uses. It covers every area the brief names, about 110 titles. The owner approves the list before any writing.
2. **Batches of about 10 to 12 templates**, written in the Phase A shape:
   - based on the knowledge library and on named, checked sources;
   - written for South Africa (CIPC, SARS, the Labour Relations Act, POPIA, the Basic Conditions of Employment Act) where the law matters;
   - each one sent to the moderator queue and published only when a moderator approves it.
3. **Order of writing:** Start first (the path from idea to a working business), then the Manage areas most businesses need (finance, sales and customers, people, documents, operations), then Grow.

**Depends on.** Phase A (the shape) and moderator time. This is the main limit on pace: more than 100 reviews.

**Acceptance.**
- Every template has every field, at least the Essential level, and a source.
- Nothing is published without a moderator's approval.
- Templates that touch the law say so and point to the official source.

**Done when** more than 100 templates are published and the catalogue index matches what is live.

### Phase C: the Start / Manage / Grow journey, replacing R-78

**Scope.** A new journey built on processes. It replaces the nine-stage journey and absorbs Getting started where the two overlap.

**Functionality.**
- **A setup check (the maturity assessment).** It asks a few questions per business area: for each, does the business already have it in place, do it informally, or not do it yet?
  - It starts from what InfoDot already knows, so the stage, industry and offering are not asked again.
  - It never asks a question whose answer is already recorded.
  - It can be answered in parts and changed later.
- **The journey page.** The business's current stage (Start, Manage or Grow, worked out from the setup check and the profile, and changeable by the owner) and, for each area, the process that fits next. Each item is marked:
  - do first;
  - important, can wait;
  - for later, as you grow;
  - done (the business has an approved process for it);
  - due for review.
- **Any entry point.** A business that is already running is not walked through Start. What it already has counts as done.
- **Progress** comes from real facts: processes adopted and approved, runs finished, reviews done. Nothing is ticked by hand except setting an item aside, which stays as today.
- **Home** shows one next action from the new journey, in place of R-78's.
- **Moving off R-78:**
  - journey emails and knowledge ordering are pointed at the new stages;
  - set-aside steps are carried over;
  - old journey routes redirect to the new page;
  - R-78 code is removed only after the new journey's tests cover everything R-78's tests cover.

**Depends on.** Phase A; enough of Phase B to give every Start area at least one template. The journey can launch before Manage and Grow are complete: items with no template yet are not shown.

**Platforms.** The Dot.Forms connection (branch `k2e/p3-forms`) is merged here, because customer enquiry and customer onboarding are early Manage processes. It needs a separate go, a check that the branch still applies, and a test on the live setup.

**User journey.** Someone with only an idea signs up. They answer the setup check in a few minutes and see Start with three "do first" items. They adopt "register the business", run it, and the item turns done. A five-year-old company joins, marks most areas as in place, lands in Manage, and sees only its gaps.

**Acceptance.**
- A new business, a running business and a growing business each see a different, relevant journey.
- No question is asked twice.
- Nothing already done is asked again.
- R-78 behaviour is preserved where it still applies (emails, knowledge order, set-aside steps).
- The new journey sits behind a switch until the owner turns it on.

**Security.** The setup answers belong to the business; members see them read-only; only owners and admins change them.

**Tests.** Persona tests (idea, running, growing) carried over from `JourneyPersonasTest`; email and knowledge parity; redirect tests; Forms tests from the branch.

**Done when** switched on by the owner and R-78 is retired.

### Phase D: recommendations

**Scope.** Recommend the right processes for each business, with the reason shown.

**Functionality.**
- Rules, not AI. They follow the `PlatformRecommendations` pattern and sit in a config file, using:
  - industry, size, stage and offering;
  - challenges and objectives;
  - platforms held;
  - processes already adopted;
  - gaps found by the setup check.
- Each recommendation says why it is shown, for example "because you sell products and have no stock count".
- It ranks each item as first, can wait or later, and feeds the journey page.
- The profile is tidied so the rules have clean facts. The two size fields become one. Employee count and business model are added, and InfoDot asks for them when a rule needs them, never guessing.
- Industry examples are included, starting with the brief's: retail, professional services and mining services.

**Depends on.** Phases A to C and the Phase B catalogue.

**Acceptance.**
- Different industries and sizes get different, sensible lists.
- Every item shows its reason.
- Missing facts lead to a question, not a guess.
- No irrelevant platform is suggested.

**Tests.** A rules table test per industry and size; the explanation is always present; the missing-fact path asks a question.

**Done when** switched on and the owner has checked three real-looking business profiles.

### Phase E: business goals

**Scope.** Goals linked to processes, with targets and measured progress.

**Functionality.**
- **A goal** is chosen from a starter list (increase monthly sales, reduce costs, improve customer satisfaction and others) or written by the business. It has a target number, a unit, a starting figure, a date and an owner.
- **Each goal suggests the processes and platforms that support it**, and the business chooses which to link.
- **Progress** is recorded by hand: the owner or manager enters the current figure, and every entry is kept. Alongside it, InfoDot shows what it already knows: linked processes adopted, runs finished on time, steps late.
- **Wording never promises an outcome.**
- **Platform figures later, one platform at a time,** each only with the business's permission and a tested connection. Dot.Finance comes first (sales and costs). Its connection needs the Dot.Finance contract documented before Finance is touched, as on every Finance change.

**Depends on.** Phases A and C. The Finance figures need the Dot.Finance connection, which is planned with its own go.

**Acceptance.**
- A goal can be created, linked, updated and closed.
- The history of figures is kept.
- Nothing is claimed that InfoDot did not measure.
- Only owners and admins create goals; managers update progress.

**Tests.** Goal life cycle; permissions; links; no platform figure is shown without a live connection.

**Done when** switched on by the owner.

### Phase F: monitoring, improvement and intelligence (knowledge-to-execution phases 4 and 5)

**Scope.** Show how processes perform, and help improve them with a person always deciding.

**Functionality.**
- **Run measures:** time to finish, overdue steps, the slowest step, approval waiting time, runs abandoned.
- **Prompts:** at review time, a process shows its own figures and the comments people left on steps.
- **Gaps:** repeated delays and late approvals are flagged on the process and on the journey page.
- **Dot.Analytics** reads process figures through Connect, where the business holds Analytics.
- **AI help**, through Dot.Agents or Dot.Brain, for drafting a process from a description, suggesting improvements and explaining trends.
  - Everything AI produces arrives as a draft or a suggestion for a person to review.
  - Nothing AI produces edits an approved process or makes a decision.
  - Which AI service to use is confirmed with the owner when this phase starts.

**Depends on.** Phases A to E, run history building up over time, and the owner's choice of AI service.

**Acceptance.**
- The figures match the run records.
- Every AI output is labelled and reviewed by a person.
- Nothing changes without approval.

**Done when** switched on by the owner.

### Platform connections

These are added in the phase that first needs them, each with its own go:

| Platform | What it does for a process | When |
|---|---|---|
| Dot.Tasks, Dot.HR, Dot.Notify, Dot.Files | Live today | |
| Dot.Forms | A form submission starts a run; forms as step tools | Phase C (branch is ready) |
| Dot.Finance | Bookkeeping and payment steps; figures for goals | Phase E |
| Dot.Projects | Delivery processes run as projects | After Phase C, when a Manage template needs it |
| Dot.Analytics | Process and goal figures | Phase F |

## 5. Risks

- **Review load.** More than 100 templates need a moderator's approval. Batches arrive steadily and the journey launches on Start content, so it does not wait for the whole library.
- **Replacing R-78** could break Home, the journey emails or knowledge ordering. The old tests carry over, and R-78 is removed only after parity is shown and the owner switches the new journey on.
- **Thin facts.** Recommendations are only as good as the profile. Tidying size and asking for missing facts comes before the rules go live.
- **Legal content.** Templates that touch registration, tax and labour law can go out of date. Each one names its source and gets a review date.

## 6. What needs the owner

1. Approve this roadmap.
2. Approve the Phase B catalogue index before writing starts.
3. Moderate templates as batches arrive, or name a reviewer.
4. Give a go for each merge and each deploy, and for each switch-on.
5. Choose the AI service when Phase F starts.
