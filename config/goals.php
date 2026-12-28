<?php

/*
|--------------------------------------------------------------------------
| Business goals (business journey, Phase E)
|--------------------------------------------------------------------------
|
| Starter goals a business can choose from, or it writes its own. Each starter says which way a good figure moves (`up` or `down`), the
| unit it is measured in, the library processes that support it (template slugs, offered to link; the business chooses) and the Dot
| platforms where the work is done. Nothing here promises an outcome: a goal is the business's own target, and its progress is the figure
| the business enters. `from` and `to` fill in the figures of a goal that is reached once, such as a first customer.
|
*/

return [

    'starters' => [
        'get-the-first-customer' => [
            'title' => 'Get my first customer',
            'unit' => 'customers who paid',
            'direction' => 'up',
            'from' => 0,
            'to' => 1,
            'processes' => ['defining-what-you-sell-and-to-whom', 'setting-prices-that-cover-your-costs', 'finding-your-first-customers', 'writing-and-sending-a-quote', 'invoicing-and-following-up'],
            'platforms' => ['finance'],
        ],
        'register-the-business' => [
            'title' => 'Register my business',
            'unit' => 'registrations finished',
            'direction' => 'up',
            'from' => 0,
            'to' => 1,
            'processes' => ['choosing-a-legal-structure', 'choosing-and-protecting-the-business-name-and-brand', 'registering-the-business', 'registering-for-income-tax-and-provisional-tax', 'opening-the-business-bank-account'],
            'platforms' => ['files'],
        ],
        'hire-the-first-employee' => [
            'title' => 'Hire my first employee',
            'unit' => 'employees',
            'direction' => 'up',
            'from' => 0,
            'to' => 1,
            'processes' => ['writing-a-job-description-and-advert', 'interviewing-and-choosing-a-candidate', 'hiring-and-onboarding-an-employee', 'monthly-payroll-and-emp201', 'workplace-health-and-safety-basics'],
            'platforms' => ['hr'],
        ],
        'keep-the-books-up-to-date' => [
            'title' => 'Keep my books up to date',
            'unit' => 'months closed on time, in a row',
            'direction' => 'up',
            'processes' => ['setting-up-bookkeeping-from-day-one', 'tracking-expenses-and-receipts', 'monthly-bookkeeping-close', 'forecasting-cash-flow-each-month'],
            'platforms' => ['finance', 'sheet'],
        ],
        'start-selling-online' => [
            'title' => 'Start selling online',
            'unit' => 'online orders a month',
            'direction' => 'up',
            'processes' => ['setting-up-a-website-and-online-presence', 'taking-and-fulfilling-a-customer-order', 'handling-returns-and-refunds', 'posting-on-social-media-every-week'],
            'platforms' => ['emall', 'pulse'],
        ],
        'win-a-government-contract' => [
            'title' => 'Win a government contract',
            'unit' => 'contracts won',
            'direction' => 'up',
            'from' => 0,
            'to' => 1,
            'processes' => ['registering-on-the-central-supplier-database', 'getting-a-b-bbee-affidavit-or-certificate', 'bidding-for-a-government-tender', 'running-a-customer-contract-and-its-renewal'],
            'platforms' => ['docs', 'engage'],
        ],
        'get-a-loan-or-an-investor' => [
            'title' => 'Get a loan or an investor',
            'unit' => 'rand received',
            'direction' => 'up',
            'processes' => ['writing-a-one-page-business-plan', 'reviewing-the-monthly-management-accounts', 'getting-ready-for-investors-or-a-loan', 'applying-for-a-government-grant-or-incentive'],
            'platforms' => ['finance', 'docs'],
        ],
        'launch-something-new' => [
            'title' => 'Launch a new product or service',
            'unit' => 'launches',
            'direction' => 'up',
            'from' => 0,
            'to' => 1,
            'processes' => ['researching-customers-and-the-market', 'launching-a-new-product-or-service', 'setting-prices-that-cover-your-costs', 'planning-and-running-a-marketing-campaign'],
            'platforms' => ['projects'],
        ],
        'open-a-second-location' => [
            'title' => 'Open a second location',
            'unit' => 'locations',
            'direction' => 'up',
            'from' => 1,
            'to' => 2,
            'processes' => ['opening-a-second-location', 'finding-and-leasing-premises', 'writing-standard-operating-procedures', 'appointing-a-manager-or-supervisor'],
            'platforms' => ['projects'],
        ],
        'need-me-less' => [
            'title' => 'Make the business need me less',
            'unit' => 'days a month it runs without me',
            'direction' => 'up',
            'processes' => ['writing-standard-operating-procedures', 'drawing-the-first-organisation-chart-and-roles', 'appointing-a-manager-or-supervisor', 'running-the-weekly-staff-meeting'],
            'platforms' => ['tasks', 'hr'],
        ],
        'bring-customers-back' => [
            'title' => 'Get customers to come back',
            'unit' => 'customers who bought again, a month',
            'direction' => 'up',
            'processes' => ['keeping-customers-coming-back', 'keeping-customer-records-up-to-date', 'collecting-and-acting-on-customer-feedback', 'handling-a-customer-complaint'],
            'platforms' => ['forms'],
        ],
        'increase-monthly-sales' => [
            'title' => 'Increase monthly sales',
            'unit' => 'rand a month',
            'direction' => 'up',
            'processes' => ['reviewing-the-sales-pipeline-each-week', 'planning-and-running-a-marketing-campaign', 'keeping-customers-coming-back', 'setting-prices-that-cover-your-costs', 'finding-your-first-customers'],
            'platforms' => ['finance', 'pulse', 'emall'],
        ],
        'reduce-monthly-costs' => [
            'title' => 'Reduce monthly costs',
            'unit' => 'rand a month',
            'direction' => 'down',
            'processes' => ['reviewing-the-monthly-management-accounts', 'setting-the-yearly-budget', 'reviewing-suppliers-every-quarter', 'tracking-expenses-and-receipts', 'approving-and-paying-expense-claims'],
            'platforms' => ['finance', 'sheet'],
        ],
        'improve-customer-satisfaction' => [
            'title' => 'Improve customer satisfaction',
            'unit' => 'average score out of 10',
            'direction' => 'up',
            'processes' => ['collecting-and-acting-on-customer-feedback', 'handling-a-customer-complaint', 'answering-a-customer-enquiry', 'checking-quality-before-work-goes-out'],
            'platforms' => ['forms', 'engage'],
        ],
        'win-new-customers' => [
            'title' => 'Win new customers',
            'unit' => 'new customers a month',
            'direction' => 'up',
            'processes' => ['finding-your-first-customers', 'answering-a-customer-enquiry', 'taking-on-a-new-customer', 'posting-on-social-media-every-week', 'planning-and-running-a-marketing-campaign'],
            'platforms' => ['pulse', 'engage'],
        ],
        'get-paid-faster' => [
            'title' => 'Get paid faster',
            'unit' => 'days to be paid, on average',
            'direction' => 'down',
            'processes' => ['invoicing-and-following-up', 'writing-customer-terms-and-conditions', 'forecasting-cash-flow-each-month'],
            'platforms' => ['finance'],
        ],
        'deliver-on-time' => [
            'title' => 'Deliver more work on time',
            'unit' => 'percent of jobs on time',
            'direction' => 'up',
            'processes' => ['delivering-a-service-job-from-booking-to-sign-off', 'running-a-project-from-start-to-finish', 'taking-and-fulfilling-a-customer-order', 'writing-standard-operating-procedures'],
            'platforms' => ['projects', 'tasks'],
        ],
        'reduce-stock-losses' => [
            'title' => 'Reduce stock losses',
            'unit' => 'rand lost a month',
            'direction' => 'down',
            'processes' => ['monthly-stock-count', 'receiving-stock-and-checking-deliveries', 'reordering-stock-before-it-runs-out'],
            'platforms' => ['sheet'],
        ],
        'reduce-workplace-injuries' => [
            'title' => 'Reduce injuries at work',
            'unit' => 'injuries a quarter',
            'direction' => 'down',
            'processes' => ['workplace-health-and-safety-basics', 'reporting-an-injury-at-work', 'training-employees-and-keeping-training-records'],
            'platforms' => ['hr'],
        ],
    ],

];
