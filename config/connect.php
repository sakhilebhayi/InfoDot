<?php

/*
|--------------------------------------------------------------------------
| Dot Connect (R-81): how the platforms work together
|--------------------------------------------------------------------------
| "Connect once. Work everywhere." InfoDot is the one place that knows which platforms exist, what each one is the
| authority for, and (in later steps) who may call whom. Platforms read that from GET /api/connect/v1/registry
| instead of each carrying a hand-copied list.
|
| Everything here is additive and switched off until CONNECT_ENABLED=true: with the switch off the Connect routes
| answer 404 and nothing else in InfoDot behaves differently.
*/

return [

    'enabled' => (bool) env('CONNECT_ENABLED', false),

    // The contract version in the path (/api/connect/v1) and in every answer. A breaking change means a new number
    // and a new path; the old one stays until every platform has moved.
    'version' => 1,

    // Per calling platform, per minute, once its secret is proved. A platform caches the registry (the answer carries
    // an ETag and a suggested lifetime), so this is far above normal use and still stops a loop.
    'registry_per_minute' => 120,
    'registry_unproven_per_minute' => 20,

    // The context read (GET /api/connect/v1/people/{uuid}/context), per calling platform per minute. A platform caches a person's context for
    // 60 seconds, so this allows about 1,200 people active on one platform in the same minute.
    'context_per_minute' => 1200,

    // How long a platform may use its copy of the registry before asking again (seconds).
    'registry_max_age' => 300,

    /*
    | Tokens (POST /api/connect/v1/token). A token names one caller, one receiver and the permitted scopes, and lives
    | for `token_ttl` seconds; a platform keeps it until shortly before it runs out and then asks again.
    */
    'token_ttl' => 300,
    'token_per_minute' => 600,

    // A platform may act for a person only if that person has signed in to it through the central sign-in within
    // this many days. "Sign out everywhere" removes the record, so nothing can be done in their name afterwards.
    'on_behalf_requires_sign_in' => true,
    'on_behalf_sign_in_days' => 30,

    /*
    | Who may call whom, and for what: caller => receiver => scopes. A pair that is not listed gets no token. This is
    | the pilot group (R-81 phase 2): Sheet and Finance keep their documents in Files, a sheet can be continued in
    | Finance, and Analytics reads approved summaries. Other platforms are added as each one joins (phase 4).
    |
    | Scopes are `<what>.<verb>`. The receiver decides what each one opens; for a person, it also applies that
    | person's own permissions, so a scope is a ceiling and never a grant on its own.
    */
    'connections' => [
        'sheet' => [
            'files' => ['documents.read', 'documents.write'],
            'finance' => ['records.read', 'records.import'],
        ],
        'finance' => [
            'files' => ['documents.read', 'documents.write'],
            'sheet' => ['documents.read'],
        ],
        // Equipment delivered on a purchase order in Dot.Finance opens a new asset in Dot.Assets with its details filled in, read in
        // the person's own name. Nothing is written in Dot.Finance.
        'assets' => [
            'finance' => ['records.read'],
        ],
        'analytics' => [
            'files' => ['summary.read'],
            'sheet' => ['summary.read'],
            'finance' => ['summary.read'],
        ],
        // Dot.Brains, only for a company in its pilot and only while the person is asking it (see `companions`): it reads
        // the business context here and the platforms' totals, and makes a task once the person approves one.
        'brain' => [
            'infodot' => ['context.read'],
            'tasks' => ['summary.read', 'work.create'],
            'projects' => ['summary.read'],
            'forms' => ['summary.read'],
            'sheet' => ['summary.read'],
            'docs' => ['summary.read'],
            'hr' => ['summary.read'],
            'finance' => ['summary.read'],
        ],
        // Knowledge to execution, Phase 3: InfoDot hands a process step to the platform that does that kind of work, for the person
        // who started the run, and asks later where it stands.
        'infodot' => [
            'tasks' => ['work.create', 'work.read'],
            // An approved process version saved as the business's procedure document, in the approver's name.
            'files' => ['documents.write'],
            // A step done in Dot.HR starts an onboarding or offboarding checklist for the person the step is given to.
            'hr' => ['work.create', 'work.read'],
            // A step done in Dot.Finance asks the person it is given to for an expense claim, a sales invoice or a supplier bill.
            'finance' => ['work.create', 'work.read'],
            // Actionable workflows W2: a step done in Dot.docs becomes a document, blank or from a built-in template; marking
            // it final there ticks the step.
            'docs' => ['work.create', 'work.read'],
            // A step done in Dot.Sheet becomes a workbook, from the step itself or a blueprint; marking it final or approving
            // it there ticks the step.
            'sheet' => ['work.create', 'work.read'],
            // Dot.Forms, two jobs under one key (a repeated key would silently replace the first): a process started by a form
            // (InfoDot lists the business's forms and switches the start on or off for one form), and a step done in
            // Dot.Forms, which becomes a draft form, empty or from a template; publishing it there ticks the step.
            'forms' => ['records.read', 'starts.manage', 'work.create', 'work.read'],
            // A step done in Dot.Projects becomes a project, from the step or a starter template; closing it there ticks the step.
            'projects' => ['work.create', 'work.read'],
            // Dot.Brains: the person asks it a question about their business and decides on what it prepares (minted by InfoDot
            // itself for the person's browser, App\Services\Brains\Brains::askToken), and InfoDot keeps its knowledge of the
            // business's adopted procedures and verified solutions up to date (App\Services\Brains\BrainsKnowledge).
            'brain' => ['brain.ask', 'brain.actions', 'brain.knowledge'],
        ],
    ],

    /*
    | Companion services: Connect callers that are not platforms a business opens. They have no sign-in, are not in the
    | catalogue and never act for a person on their own. Dot.Brains (its own server) asks for a token for a person only
    | by showing the token InfoDot gave it for that person minutes earlier (`subject_token` in the exchange), and only
    | for a company in its pilot. Off until BRAINS_ENABLED=true and BRAINS_URL are set.
    */
    'companions' => [
        'brain' => [
            'name' => 'Dot.Brains',
            'enabled' => (bool) env('BRAINS_ENABLED', false),
            'url' => (string) env('BRAINS_URL', ''),
            'pilot_companies' => array_values(array_filter(array_map('trim', explode(',', (string) env('BRAINS_PILOT_COMPANIES', ''))))),
        ],
    ],

    /*
    | What a platform can open that another platform holds (the "Open in" menu, R-81 phase 3). Per platform: a plain
    | label, the kinds of file it takes (by extension) and the address on that platform that takes the document's uuid
    | and nothing else. The platform that shows the menu lists only what the company holds and the person may use; the
    | platform that opens it signs the person in, checks their permission and fetches the document on their behalf.
    */
    'opens' => [
        'sheet' => [
            ['from' => 'files', 'label' => 'Open in Dot.Sheet', 'extensions' => ['csv', 'xlsx', 'xls'], 'path' => '/open/files/{uuid}'],
        ],
    ],

    /*
    | What each connection shares, in the words a business owner reads on the Connected platforms page. Keyed by
    | scope; a scope with no line here is shown by its name.
    */
    'shares' => [
        'documents.read' => 'opens files from the library for the person who asks',
        'documents.write' => 'saves files into the library for the person who asks',
        'records.read' => 'reads records for the person who asks',
        'records.import' => 'brings records in for the person who asks',
        'summary.read' => 'reads totals and counts, never the records themselves',
        'work.create' => 'makes the record for a process step, for the person who started the run',
        'work.read' => 'reads whether that work is finished',
        'starts.manage' => 'starts a business process each time a chosen form is filled in, never reading the answers',
        'context.read' => 'reads the business profile, goals and processes, for the person who asks',
        'brain.ask' => 'answers a question about the business for the person who asks',
        'brain.actions' => 'shows what it prepared, and acts only on what the person approves',
        'brain.knowledge' => 'keeps the procedures the business adopted and the solutions it verified, and forgets them when withdrawn',
    ],

    /*
    | Events (people and company changes told to the platforms, see App\Services\Connect\EventOutbox). Only the
    | platforms named here are told, and for a company only those it holds. Empty by default: a platform is added
    | when it can receive (POST /api/connect/v1/events), so nothing is sent to a platform that would only answer 404.
    | Comma-separated in CONNECT_EVENT_PLATFORMS.
    */
    'event_platforms' => array_values(array_filter(array_map('trim', explode(',', (string) env('CONNECT_EVENT_PLATFORMS', ''))))),

    /*
    | Work (contract 0.4, knowledge to execution Phase 3). A process step can be done on a Dot platform: InfoDot asks the
    | platform to make the record (a task, for Dot.Tasks), the platform reports back when it is finished, and the step
    | closes. Only the platforms named in CONNECT_WORK_PLATFORMS are offered, and only to a company that holds them;
    | taking a platform off the list returns its steps to ticking in InfoDot, with what was recorded kept.
    |
    | `work_labels` names each platform the way the step editor and the run page say it.
    */
    'work_platforms' => array_values(array_filter(array_map('trim', explode(',', (string) env('CONNECT_WORK_PLATFORMS', ''))))),
    'work_labels' => [
        'tasks' => 'Dot.Tasks',
        'hr' => 'Dot.HR',
        'finance' => 'Dot.Finance',
        'docs' => 'Dot.docs',
        'sheet' => 'Dot.Sheet',
        'forms' => 'Dot.Forms',
        'projects' => 'Dot.Projects',
    ],

    /*
    | A platform that makes more than one sort of record for a step lists them here (work contract 0.4.1), and every step
    | sent to it says which. A platform not listed makes one sort: a task.
    */
    'work_kinds' => [
        'hr' => ['onboarding', 'offboarding'],
        // A purchase request is offered only once Dot.Finance has purchase orders switched on: until then it refuses the step.
        'finance' => ['expense_claim', 'invoice', 'bill', ...(env('CONNECT_PURCHASE_REQUEST_STEPS', false) ? ['purchase_request'] : [])],
        // Dot.docs: a blank document, or one of its built-in templates named as Dot.docs names them (the template links use
        // the same names).
        'docs' => ['document', 'meeting-notes', 'board-memorandum', 'safety-incident-report', 'project-proposal',
            'one-page-business-plan', 'standard-operating-procedure', 'company-policy-pack', 'job-description', 'customer-service-procedure', 'business-continuity-plan', 'company-profile', 'sales-proposal', 'business-letter', 'customer-terms-and-conditions',
            'marketing-permission-request', 'sales-call-guide', 'introduction-request', 'referral-partner-agreement'],
        // Dot.Sheet: a workbook made from the step, or one of its business blueprints named by key (the template links use
        // the same names). The household budget is left out (it is for a person) and so is the task tracker (Dot.Tasks does that).
        'sheet' => ['workbook', 'cash-flow', 'expense-tracker', 'sales-tracker', 'invoice-register', 'financial-summary', 'project-budget',
            'leave-tracker', 'attendance-register', 'incident-register', 'maintenance-schedule', 'stock-register',
            'production-log', 'equipment-hours',
            'customer-register', 'supplier-register', 'procurement-tracker', 'performance-dashboard', 'risk-register', 'fixed-asset-register', 'start-up-costs', 'monthly-budget', 'employee-register',
            'lead-sheet', 'new-customer-cost-calculator'],
        // Dot.Forms: an empty form, or one of its built-in templates named by slug (the template links use the same names).
        'forms' => ['form', 'customer-complaint', 'returns-refund-request', 'customer-enquiry', 'quotation-request', 'client-satisfaction', 'event-registration', 'supplier-onboarding',
            'job-application', 'employee-onboarding', 'leave-application', 'exit-interview', 'training-evaluation', 'expense-claim',
            'purchase-request', 'incident-report', 'site-inspection', 'maintenance-request', 'equipment-inspection', 'marketing-permission'],
        // Dot.Projects: a project made from the step (its checklist as tasks), or one of its starter templates by key.
        'projects' => ['project', 'marketing-campaign', 'product-launch', 'client-engagement', 'lean-improvement', 'works-package',
            'scrum-release', 'equipment-installation', 'equipment-deployment', 'shutdown'],
    ],

    /*
    | How each kind of record reads: what the step becomes, the one word for it, and who the step must be given to.
    | A kind not listed reads as a checklist.
    */
    'work_kind_words' => [
        'onboarding' => ['record' => 'an onboarding checklist', 'noun' => 'checklist', 'who' => 'the person joining'],
        'offboarding' => ['record' => 'an offboarding checklist', 'noun' => 'checklist', 'who' => 'the person leaving'],
        'expense_claim' => ['record' => 'an expense claim', 'noun' => 'claim', 'who' => 'the person claiming'],
        'invoice' => ['record' => 'a sales invoice', 'noun' => 'invoice', 'who' => 'the person who prepares the invoice'],
        'bill' => ['record' => 'a supplier bill', 'noun' => 'bill', 'who' => 'the person who captures the bill'],
        // Not the form of the same name in Dot.Forms ('purchase-request'): this one is approved and ordered in Dot.Finance.
        'purchase_request' => ['record' => 'a purchase request', 'noun' => 'request', 'who' => 'the person who asks for it'],
        // A document can be written by whoever starts the run: these kinds do not need the step given to anyone.
        'document' => ['record' => 'a document', 'noun' => 'document', 'who' => 'the person who writes it', 'needs_person' => false],
        'meeting-notes' => ['record' => 'meeting notes', 'noun' => 'document', 'who' => 'the person who writes them', 'needs_person' => false],
        'board-memorandum' => ['record' => 'a board memorandum', 'noun' => 'document', 'who' => 'the person who writes it', 'needs_person' => false],
        'safety-incident-report' => ['record' => 'a safety incident report', 'noun' => 'report', 'who' => 'the person who writes it', 'needs_person' => false],
        'project-proposal' => ['record' => 'a project proposal', 'noun' => 'proposal', 'who' => 'the person who writes it', 'needs_person' => false],
        'one-page-business-plan' => ['record' => 'a one-page business plan', 'noun' => 'plan', 'who' => 'the person who writes it', 'needs_person' => false],
        'standard-operating-procedure' => ['record' => 'a standard operating procedure', 'noun' => 'procedure', 'who' => 'the person who writes it', 'needs_person' => false],
        'company-policy-pack' => ['record' => 'a company policy pack', 'noun' => 'policy pack', 'who' => 'the person who writes it', 'needs_person' => false],
        'job-description' => ['record' => 'a job description', 'noun' => 'job description', 'who' => 'the person who writes it', 'needs_person' => false],
        'customer-service-procedure' => ['record' => 'a customer service procedure', 'noun' => 'procedure', 'who' => 'the person who writes it', 'needs_person' => false],
        'business-continuity-plan' => ['record' => 'a business continuity plan', 'noun' => 'plan', 'who' => 'the person who writes it', 'needs_person' => false],
        'company-profile' => ['record' => 'a company profile', 'noun' => 'profile', 'who' => 'the person who writes it', 'needs_person' => false],
        'sales-proposal' => ['record' => 'a sales proposal', 'noun' => 'proposal', 'who' => 'the person who writes it', 'needs_person' => false],
        'business-letter' => ['record' => 'a business letter', 'noun' => 'letter', 'who' => 'the person who writes it', 'needs_person' => false],
        'customer-terms-and-conditions' => ['record' => 'customer terms and conditions', 'noun' => 'terms', 'who' => 'the person who writes it', 'needs_person' => false],
        'marketing-permission-request' => ['record' => 'a marketing permission request', 'noun' => 'request', 'who' => 'the person who writes it', 'needs_person' => false],
        'sales-call-guide' => ['record' => 'a sales call guide', 'noun' => 'guide', 'who' => 'the person who writes it', 'needs_person' => false],
        'introduction-request' => ['record' => 'an introduction request', 'noun' => 'request', 'who' => 'the person who writes it', 'needs_person' => false],
        'referral-partner-agreement' => ['record' => 'a referral partner agreement', 'noun' => 'agreement', 'who' => 'the person who writes it', 'needs_person' => false],
        // Dot.Sheet workbooks, like documents, need not be given to anyone.
        'workbook' => ['record' => 'a workbook', 'noun' => 'workbook', 'who' => 'the person who keeps it', 'needs_person' => false],
        'cash-flow' => ['record' => 'a cash flow workbook', 'noun' => 'workbook', 'who' => 'the person who keeps it', 'needs_person' => false],
        'expense-tracker' => ['record' => 'an expense tracker', 'noun' => 'tracker', 'who' => 'the person who keeps it', 'needs_person' => false],
        'sales-tracker' => ['record' => 'a sales tracker', 'noun' => 'tracker', 'who' => 'the person who keeps it', 'needs_person' => false],
        'invoice-register' => ['record' => 'an invoice register', 'noun' => 'register', 'who' => 'the person who keeps it', 'needs_person' => false],
        'financial-summary' => ['record' => 'a financial summary', 'noun' => 'summary', 'who' => 'the person who keeps it', 'needs_person' => false],
        'project-budget' => ['record' => 'a project budget', 'noun' => 'budget', 'who' => 'the person who keeps it', 'needs_person' => false],
        'leave-tracker' => ['record' => 'a leave tracker', 'noun' => 'tracker', 'who' => 'the person who keeps it', 'needs_person' => false],
        'attendance-register' => ['record' => 'an attendance register', 'noun' => 'register', 'who' => 'the person who keeps it', 'needs_person' => false],
        'incident-register' => ['record' => 'an incident register', 'noun' => 'register', 'who' => 'the person who keeps it', 'needs_person' => false],
        'maintenance-schedule' => ['record' => 'a maintenance schedule', 'noun' => 'schedule', 'who' => 'the person who keeps it', 'needs_person' => false],
        'stock-register' => ['record' => 'a stock register', 'noun' => 'register', 'who' => 'the person who keeps it', 'needs_person' => false],
        'production-log' => ['record' => 'a production log', 'noun' => 'log', 'who' => 'the person who keeps it', 'needs_person' => false],
        'equipment-hours' => ['record' => 'an equipment hours log', 'noun' => 'log', 'who' => 'the person who keeps it', 'needs_person' => false],
        'customer-register' => ['record' => 'a customer register', 'noun' => 'register', 'who' => 'the person who keeps it', 'needs_person' => false],
        'supplier-register' => ['record' => 'a supplier register', 'noun' => 'register', 'who' => 'the person who keeps it', 'needs_person' => false],
        'procurement-tracker' => ['record' => 'a procurement tracker', 'noun' => 'tracker', 'who' => 'the person who keeps it', 'needs_person' => false],
        'performance-dashboard' => ['record' => 'a monthly performance dashboard', 'noun' => 'dashboard', 'who' => 'the person who keeps it', 'needs_person' => false],
        'risk-register' => ['record' => 'a risk register', 'noun' => 'register', 'who' => 'the person who keeps it', 'needs_person' => false],
        'fixed-asset-register' => ['record' => 'a fixed asset register', 'noun' => 'register', 'who' => 'the person who keeps it', 'needs_person' => false],
        'start-up-costs' => ['record' => 'a start-up costs and first budget workbook', 'noun' => 'workbook', 'who' => 'the person who keeps it', 'needs_person' => false],
        'monthly-budget' => ['record' => 'a monthly business budget', 'noun' => 'budget', 'who' => 'the person who keeps it', 'needs_person' => false],
        'employee-register' => ['record' => 'an employee register', 'noun' => 'register', 'who' => 'the person who keeps it', 'needs_person' => false],
        'lead-sheet' => ['record' => 'a lead sheet', 'noun' => 'sheet', 'who' => 'the person who keeps it', 'needs_person' => false],
        'new-customer-cost-calculator' => ['record' => 'a new customer cost calculator', 'noun' => 'calculator', 'who' => 'the person who keeps it', 'needs_person' => false],
        // Dot.Forms forms, like documents and workbooks, need not be given to anyone.
        'form' => ['record' => 'a form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'customer-enquiry' => ['record' => 'a customer enquiry form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'customer-complaint' => ['record' => 'a customer complaint form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'returns-refund-request' => ['record' => 'a returns and refunds request form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'quotation-request' => ['record' => 'a quotation request form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'client-satisfaction' => ['record' => 'a client satisfaction survey', 'noun' => 'survey', 'who' => 'the person who builds it', 'needs_person' => false],
        'event-registration' => ['record' => 'an event registration form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'supplier-onboarding' => ['record' => 'a supplier onboarding form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'job-application' => ['record' => 'a job application form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'employee-onboarding' => ['record' => 'an employee onboarding form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'leave-application' => ['record' => 'a leave application form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'exit-interview' => ['record' => 'an exit interview form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'training-evaluation' => ['record' => 'a training evaluation form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'expense-claim' => ['record' => 'an expense claim form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'purchase-request' => ['record' => 'a purchase request form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'incident-report' => ['record' => 'an incident report form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'site-inspection' => ['record' => 'a site inspection checklist', 'noun' => 'checklist', 'who' => 'the person who builds it', 'needs_person' => false],
        'maintenance-request' => ['record' => 'a maintenance request form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'equipment-inspection' => ['record' => 'an equipment inspection form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        'marketing-permission' => ['record' => 'a marketing permission form', 'noun' => 'form', 'who' => 'the person who builds it', 'needs_person' => false],
        // Dot.Projects projects: like the others made from a step, they need not be given to anyone; the one who started the run owns it.
        'project' => ['record' => 'a project', 'noun' => 'project', 'who' => 'the person who runs it', 'needs_person' => false],
        'marketing-campaign' => ['record' => 'a marketing campaign project', 'noun' => 'project', 'who' => 'the person who runs it', 'needs_person' => false],
        'product-launch' => ['record' => 'a product launch project', 'noun' => 'project', 'who' => 'the person who runs it', 'needs_person' => false],
        'client-engagement' => ['record' => 'a client engagement project', 'noun' => 'project', 'who' => 'the person who runs it', 'needs_person' => false],
        'lean-improvement' => ['record' => 'an internal improvement project', 'noun' => 'project', 'who' => 'the person who runs it', 'needs_person' => false],
        'works-package' => ['record' => 'a building works package', 'noun' => 'package', 'who' => 'the person who runs it', 'needs_person' => false],
        'scrum-release' => ['record' => 'a software release project', 'noun' => 'project', 'who' => 'the person who runs it', 'needs_person' => false],
        'equipment-installation' => ['record' => 'an equipment installation project', 'noun' => 'project', 'who' => 'the person who runs it', 'needs_person' => false],
        'equipment-deployment' => ['record' => 'an equipment deployment project', 'noun' => 'project', 'who' => 'the person who runs it', 'needs_person' => false],
        'shutdown' => ['record' => 'a planned maintenance shutdown', 'noun' => 'shutdown', 'who' => 'the person who runs it', 'needs_person' => false],
    ],

    /*
    | Procedure documents in Dot.Files (knowledge to execution Phase 3). When a process version is approved, InfoDot saves
    | it as a plain text procedure in the business's Dot.Files library (folder "Procedures"), in the approver's name, and
    | each later approval becomes the next version of the same document. Only for a business that holds Dot.Files.
    | Switching it off stops new saves; documents already in Dot.Files stay there.
    */
    'process_documents' => (bool) env('CONNECT_PROCESS_DOCUMENTS', false),

    /*
    | Processes started by a form (knowledge to execution Phase 3, Dot.Forms). An owner or administrator links a process
    | to one of the business's forms; each new copy of that form then starts a run, in the linker's name, holding a link
    | to the copy in Dot.Forms and never the answers. Switching it off stops new links and new starts; links and runs
    | already made stay.
    */
    'form_starts' => (bool) env('CONNECT_FORM_STARTS', false),

    /*
    | Process reminders through Dot.Notify (knowledge to execution Phase 3). When a step is given to someone, is due
    | tomorrow or is overdue, InfoDot asks Dot.Notify to email the person, signed with InfoDot's own ingest secret (the
    | same value as NOTIFY_INGEST_SECRET_INFODOT on Dot.Notify). Only for a business that holds Dot.Notify; a business
    | chooses which reminders it wants on Dot.Notify's Connected apps page. The in-app notices are sent either way.
    */
    'process_notices' => [
        'enabled' => (bool) env('CONNECT_PROCESS_NOTICES', false),
        'secret' => (string) env('NOTIFY_INGEST_SECRET', ''),
    ],

    /*
    | What each platform is the authority for (the data ownership matrix, R-81 assessment section 9). Another platform
    | may hold a reference to these records (uuid, display label, time read), never a copy of the record itself. A
    | platform that is not listed owns nothing that others reference yet.
    */
    'owns' => [
        'infodot' => ['people', 'companies', 'business_profile', 'membership', 'roles', 'entitlements', 'licences', 'platform_catalogue'],
        'files' => ['files', 'file_versions', 'file_shares'],
        'sheet' => ['spreadsheets'],
        'docs' => ['documents'],
        'finance' => ['ledgers', 'invoices', 'customers', 'suppliers', 'tax'],
        'hr' => ['employees', 'leave', 'payroll_inputs'],
        'projects' => ['projects', 'project_tasks'],
        'tasks' => ['tasks', 'boards'],
        'forms' => ['forms', 'submissions'],
        'engage' => ['agreements', 'signatures'],
        'notify' => ['notifications', 'delivery_log'],
        'analytics' => ['aggregated_figures'],
        'dopemine' => ['points_ledger'],
        'mines' => ['telemetry', 'machines'],
    ],

];
