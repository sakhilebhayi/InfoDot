# Actionable workflows: Phase 1 audit and merged roadmap (proposal)

Brief: `~/Dot/briefs/INFODOT_ACTIONABLE_WORKFLOWS.md` (received 2026-12-10). Audited on 2026-12-11 against `main` of InfoDot, Dot.docs, Dot.Sheet, Dot.Forms, Dot.Projects and Dot.Tasks (read only). The brief says to map onto what exists and propose one roadmap before any build; nothing is built here.

## 1. In one paragraph

Most of the chain the brief describes already runs for **three** platforms: a process step can become a task in Dot.Tasks, an onboarding or offboarding checklist in Dot.HR, or an expense claim, invoice or bill in Dot.Finance, made in the right business, never twice, and ticked back in InfoDot when the platform says it is finished. Approved processes are saved as procedure documents in Dot.Files, a Dot.Forms form can start a process, and reminders go through Dot.Notify. What is missing is the **other half of the brief's platforms**: Dot.docs, Dot.Sheet, Dot.Forms and Dot.Projects have good template libraries but cannot take a step from InfoDot, and none of them can open a named template from a link except Dot.Projects. **Business goals**, **recommendations** and **measured outcomes** are already planned as Phases D, E and F of the approved business journey roadmap and are not built.

## 2. The brief, section by section

| Brief section | What exists on `main` | Gap |
|---|---|---|
| 1. Each step becomes work in the right platform | Step work contract 0.4 (`StepWork`, `config/connect.php` `work_platforms`/`work_kinds`): Dot.Tasks (task), Dot.HR (onboarding, offboarding), Dot.Finance (expense claim, invoice, bill). One record per step (source `infodot:process-step:<uuid>`). Platform links on steps (`PlatformActions`, 13 pages incl. Finance after #499) | Dot.docs (document), Dot.Sheet (spreadsheet), Dot.Forms (form), Dot.Projects (project or milestone) cannot receive a step: their copy of the Connect package has no work receiver |
| 2. Journey decides which processes matter | Start/Manage/Grow, six levels, setup answers ("in place", "not for us"), 112 published templates, journey desk on `/home` | Goals and recommendations: journey roadmap Phases D and E, not built |
| 3. Template library in every platform | Dot.docs 7 global + company and personal saved templates; Dot.Sheet 15 blueprints + company templates; Dot.Forms 16 + company; Dot.Projects 9 starters (phases, gates, risks, budget) + company; Dot.Tasks 8 starters per company + own | Coverage is thin against the brief's lists (no business plan, SOP, policy or handbook in Docs; no customer register or KPI tracker in Sheet). This is the template library brief's own work |
| 4. Templates reachable from the step | Step links open a platform page | Only Dot.Projects opens a named template from a link (`/projects/create?template=starter:{key}`). Docs, Sheet, Forms and Tasks create from a template only by a form post or a Livewire action, so a step cannot say "start from this template" |
| 5. Templates filled from the business profile | Dot.docs puts the company's own brand kit (name, logo, colours) on new documents, from its local team record | No platform fills a template from the InfoDot profile (address, registration, contact). Docs' brand kit is not fed from InfoDot |
| 6. Essential, Structured, Advanced | Built: each process version has a level and shows and runs the steps up to it | None |
| 7. Progress from real execution, user-confirmed apart from verified | Built for the three work platforms: "done" (a person) and "verified" (a platform) are told apart; a click never ticks; sign-off by the owner | Step states lack the brief's **awaiting information** and **blocked** |
| 8. One connected system | Launch page with the company; work made in the right business; Finance now opens the chosen company's books (#97, #499) | Context is lost for the four platforms without a work receiver: the person lands on a page, not on the record |
| 9. Reusable goal → process → platform → outcome chain | Template → process → version → run → step → platform record exists; outcomes and measures are text on the process | Goal at the head and measured outcome at the tail are missing (Phases E and F) |
| 10. The next step in the workspace | Journey desk with "up next", workspace next steps, platform activity and figures from the office (O1 to O6) | Goals and recommended processes, once D and E exist |
| 11. Safeguards | Tenant checks, retries without duplicates, signed calls, audit of approvals all in place for the three work platforms | Same pattern to be followed for each new platform |

## 3. Proposed merged roadmap

One roadmap for this brief, the template library brief (`DOT_BUSINESS_TEMPLATE_LIBRARY.md`) and the remaining journey phases, because they meet at the same place: the step. Each phase is shippable on its own and needs the owner's go to start.

**W1. Open a named template from a step (links only).**
- Each of Docs, Sheet, Forms and Tasks gets one GET entry that opens the "new from template" screen with the template chosen (the person still presses Create), the way Dot.Projects already does.
- InfoDot's `PlatformActions` gains template-aware entries; library steps that need a document, sheet, form or project point at the matching template.
- Small, one platform at a time; Projects can be linked straight away (InfoDot only).

**W2. Steps that make the record (work contract 0.4 on four more platforms).**
- Dot.docs: a document from a named template. Dot.Sheet: a workbook from a blueprint. Dot.Forms: a form from a template. Dot.Projects: a project from a starter, or a milestone in a chosen project.
- Each adds the Connect work receiver (Dot.Tasks' `TasksWorkReceiver` is the pattern) and reports completion to `/api/connect/v1/work-updates`. What "finished" means is decided per platform (a document approved, a form published, a project milestone closed); a record merely opened never counts.
- One platform per PR pair, platform first, then InfoDot's `work_platforms` list.

**W3. Templates filled from the InfoDot profile.**
- A shared "company card" (name, logo, address, registration, contact) sent with the work request or read once through Connect, never more than the template uses.
- Missing values stay as visible placeholders; nothing is guessed. Dot.docs' brand kit can be seeded from it.
- Needs an owner decision on which profile fields each platform may receive.

**W4. Template coverage.** The template library brief's own phases: fill the gaps against the brief's lists, platform by platform, tested formulas in Sheet. Can run alongside W2.

**W5. Two more step states.** "Awaiting information" and "blocked", with a reason, shown on the desk and kept out of "done". InfoDot only.

**Then the approved journey phases:** D recommendations, E business goals (goals at the head of the chain, linked to processes), F monitoring and measured outcomes (the tail). These answer brief sections 2, 9 and 10.

## 4. What needs the owner

1. Approve or change this order. My recommendation: W1 first (quick, visible), then W2 platform by platform starting with Dot.docs, then W5, then journey Phase D.
2. Fold the template library brief into this roadmap (W1, W3, W4) instead of running it separately: yes or no.
3. W3: which InfoDot profile fields may be shared with each platform for template filling.
