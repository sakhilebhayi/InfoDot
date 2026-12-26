<?php

/*
|--------------------------------------------------------------------------
| Departments
|--------------------------------------------------------------------------
|
| Business Operating System, release R1: the one list of departments a business can switch on, in the order they are shown. InfoDot owns
| this list; the Dot platforms refer to it.
|
|   name        what the department is called
|   plain_name  what it is called for a business run by one person
|   about       one line on what it looks after
|   processes   the library processes that belong to it. Each general process has exactly one home; the creative industry processes are about
|               starting one kind of business and belong to none, so a business places its own copy itself.
|
| A key is stored on processes, goals and departments, so it is never renamed.
|
*/

return [
    'executive' => [
        'name' => 'Executive management',
        'plain_name' => 'My business',
        'about' => 'Where the business is going, who owns what, and how it is doing.',
        'processes' => [
            'writing-a-one-page-business-plan',
            'choosing-a-legal-structure',
            'agreeing-ownership-and-roles-between-founders',
            'drawing-the-first-organisation-chart-and-roles',
            'setting-yearly-goals-and-reviewing-them-monthly',
            'running-the-yearly-strategy-review',
            'building-a-monthly-performance-dashboard',
            'holding-board-and-shareholder-meetings',
            'setting-up-departments-as-the-business-grows',
            'opening-a-second-location',
            'entering-a-new-market-or-area',
            'forming-a-partnership-or-joint-venture',
            'planning-succession-for-key-people',
            'selling-or-buying-a-business',
            'closing-a-business-properly',
        ],
    ],
    'administration' => [
        'name' => 'Administration',
        'plain_name' => 'Office',
        'about' => 'Records, premises and the day to day running of the office.',
        'processes' => [
            'setting-up-business-records-and-a-filing-system',
            'keeping-and-destroying-records-on-time',
            'running-the-weekly-staff-meeting',
            'finding-and-leasing-premises',
        ],
    ],
    'finance' => [
        'name' => 'Finance',
        'plain_name' => 'Money',
        'about' => 'Money in and out, tax, and what the figures say.',
        'processes' => [
            'working-out-start-up-costs-and-a-first-budget',
            'setting-prices-that-cover-your-costs',
            'opening-the-business-bank-account',
            'registering-for-income-tax-and-provisional-tax',
            'deciding-whether-to-register-for-vat',
            'setting-up-bookkeeping-from-day-one',
            'tracking-expenses-and-receipts',
            'invoicing-and-following-up',
            'monthly-bookkeeping-close',
            'monthly-payroll-and-emp201',
            'paying-suppliers',
            'handling-petty-cash',
            'approving-and-paying-expense-claims',
            'forecasting-cash-flow-each-month',
            'reviewing-the-monthly-management-accounts',
            'setting-the-yearly-budget',
            'submitting-the-vat-return',
            'paying-provisional-tax',
            'filing-the-company-income-tax-return',
            'year-end-and-the-annual-financial-statements',
            'keeping-a-fixed-asset-register',
            'preventing-fraud-and-checking-payment-details',
            'getting-ready-for-investors-or-a-loan',
            'applying-for-a-government-grant-or-incentive',
            'reviewing-doubtful-debts-and-writing-off-bad-debts',
        ],
    ],
    'people' => [
        'name' => 'People and HR',
        'plain_name' => 'People',
        'about' => 'Hiring, leave, training, pay reviews and fair treatment at work.',
        'processes' => [
            'writing-the-first-company-policies',
            'writing-a-job-description-and-advert',
            'interviewing-and-choosing-a-candidate',
            'hiring-and-onboarding-an-employee',
            'approving-and-recording-leave',
            'keeping-working-time-and-overtime-records',
            'training-employees-and-keeping-training-records',
            'running-performance-reviews',
            'reviewing-pay-once-a-year',
            'managing-poor-work-performance-fairly',
            'handling-a-disciplinary-matter-fairly',
            'handling-an-employee-grievance',
            'when-an-employee-resigns-or-leaves',
            'appointing-a-manager-or-supervisor',
            'retrenching-employees-fairly',
            'preparing-the-employment-equity-plan-and-report',
            'managing-long-illness-or-injury',
        ],
    ],
    'sales' => [
        'name' => 'Sales',
        'plain_name' => 'Customers',
        'about' => 'Finding customers, quoting and winning the work.',
        'processes' => [
            'finding-your-first-customers',
            'answering-a-customer-enquiry',
            'writing-and-sending-a-quote',
            'reviewing-the-sales-pipeline-each-week',
            'running-a-customer-contract-and-its-renewal',
            'registering-on-the-central-supplier-database',
            'bidding-for-a-government-tender',
            'exporting-for-the-first-time',
        ],
    ],
    'marketing' => [
        'name' => 'Marketing',
        'plain_name' => 'Marketing',
        'about' => 'What the business is known for, and how people hear about it.',
        'processes' => [
            'defining-what-you-sell-and-to-whom',
            'choosing-and-protecting-the-business-name-and-brand',
            'setting-up-a-website-and-online-presence',
            'planning-and-running-a-marketing-campaign',
            'posting-on-social-media-every-week',
        ],
    ],
    'operations' => [
        'name' => 'Operations',
        'plain_name' => 'My work',
        'about' => 'Doing the work and delivering what was sold.',
        'processes' => [
            'taking-and-fulfilling-a-customer-order',
            'delivering-a-service-job-from-booking-to-sign-off',
            'opening-and-closing-the-business-each-day',
            'checking-quality-before-work-goes-out',
            'maintaining-equipment-and-vehicles',
            'writing-standard-operating-procedures',
            'keeping-the-business-running-through-a-power-cut-or-outage',
            'planning-the-week-s-work-and-capacity',
            'managing-subcontractors-from-appointment-to-payment',
        ],
    ],
    'procurement' => [
        'name' => 'Buying and stock',
        'plain_name' => 'Buying and stock',
        'about' => 'Suppliers, orders, deliveries and stock.',
        'processes' => [
            'opening-an-account-with-a-supplier',
            'buying-from-a-supplier',
            'receiving-stock-and-checking-deliveries',
            'reordering-stock-before-it-runs-out',
            'monthly-stock-count',
            'reviewing-suppliers-every-quarter',
            'approving-purchases-and-issuing-purchase-orders',
        ],
    ],
    'service' => [
        'name' => 'Customer service',
        'plain_name' => 'Customer service',
        'about' => 'Looking after customers once they have bought.',
        'processes' => [
            'taking-on-a-new-customer',
            'handling-a-customer-complaint',
            'handling-returns-and-refunds',
            'collecting-and-acting-on-customer-feedback',
            'keeping-customer-records-up-to-date',
            'keeping-customers-coming-back',
            'handling-customer-support-requests',
        ],
    ],
    'it' => [
        'name' => 'IT and systems',
        'plain_name' => 'IT and systems',
        'about' => 'Software, access, backups and the tools people work with.',
        'processes' => [
            'choosing-business-software-and-accounts',
            'managing-passwords-and-system-access',
            'backing-up-business-data',
            'automating-a-repeated-task',
            'responding-to-a-cyber-attack-or-lost-device',
        ],
    ],
    'legal' => [
        'name' => 'Legal, risk and compliance',
        'plain_name' => 'Rules and dates',
        'about' => 'Registrations, licences, contracts, risks and the dates that go with them.',
        'processes' => [
            'registering-the-business',
            'filing-the-company-annual-return',
            'getting-a-trading-licence-and-zoning-approval',
            'writing-customer-terms-and-conditions',
            'writing-a-privacy-notice-and-meeting-popia-basics',
            'getting-a-b-bbee-affidavit-or-certificate',
            'answering-a-request-for-personal-information',
            'responding-to-a-data-breach',
            'running-the-yearly-compliance-calendar',
            'keeping-a-risk-register',
            'getting-business-insurance',
            'making-an-insurance-claim',
            'workplace-health-and-safety-basics',
            'reporting-an-injury-at-work',
            'running-health-and-safety-representatives-and-the-committee',
            'answering-a-legal-claim-or-letter-of-demand',
            'keeping-one-register-of-all-contracts',
        ],
    ],
    'projects' => [
        'name' => 'Projects',
        'plain_name' => 'Projects',
        'about' => 'Work with a start, an end and a budget.',
        'processes' => [
            'running-a-project-from-start-to-finish',
        ],
    ],
    'research' => [
        'name' => 'Research and development',
        'plain_name' => 'New ideas',
        'about' => 'Testing ideas, studying the market and launching new things.',
        'processes' => [
            'testing-a-business-idea',
            'researching-customers-and-the-market',
            'researching-competitors',
            'launching-a-new-product-or-service',
        ],
    ],
];
