<?php

/*
|--------------------------------------------------------------------------
| The support desk (the contact page)
|--------------------------------------------------------------------------
| Who an enquiry goes to is decided here, from what the person chose in the list, never from anything they type. Each department has the
| setting that holds its mailbox. Each team has its mailbox on infodot.co.za built in (support@, billing@, security@, privacy@,
| partners@, sales@, management@, executive@) and a setting can change any of them. A team without a usable mailbox goes to `general`. If no mailbox at all is usable, the enquiry is still saved and waits in the staff desk, marked as not yet
| emailed to anyone.
|
| Set on the host (.env), for example:  SUPPORT_TO_GENERAL=...  SUPPORT_TO_TECHNICAL=...  SUPPORT_TO_BILLING=...
*/
return [
    // Every team's enquiries go to InfoDot's support mailbox unless a team has a mailbox of its own set below (owner decision, 2026-12-05).
    'general_to' => env('SUPPORT_TO_GENERAL') ?: (env('CONTACT_TO_ADDRESS') ?: 'support@infodot.co.za'),

    // key => [label shown, what the person is told it is routed to, the setting that holds the mailbox and its value, hint shown under the choice]
    'departments' => [
        'general' => ['label' => 'General enquiries', 'team' => 'General support', 'setting' => 'SUPPORT_TO_GENERAL', 'to' => env('SUPPORT_TO_GENERAL'), 'hint' => 'A question about InfoDot or something that fits nowhere else.'],
        'technical' => ['label' => 'Technical support', 'team' => 'Technical support', 'setting' => 'SUPPORT_TO_TECHNICAL', 'to' => env('SUPPORT_TO_TECHNICAL') ?: 'support@infodot.co.za', 'hint' => 'Something is not working, or shows an error.'],
        'customer' => ['label' => 'Customer support', 'team' => 'Customer support', 'setting' => 'SUPPORT_TO_CUSTOMER', 'to' => env('SUPPORT_TO_CUSTOMER') ?: 'support@infodot.co.za', 'hint' => 'Help using InfoDot or one of its platforms.'],
        'billing' => ['label' => 'Billing and payments', 'team' => 'Billing', 'setting' => 'SUPPORT_TO_BILLING', 'to' => env('SUPPORT_TO_BILLING') ?: 'billing@infodot.co.za', 'hint' => 'A charge, a payment that failed, or a licence.'],
        'account' => ['label' => 'Account and registration', 'team' => 'Account administration', 'setting' => 'SUPPORT_TO_ACCOUNT', 'to' => env('SUPPORT_TO_ACCOUNT') ?: 'support@infodot.co.za', 'hint' => 'Signing in, your email address, your company or who has access.'],
        'security' => ['label' => 'Security', 'team' => 'Security', 'setting' => 'SUPPORT_TO_SECURITY', 'to' => env('SUPPORT_TO_SECURITY') ?: 'security@infodot.co.za', 'hint' => 'A weakness you found, or you think someone else has your account.'],
        'privacy' => ['label' => 'Privacy and your information', 'team' => 'Privacy', 'setting' => 'SUPPORT_TO_PRIVACY', 'to' => env('SUPPORT_TO_PRIVACY') ?: 'privacy@infodot.co.za', 'hint' => 'What InfoDot holds about you, correcting it, or having it removed.'],
        'partnerships' => ['label' => 'Business partnerships', 'team' => 'Business development', 'setting' => 'SUPPORT_TO_PARTNERSHIPS', 'to' => env('SUPPORT_TO_PARTNERSHIPS') ?: 'partners@infodot.co.za', 'hint' => 'Working with InfoDot as a partner.'],
        'sales' => ['label' => 'Sales and commercial enquiries', 'team' => 'Sales', 'setting' => 'SUPPORT_TO_SALES', 'to' => env('SUPPORT_TO_SALES') ?: 'sales@infodot.co.za', 'hint' => 'Plans, pricing for a larger team, or a quote.'],
        'platform' => ['label' => 'Platform-specific support', 'team' => 'Technical support', 'setting' => 'SUPPORT_TO_TECHNICAL', 'to' => env('SUPPORT_TO_TECHNICAL') ?: 'support@infodot.co.za', 'hint' => 'Help with one particular Dot platform. Choose it below.'],
        'management' => ['label' => 'Management', 'team' => 'Management', 'setting' => 'SUPPORT_TO_MANAGEMENT', 'to' => env('SUPPORT_TO_MANAGEMENT') ?: 'management@infodot.co.za', 'hint' => 'Something that needs a decision from the people who run InfoDot.'],
        'executive' => ['label' => 'CEO / Executive office', 'team' => 'Executive office', 'setting' => 'SUPPORT_TO_EXECUTIVE', 'to' => env('SUPPORT_TO_EXECUTIVE') ?: 'executive@infodot.co.za', 'hint' => 'For the executive office only.'],
        'other' => ['label' => 'Other', 'team' => 'General support', 'setting' => 'SUPPORT_TO_GENERAL', 'to' => env('SUPPORT_TO_GENERAL'), 'hint' => 'Anything else. A short subject helps us send it to the right person.'],
    ],

    // Statuses in the order a case moves through them.
    'statuses' => [
        'received' => 'Received',
        'open' => 'Open',
        'in_progress' => 'In progress',
        'awaiting_user' => 'Awaiting user response',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
    ],

    // Written only when InfoDot can keep it. Leave empty and no response time is promised anywhere.
    'response_target' => env('SUPPORT_RESPONSE_TARGET'),

    'attachments' => [
        'max_files' => 3,
        'max_kb' => 5120,
        // extension => the content types a file with that extension may really be (the bytes are checked, not the name)
        'types' => [
            'png' => ['image/png'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'webp' => ['image/webp'],
            'pdf' => ['application/pdf'],
            'txt' => ['text/plain'],
        ],
    ],

    'limits' => [
        'per_email_per_hour' => 3,
        'min_fill_seconds' => 3,
    ],

    // Days an enquiry is kept after it is closed, then removed with its messages and files (POPIA: not kept for ever).
    'retention_days' => (int) env('SUPPORT_RETENTION_DAYS', 730),
];
