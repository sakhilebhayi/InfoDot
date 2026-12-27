# Business Operating System: audit and one roadmap

Owner's brief: 25 December 2026. This is the audit the brief asks for before any build (section 10), and one roadmap that joins it to the plans already
delivered. **Nothing here is built. Each phase starts only when the owner approves it.**

The code evidence, with file references, is in [EVIDENCE.md](EVIDENCE.md). The department research, the full process mapping, the measures and the legal triggers are in [DEPARTMENT_RESEARCH.md](DEPARTMENT_RESEARCH.md).

## 1. The answer in short

- **InfoDot has the engine, not the departments.** Processes with steps, people, dates and approvals work today. So do goals, the homepage, and sending
  work to seven Dot platforms. No department exists as a record: nobody can belong to one, head one, or keep something private to one.
- **All 112 general processes fit the thirteen departments**, each with one main home. Finance has 24. Projects has 1.
- **The platforms cover finance, HR, projects and IT equipment well.** Purchase orders, a sales pipeline, business stock, customer support requests and pay
  calculation exist nowhere.
- **Of the brief's five flows between departments, one works fully**: a quote becomes an invoice, inside Dot.Finance.
- **A business should not switch on thirteen departments.** Five suit one person. The rest should appear when something happens, such as the first employee.

## 2. What the brief asks for, against what exists

| Brief | Today | What is missing |
|---|---|---|
| 3.1 Department overview | Missing | Purpose, duties, links to other departments |
| 3.2 Structure and roles | Missing | Heads, members, more than one role per person |
| 3.3 Processes | Partly | 112 exist and are now mapped; 71 gaps listed, 12 of them first |
| 3.4 Tools | Partly | Platforms are named per process, not per department |
| 3.5 Workflows | Exists per process | Handing work from one process to the next |
| 3.6 Documents | Partly | Templates exist; no list of what a department must hold |
| 3.7 Measures | Partly | Definitions exist; goal figures are typed by hand |
| 3.8 Department dashboard | Missing | A page for each department |
| 4 Connected departments | Missing | Everything except quote to invoice |
| 5 Five size models | Missing | Size is recorded in three overlapping fields and switches nothing on |
| 6 Industry departments | Partly | 59 creative processes about starting; none about running, and none for other industries |
| 7 Use the Dot platforms | Exists | Dot.Engage and Dot.Assets cannot receive work from InfoDot yet |
| 8 Central dashboard | Partly | The homepage exists; it does not say which department is responsible |
| 9 Roles, approval, privacy | Partly | Company-wide roles only; no spending limits outside Dot.Finance |

Main evidence: homepage groups `app/Services/Workspace/Office.php` (`DEPARTMENTS`); process access `app/Services/Processes/ProcessAccess.php`; one role per
person `create_team_user_table` (unique company and person); record owners `config/connect.php` (`owns`).

## 3. Design decisions this roadmap rests on

1. **InfoDot owns the list of departments.** Four platforms hold their own version today (Dot.HR as text on a position, Dot.Assets and Dot.Agents as
   tables, Dot.Finance as a reporting label). Platforms will refer to InfoDot's list. Dot.HR stays the owner of employees.
2. **One catalogue, thirteen departments.** The five groups on the homepage become the business's own departments. No second dashboard is built.
3. **Every department is a page made of what already exists**: its processes, goals, people, documents and platform figures. Work stays on the platform
   that owns it.
4. **Privacy is enforced where data is read, not on the page.** Processes, goals, platform figures, notices, search, the Business Guide and Dot.Brains all
   follow the same rule. This comes before the first department page.
5. **Switching on follows events, not size alone.** InfoDot suggests; the owner decides. Nothing is forced and nothing is hidden for good.
6. **Decisions stay on the platform that holds the record.** InfoDot shows one list of what is waiting for approval and opens the right place.
7. **Legal thresholds are dated settings.** Three are changing now (small enterprise limits, company review scores, B-BBEE codes).
8. **No invented figures.** With little data the page says "2 of 3" or "not enough data". Pay, absence and health figures are never shown to people
   without the right to see them.

## 4. Which departments each size starts with

| Size | Departments showing | Which |
|---|---|---|
| One person | 5 | My business, Money, Customers, My work, Rules and dates |
| 1 to 10 employees | 6 | The same, with People |
| 11 to 50 | 7 to 10 | Administration joins; Marketing, Customer service and Procurement when needed |
| 51 to 250 | 11 to 13 | Every department, most with its own head |
| Over 250 | 13 | Adds committees, internal audit and layers of approval |

Events that switch something on: first employee; pay above R500 000 a year; more than 5, 10 and 20 employees at one workplace; 50 employees; turnover near
R2.3 million, R10 million and R50 million; first stock item; a second project running; a second person allowed to pay.

The employee bands are a suggestion. No South African evidence was found on when businesses form departments.

## 5. The roadmap

The brief's eight phases are kept. They are cut into releases that each leave something useful, behind a switch that starts off.

| Release | What the business gets | Brief phases | Where |
|---|---|---|---|
| **R0 Roles across platforms** | Each person's own InfoDot role reaches every platform, so department roles can build on it | 4, section 9 | InfoDot, Finance, HR, then the rest |
| **R1 Departments** | Switch on, name and combine departments; put people in more than one; appoint a head; privacy rules enforced everywhere; size suggestions | 1, 2, 6 | InfoDot |
| **R2 Department pages** | Overview, duties, people, processes, documents, tools and what needs attention; the homepage regrouped by department | 3, 5 | InfoDot |
| **R3 Twelve missing processes** | Retrenchment, employment equity, long illness, legal claims, weekly work plan, subcontractors, support requests, purchase orders, contract register, bad debts, cyber attack, safety committee | 2 | InfoDot content |
| **R4 Measures** | Three to five measures per department, filled from the platforms where the data exists; goals belong to a department | 5 | InfoDot, Finance, HR, Tasks, Projects |
| **R5 One approval list** | Everything waiting for a decision in one place; who may approve what, and up to how much | 4 | InfoDot, with each platform |
| **R6 Joined departments** | Enquiry to quote; supplier bill from an approved request; department on work sent to platforms | 4 | InfoDot, Finance, Forms, Engage |
| **R7 Missing tools** | Purchase requests and orders with receiving; a sales pipeline; customer support requests; then stock | 3, 4 | Finance; pipeline and support to be decided |
| **R8 Industry packs** | Retail, restaurant and construction first; then film, music and agency | 7 | InfoDot content |
| **R9 Whole-business test** | Owner, manager, member and outside bookkeeper walk through all five sizes | 8 | All |

**Order.** R0 comes before R1, and R1 before R2. R3 is content and can run beside them. R4 to R6 follow R2. R7 is the largest and each tool gets its own
short plan. R8 can start after R2.

**Pay calculation is left out on purpose.** Dot.Finance can already receive payroll results. Working out PAYE, UIF and leave pay correctly each month is a
product of its own, so buying or partnering should be compared first.

### How R1 is stored

- `business_departments`: business, catalogue key, the name the business gives it, on or joined to another, head, private or open.
- `business_department_people`: department, person, head or member. A person may appear in several.
- A `department` key on business processes and goals. Existing processes are matched by the template they came from; the rest wait in "Not placed yet"
  for the owner. Nothing is guessed.
- The catalogue itself lives in files, like the process library, and is checked by tests.

### What each release must pass

Isolation between businesses; a person outside a private department finds nothing by page, search, notice, export or assistant; the homepage query budget;
wording rules; keyboard and phone checks; and turning the switch off returns the pages of today.

## 6. How this joins the earlier plans

| Earlier plan | What happens |
|---|---|
| Digital office, business workspace | Their homepage is kept. R2 regroups it |
| Business journey, guided journey | Kept. Levels and next steps gain a department |
| Knowledge to execution, actionable workflows | Kept. R6 uses the same way of sending work |
| Connected template library | Kept. A department's documents point to it |
| Business Guide | Kept. It must follow the R1 privacy rule before it answers about departments |
| Central billing | Not touched. No department is tied to a price |

## 7. Risks

1. **Privacy leaks.** Every part of InfoDot assumes one role for the whole business. Mitigation: one access class, used everywhere, and R1 does not open until
   its tests pass.
2. **Changing roles in R0 surprises people.** Mitigation: tell owners first, and keep the roles they set on a platform themselves.
3. **Too much for a small business.** Mitigation: five departments for one person, plain names, and everything else on request.
4. **Two versions of the truth.** Mitigation: the owners in section 3, checked in the connection settings.
5. **Slow homepage.** Mitigation: figures are stored hourly already; the query budget test stays.

## 8. Decisions for the owner

| | Decision | Recommendation |
|---|---|---|
| D1 | The starting role each person gets on each platform | Put to the owner separately |
| D2 | Who owns the list of departments | InfoDot |
| D3 | Business size is held in three fields, and today's bands (one person, 2 to 5, 6 to 20, 21 to 100, over 100) differ from the five in section 4 | Keep one employee count and work out both from it. Today's recommendation rules are moved to the new bands in the same change |
| D4 | What to build first | R0, then R1 and R2, with R3 beside them. Decide on R4 onwards after R2 is seen |

Decisions on the pipeline, support requests and payroll can wait for R7.

## 9. What this audit could not determine

- Which switches are on in production, how many businesses filled in their size, and which platforms report today. The server is being moved, so it was not
  checked.
- The small enterprise turnover limits in force since May 2026, and whether draft company rules change the review scores.
- The legal triggers were researched once and some were read through summaries. Each one is checked again at its source, and by a practitioner where the
  wording advises people, before it switches anything on.
- Absence of a feature rests on searching each platform's tables, routes and terms on its main branch, not on running it.

## 10. Tracker

| Release | Status | Depends on |
|---|---|---|
| R0 | InfoDot side live (#701). Dot.HR and Dot.Finance changes are open | D1 |
| R1 | Live, switched off (#702, #703) | R0, D2, D3 |
| R2 | Live, switched off (#704) | R1 |
| R3 | Twelve processes in review, not published (#705) | Legal check of wording on retrenchment, equity and illness |
| R4 | Live, department pages switched off (#717) | R2 |
| R5 | Merged as a list only, switched off (#720). Amount limits stay in Dot.Finance | R1 |
| R6 | Built in InfoDot, switched off: a process started from an enquiry, a supplier bill that waits for the approval before it, and the department named on work sent. See the note below | R2 |
| R7 | Planned in `R7_MISSING_TOOLS_PLAN.md`. The home of the pipeline and of support requests is the owner's choice | R6 |
| R8 | First three packs built (#727): shops, restaurants and builders, with twelve processes as drafts. Film, music and agency follow | R2 |
| R9 | InfoDot walked through at five sizes (#726). The other platforms are not covered yet | R2 |

**What R6 leaves to other platforms.** Dot.Finance takes three kinds of work from InfoDot: an expense claim, an invoice and a bill. It cannot be asked for a
quote, so the quote step opens Dot.Finance's own quote page instead. Answers on a Dot.Forms purchase request are not carried to the bill. The department is sent
as words in the context line; a field of its own needs a new version of the work contract on every platform.
