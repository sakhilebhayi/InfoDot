<?php

/*
|--------------------------------------------------------------------------
| Business goals (business journey, Phase E)
|--------------------------------------------------------------------------
|
| Starter goals a business can choose from, or it writes its own. Each starter says which way a good figure moves (`up` or `down`), the
| unit it is measured in, the library processes that support it (template slugs, offered to link; the business chooses) and the Dot
| platforms where the work is done. Nothing here promises an outcome: a goal is the business's own target, and its progress is the figure
| the business enters.
|
*/

return [

    'starters' => [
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
