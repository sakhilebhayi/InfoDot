# Connected template library: Phase 1 audit and catalogue

Owner brief `DOT_CONNECTED_TEMPLATE_LIBRARY.md`, received 2026-12-11. This is Phase 1 only: what exists, what is missing, a prioritised catalogue and one plan that builds on the actionable workflows roadmap (InfoDot #500) instead of beside it. Nothing here is built. Every finding was read from each platform's default branch on 2026-12-11.

## 1. In one paragraph

The ecosystem has far more templates than the brief assumes, but they live in separate islands:

- **Dot.Design** has 64 curated templates, business-saved templates and slots that fill from a brand kit.
- **Dot.Press** has 20 decks; **Dot.Sheet** 15 working blueprints with real formulas; **Dot.Forms** 16 forms with validation and conditional questions; **Dot.Projects** 9 starters; **Dot.Tasks** 8 starters; **Dot.Agents** 12 presets; **Dot.docs** 7.

What is missing is the connection and the standard:

- **No governance.** No platform records a version, review date, jurisdiction or quality status on any template.
- **Business details are typed in four times.** Docs, Design, Press and Finance each have a brand kit filled by hand, none of it from the InfoDot business profile.
- **Weak discovery.** Only Design has search and preview.
- **Few links from the journey.** Only 19 InfoDot process steps link to a template today (W1, queued).

The biggest content gaps are business documents in Dot.docs (13 of the brief's 19 missing), six registers in Dot.Sheet, and a few forms.

## 2. Platform by platform

| Platform | Official templates | Business / personal level | Discovery | Branding | Link from a step | Work receiver |
|---|---|---|---|---|---|---|
| Dot.docs | 7 (4 thin HTML shells, 3 substantive: production report, incident report, board memo) | Personal or company, saved from a document; copy on use; no edit or delete | Gallery modal, fixed category tabs, no search or preview | Brand kit at `/brand`, typed by hand, attached to new documents; template variables not filled | `?gallery=1&template=` (W1) | Docs #260 (W2, queued) |
| Dot.Sheet | 15 blueprints, formulas, dropdowns, colour rules, charts | Company only: a live workbook flagged as a template, editable by any editor | Grouped list plus "start from an idea"; no preview | None | `/spreadsheets/create?template=` (W1) | Sheet #488 (W2) |
| Dot.Forms | 16, compact but real, conditional questions, validation | Company only, copy on use | Grouped list with field counts; no search or preview | Logo per form only | `/templates?template=` (W1) | Forms #195 (W2) |
| Dot.Press | 20 slide decks, 14 layouts, 12 themes | Business layouts, themes and brand kits; "save deck as template" half-built (columns exist, nothing sets them) | Template list via API | Brand kit, typed by hand | None (templates only through a POST) | None |
| Dot.Design | 64 curated, facets by industry, purpose, style, platform | Curated, team and user; operators publish and retire | Facets, search, preview | Brand kit fills slots, typed by hand | `/design/new?format=` (format, not template) | None |
| Dot.Finance | Chart of accounts `za_company` and `personal`; approval presets; saved report presets; recurring invoices, bills and rules | Per ledger | n/a | Sales profile (logo, colour, terms), typed by hand | Work links for expense claim, invoice, bill | Yes (live) |
| Dot.Projects | 9 starters by industry, phases, gates, risks, budget lines | Company templates saved from a project; no personal | `/templates`, outline preview, no search | n/a | `?template=starter:` (live) | Projects #216 (W2) |
| Dot.Tasks | 8 starters copied into the company on request | Company only; no live official layer | List only | n/a | None | Yes (live) |
| Dot.HR | Onboarding (7 items) and offboarding (6) checklists; leave types seeded | Company override with reset | Settings page | n/a | n/a | Yes (live) |
| Dot.Files | None; nested folders made one at a time | n/a | n/a | n/a | n/a | Procedure filing only |
| Dot.Agents | 12 agent presets, 3 workflow presets, business template library | Private templates | Library page | n/a | None | None |
| Dot.Notify | About 20 event messages in config; template editor | Company templates | Editor | n/a | n/a | Reminder events only |
| Dot.Engage | Contract templates are uploaded files; no built-ins | Company | List | n/a | None | None |
| Dot.Assets, Analytics, Mines, Emall, Auction, Pulse, Tutor, Ehail | Demo seeders only; Emall and Auction seed categories | Varies | n/a | n/a | None | None |

## 3. Coverage against the brief's lists

| Platform | Have | Partial | Missing |
|---|---|---|---|
| Dot.docs (19 asked) | 2: meeting minutes, project proposal (thin, budget in dollars) | 4: agenda, business proposal, project report, risk assessment | 13: business plan, company profile, capability statement, policies and procedures, SOP, employee handbook, job description, continuity plan, customer service procedure, sales proposal, quotation, business letter, partnership and supplier documents |
| Dot.Sheet (18) | 6: cash flow, P&L, leave, stock, project tracker, invoice register | 6: monthly budget, income and expense, sales pipeline, startup budget, asset register, stock movement | 6: customer register, employee register, procurement tracker, supplier register, KPI dashboard, marketing tracker |
| Dot.Forms (15) | 10 | 3: feedback, order form, internal approval (single approve or reject only; no approval chains) | 2: complaint, business registration details |
| Dot.Press (12) | 1: product launch | 2: business and stakeholder update | 6 fit as decks (announcements, milestone, recruitment, campaign). Newsletters and press releases do not fit: Press makes slide decks, not long-form or email. A press release belongs in Dot.docs, a newsletter in Dot.Design (`newsletter-clean` exists) |
| Dot.Design (15) | 13 | 1: campaign set | 1: recruitment poster |
| Dot.Finance (11) | Recurring expenses, payment tracking, customer and supplier records, reports: already functions, not templates; do not duplicate | Invoice and quote layout (one layout), chart presets (South Africa and personal only) | Budget structures, expense and cash flow category presets, any working non-South-African tax pack |

## 4. What the journey already asks for

The 112 published processes each list the documents they need. Read against the inventory:

- **19 steps** link to a named template today (W1, queued).
- **About 30 more** clearly need a template that exists but is not linked. Examples:
  - `writing-and-sending-a-quote` needs Design `quotation-clean` or a Finance quote;
  - `setting-the-yearly-budget` and `working-out-start-up-costs-and-a-first-budget` need Sheet `project-budget` or `financial-summary`;
  - `monthly-stock-count` and `reordering-stock-before-it-runs-out` need Sheet `stock-register`;
  - `hiring-and-onboarding-an-employee` needs Forms `employee-onboarding`;
  - `buying-from-a-supplier` needs Forms `purchase-request`;
  - `opening-an-account-with-a-supplier` needs Forms `supplier-onboarding`;
  - `choosing-and-protecting-the-business-name-and-brand` needs Design brand guidelines and business card;
  - `launching-a-new-product-or-service` needs Press `ProductLaunch` and Projects `product-launch`.
- **About 25 more** need a template that does not exist yet. These set the build priority below, for example:
  - `writing-a-one-page-business-plan`, `writing-standard-operating-procedures`, `writing-the-first-company-policies` and `handling-a-customer-complaint`;
  - `keeping-customer-records-up-to-date` and `reviewing-suppliers-every-quarter`;
  - `building-a-monthly-performance-dashboard`, `keeping-a-risk-register` and `keeping-a-fixed-asset-register`;
  - `keeping-the-business-running-through-a-power-cut-or-outage` (continuity plan) and `writing-a-job-description-and-advert`.

## 5. Prioritised catalogue

Priority 1 is what a process step already asks for and no platform has. Priority 2 completes the brief's lists. Priority 3 opens platforms that have no templates. Each template gets the brief's 12 fields (name, category, user, problem, outcome, instructions, required information, placeholders, platform, processes, stage, limitations) when it is built, not before.

**Priority 1: new templates a process step needs (24)**

| Template | Platform | Process it serves |
|---|---|---|
| One-page business plan | Docs | writing-a-one-page-business-plan |
| Standard operating procedure | Docs | writing-standard-operating-procedures |
| Company policy pack (leave, conduct, IT use, privacy) | Docs | writing-the-first-company-policies |
| Job description | Docs | writing-a-job-description-and-advert |
| Customer service procedure | Docs | handling-a-customer-complaint, answering-a-customer-enquiry |
| Business continuity plan | Docs | keeping-the-business-running-through-a-power-cut-or-outage |
| Company profile | Docs (text), Design has the layout | choosing-and-protecting-the-business-name-and-brand |
| Sales proposal | Docs | finding-your-first-customers, bidding-for-a-government-tender |
| Business letter | Docs | general; uses the brand kit letterhead |
| Customer terms and conditions outline | Docs | writing-customer-terms-and-conditions (marked "not legal advice") |
| Customer register | Sheet | keeping-customer-records-up-to-date, taking-on-a-new-customer |
| Supplier register with quarterly scores | Sheet | reviewing-suppliers-every-quarter, opening-an-account-with-a-supplier |
| Procurement tracker | Sheet | buying-from-a-supplier |
| Monthly performance dashboard | Sheet | building-a-monthly-performance-dashboard, setting-yearly-goals-and-reviewing-them-monthly |
| Risk register | Sheet | keeping-a-risk-register |
| Fixed asset register with depreciation | Sheet | keeping-a-fixed-asset-register |
| Start-up costs and first budget | Sheet | working-out-start-up-costs-and-a-first-budget |
| Monthly business budget | Sheet | setting-the-yearly-budget |
| Employee register | Sheet | hiring-and-onboarding-an-employee (fields kept to what POPIA allows) |
| Customer complaint form | Forms | handling-a-customer-complaint |
| Returns and refunds request | Forms | handling-returns-and-refunds |
| Recruitment poster | Design | writing-a-job-description-and-advert |
| Company announcement deck | Press | setting-up-departments-as-the-business-grows, appointing-a-manager-or-supervisor |
| Folder structure for business records | Files (needs "make a folder tree") | setting-up-business-records-and-a-filing-system |

**Priority 2: complete the brief's lists (about 20)**

- Docs: capability statement, employee handbook, partnership and supplier documents, a meeting agenda separate from the minutes, and a press release.
- Sheet: marketing tracker, stock movement log, income and expense register.
- Forms: business registration details, order form.
- Press: announcement, milestone, recruitment and campaign decks.
- Design: a campaign set (one message in several sizes).

**Priority 3: platforms with no templates yet**

- Assets: category, maintenance plan and SLA presets.
- Analytics: dashboard presets by industry and role.
- Notify: a starter message library.
- Engage: NDA and service agreement starters, marked "not legal advice".
- Mines: maintenance presets per machine type.
- Tasks: a live official layer, plus recurrence stored in templates.

Finance budget and category presets also wait here, until the owner decides jurisdictions (section 7).

**Fixes found on the way:**
- Forms `event-registration` promises a seat limit its settings do not set.
- Docs `project-proposal` budgets in dollars.
- The 4 thin Docs HTML templates (resume, blog post, proposal, meeting notes) should be rewritten or retired.

## 6. Proposed plan, merged with the actionable workflows roadmap

The brief's 7 phases map onto work that is live or queued. The proposal is one sequence, not a second programme.

| Step | Brief phase | What | Builds on |
|---|---|---|---|
| T1. Template standard | 9 | One shared shape on every official template in every platform: id, version, status (draft, in review, published, retired), owner, review date, jurisdiction, QA status, related processes and stages, a "sample data" marker. Added as metadata to the existing stores (Docs table, Sheet and Forms PHP catalogues, Design table, Press library); no new store. A review gate before "published", reusing InfoDot's review-then-publish pattern for processes. | Existing stores |
| T2. Priority 1 templates | 2 | The 24 above, built in each platform and tested there (Sheet formulas by test). Docs first (largest gap), then Sheet, Forms, Design, Press, Files. | T1 |
| T3. Link every step | 5 | Every library step that needs a document points at its template, extending W1's register from 19 steps to about 75. Opening a template never ticks a step; completion stays with the W2 receivers. | W1, W2 |
| T4. Business details once | 4 | W3 as planned: one company card from the InfoDot profile (trading name, logo, registration and VAT numbers, contact details, website, description) offered to each brand kit. It fills only empty fields, after the person reviews it, and never overwrites. | W3; needs the owner's field list |
| T5. Discovery | 3 | In each platform's own design language: search, a real preview, recently used, "for your business" (by journey stage and industry, with a one-line reason), and a business level that copies an official template without changing it. Fixes the two "live workbook as template" and "no edit or delete" gaps. | T1 |
| T6. Priority 2 and 3 | 2 | The rest of the catalogue, one platform at a time. | T1 to T5 |
| T7. QA | 7 | Desktop and mobile journeys: step, preview, create, edit, save, return, progress. Permissions and tenant isolation tested in each platform. | All |

Order: T1 then T2 with T3 alongside. T4 waits for the owner's field list. T5 after T2, then T6 and T7. One platform at a time inside each step.

## 7. Owner decisions (recorded 2026-12-12 and 2026-12-13)

1. **Plan approved.** T1 to T7 is the plan. This brief and `DOT_BUSINESS_TEMPLATE_LIBRARY.md` fold into the actionable workflows roadmap; W4 becomes T2 and T6.
2. **Business details shared (W3 / T4):** trading name, logo, description, website, contact email and phone, location, registration number, VAT number. They fill only empty fields, after the person reviews them, and never overwrite.
3. **Jurisdiction:** South Africa only for now, labelled as such on every financial, legal and HR template.
4. **Legal and HR templates:** built and published, labelled South African and "a starting point, not legal advice".
5. **Newsletters and press releases:** newsletters go to Dot.Design and press releases to Dot.docs. Press stays slide decks.
6. **Approval chains in Dot.Forms:** build them as their own piece of work (several approvers in order), after the templates.

## 8. Status on 2026-12-13

Live:
- **T1 in Docs and Sheet:** the template standard (Dot.docs #265, Dot.Sheet #490).
- **T2 in Docs and Sheet, 19 of the 24 Priority 1 templates:** 10 in Docs, 9 in Sheet (same PRs).
- **T3 for those 19:** 22 library steps link to them (InfoDot #611).
- **T4:** the company card from the InfoDot profile in Docs and Sheet (InfoDot #610 with the same two PRs).

Next, one platform at a time:
- **The 5 remaining Priority 1 templates and their step links:**
  - Dot.Forms: customer complaint form, returns and refunds request;
  - Dot.Design: recruitment poster;
  - Dot.Press: company announcement deck;
  - Dot.Files: the records folder tree, which needs "make a folder tree".
  
  T1 goes onto Forms, Design and Press as each is reached.
- **Then:** T5 (discovery), T6 (Priority 2 and 3, including a Docs press release), T7 (QA).
- **Forms approval chains:** their own piece, after the templates.
