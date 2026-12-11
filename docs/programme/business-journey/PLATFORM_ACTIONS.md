# Platform action register: evidence (Phase C3)

Each entry in `app/Support/Processes/PlatformActions.php` was checked on 9 December 2026 against the platform's `origin/main`: the page exists as a GET route needing no route parameter, and the platform's ecosystem sign-in (`POST /auth/ecosystem`, `EcosystemAuthController`) sends the person to the `redirect` path after sign-in. InfoDot's own `EcosystemHandoff::safeRedirect` passes every path below.

| Key | Platform path | Route on the platform | Who can use it there |
|---|---|---|---|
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

- **Dot.Finance** (new invoice `/sales/invoices/create`, new quote, new bill, new contact `/parties/create`). The pages exist, but a fresh sign-in opens the person's personal ledger: `EcosystemAuthController::redeem` never sets `ledger.context`, so `LedgerContextManager::resolve()` falls back to personal. A link would open the invoice form in the wrong books. Finance needs its sign-in to set the ledger to InfoDot's company before Finance actions are listed (a Finance change, deployed last).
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
