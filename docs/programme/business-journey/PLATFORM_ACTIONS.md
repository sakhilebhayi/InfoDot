# Platform action register: evidence (Phase C3)

Each entry in `app/Support/Processes/PlatformActions.php` was checked on 9 December 2026 against the platform's `origin/main`: the page exists as a GET route needing no route parameter, and the platform's ecosystem sign-in (`POST /auth/ecosystem`, `EcosystemAuthController`) sends the person to the `redirect` path after sign-in. InfoDot's own `EcosystemHandoff::safeRedirect` passes every path below.

| Key | Platform path | Route on the platform | Who can use it there |
|---|---|---|---|
| finance.new_customer | `/parties/create` | `parties.create`, routes/shared.php:26 | A Finance role that may record entries, in the company's books |
| finance.new_invoice | `/sales/invoices/create` | `sales.invoices.create`, routes/sales.php:36 | A Finance role that may create and issue invoices |
| finance.new_quote | `/sales/quotes/create` | `sales.quotes.create`, routes/sales.php:37 | A Finance role that may create and issue invoices |
| docs.new_document | `/documents?new=1` | `documents.index`, web.php:183; `Index::mount` opens the new-document sheet on `?new=1` | Anyone who may create in the folder |
| files.upload | `/files` | `files`, web.php:73 (Livewire file browser uploads) | Anyone with a current company. Dot.Files only follows `/o/{uuid}` links and sends everything else to `/files`, which is this page |
| forms.new_form | `/dashboard` | `dashboard`, web.php:85; creating is a POST from its button | Owner, or the `forms:create` permission. Forms has no GET create page without a team id |
| hr.add_employee | `/employees/create` | `employees.create`, web.php:105 | Owner or HR administrator |
| hr.new_leave_request | `/leave-requests/create` | `leave-requests.create`, web.php:184 | Administrator, or a person linked to an employee record |
| hr.new_vacancy | `/hiring/roles/new` | `hiring.create`, web.php:372 | A company (not a personal workspace) and an administrator or recruiter |
| projects.new_project | `/projects/create` | `projects.create`, web.php:94 | The `create` permission in the company (not viewers) |
| sheet.new_spreadsheet | `/spreadsheets/create` | `spreadsheets.create`, web.php:104 | Anyone |
| tasks.new_list | `/lists/create` | `task-lists.create`, web.php:81 | The `create` permission (not viewers) |
| tasks.add_task | `/inbox` | `tasks.inbox`, web.php:75; new tasks are added there (quick add) | Anyone with a current company |

## Left out, and why

- **Dot.Finance bills** (`/purchases/bills/create`): not listed yet; the supplier-invoice steps in the library are about checking documents, not capturing a bill.
- **A new form or a new task as its own page**: neither platform has one (Forms creates by POST to `/teams/{team}/forms`; Tasks adds through a quick-add window), so the entries open the page where that is done.

## Rules

- An entry is added only after the same check. Nothing is listed that the platform cannot do.
- A link goes through InfoDot's launch page with the company's uuid, so the person arrives signed in for that company.
- If the company does not hold the platform, the step links to the platform's page in InfoDot's catalogue instead.
- Opening a link never ticks the step.

## Template links (actionable workflows W1, December 2026)

Eighteen register entries open a platform's own template page with one template named and offered first. Nothing is made until the person presses that platform's button, and opening the page never ticks the step. Each needs its platform change live first:

| Platform | Page that takes the name | Change |
|---|---|---|
| Dot.docs | `/documents?gallery=1&template=<built-in name as a slug>` (built-in templates only) | Dot.docs PR (template gallery) |
| Dot.Sheet | `/spreadsheets/create?template=<blueprint key>` | Dot.Sheet PR (create page) |
| Dot.Forms | `/templates?template=<built-in slug>`, which opens the working company's templates page | Dot.Forms PR (new `/templates` entry) |
| Dot.Projects | `/projects/create?template=starter:<key>` | none, live already |

Dot.Tasks is left out: its templates belong to each company, so a link cannot name one, and steps done in Dot.Tasks already become tasks with their checklists. Nineteen library steps carry a template link (`journey_actions.php`, migration `2026_12_15_100000`).

## Dot.Finance (added 2026-12-11)

Finance was left out at first because a sign-in from InfoDot opened the person's personal ledger. InfoDot now names the company a launch was made for (`chosen_team_uuid` in the redeem answer, only for such a launch), and Finance opens that company's books when the company is one of the person's companies there and InfoDot says it holds Finance (Dot.Finance PR, `EcosystemAuthController::openChosenCompany`). A plain sign-in still opens the ledger it did before. Until that Finance change is live, these three links open Finance in the personal ledger, so Finance deploys before this InfoDot change.
