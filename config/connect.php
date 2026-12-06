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
