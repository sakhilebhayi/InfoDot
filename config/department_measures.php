<?php

/*
|--------------------------------------------------------------------------
| Department measures (Business Operating System, release R4)
|--------------------------------------------------------------------------
|
| What a department's page measures, besides the three InfoDot works out from the department's own processes and goals (see
| App\Services\Departments\DepartmentMeasures).
|
|   figures    figures a Dot platform already reports about the whole business: `platform|label` to what the page calls it. The label is the
|              one that platform sends, word for word; one it no longer sends is not shown.
|   suggested  measures no platform reports yet, each offered as a goal: the person who sets goals enters the figures from their own records.
|              `how` says how to work the figure out and `direction` which way is good. None is about one person's pay, absence or health,
|              because everyone who can open the department reads its goals.
|
| A key under `suggested` appears in an address, so it is not renamed.
|
*/

return [
    'executive' => [
        'figures' => ['analytics|Critical alerts' => 'Critical alerts', 'finance|Approvals waiting' => 'Money approvals waiting'],
        'suggested' => [
            'net-profit' => ['title' => 'Raise the net profit margin', 'unit' => 'percent of sales', 'direction' => 'up', 'how' => 'Net profit divided by sales, both without VAT, times 100.'],
            'months-of-cash' => ['title' => 'Keep more months of cash', 'unit' => 'months', 'direction' => 'up', 'how' => 'The bank balance divided by the average paid out a month over the last three months.'],
            'biggest-customer' => ['title' => 'Depend less on the biggest customer', 'unit' => 'percent of sales', 'direction' => 'down', 'how' => 'Sales to the largest customer divided by all sales over the last 12 months, times 100.'],
        ],
    ],
    'administration' => [
        'figures' => ['tasks|Overdue' => 'Tasks overdue', 'files|Share requests waiting' => 'Share requests waiting'],
        'suggested' => [
            'records-on-file' => ['title' => 'Have every required record on file', 'unit' => 'records missing', 'direction' => 'down', 'how' => 'Records on your required list that could not be found, checked once a month.'],
            'renewals-on-time' => ['title' => 'Renew leases, licences and policies in time', 'unit' => 'late renewals a year', 'direction' => 'down', 'how' => 'Leases, licences and policies that expired before they were renewed, over 12 months.'],
        ],
    ],
    'finance' => [
        'figures' => ['finance|Invoices overdue' => 'Invoices overdue', 'finance|Bills overdue' => 'Bills overdue'],
        'suggested' => [
            'debtor-days' => ['title' => 'Get paid in fewer days', 'unit' => 'days', 'direction' => 'down', 'how' => 'What customers owe divided by credit sales in the period, times the days in the period. Use the same VAT basis for both.'],
            'gross-margin' => ['title' => 'Raise the gross margin', 'unit' => 'percent of sales', 'direction' => 'up', 'how' => 'Sales less direct costs, divided by sales, all without VAT, times 100.'],
            'days-to-close' => ['title' => 'Close the month sooner', 'unit' => 'days after month end', 'direction' => 'down', 'how' => 'Days from the end of the month until its books are closed.'],
        ],
    ],
    'people' => [
        'figures' => ['hr|Certificates to renew' => 'Certificates to renew', 'hr|Leave waiting' => 'Leave requests waiting'],
        'suggested' => [
            'people-leaving' => ['title' => 'Keep more of the people we hire', 'unit' => 'people leaving a year', 'direction' => 'down', 'how' => 'People who left in the last 12 months. Below about 20 employees, count them instead of using a percentage.'],
            'training-done' => ['title' => 'Bring required training up to date', 'unit' => 'certificates out of date', 'direction' => 'down', 'how' => 'Certificates the work requires that are missing or have expired.'],
        ],
    ],
    'sales' => [
        'figures' => ['engage|Waiting for signatures' => 'Agreements waiting for signatures', 'forms|New submissions' => 'New form submissions'],
        'suggested' => [
            'quotes-won' => ['title' => 'Win more of the quotes we send', 'unit' => 'percent of quotes', 'direction' => 'up', 'how' => 'Quotes won divided by quotes decided, times 100. Leave out the ones still open.'],
            'average-sale' => ['title' => 'Raise the average sale', 'unit' => 'rand', 'direction' => 'up', 'how' => 'The value of sales divided by the number of sales.'],
            'days-to-win' => ['title' => 'Win work in fewer days', 'unit' => 'days', 'direction' => 'down', 'how' => 'The average number of days from a first enquiry to an accepted quote.'],
        ],
    ],
    'marketing' => [
        'figures' => ['design|Reviews waiting' => 'Designs waiting for review', 'press|Reviews waiting' => 'Decks waiting for review'],
        'suggested' => [
            'cost-to-win' => ['title' => 'Spend less to win a customer', 'unit' => 'rand a customer', 'direction' => 'down', 'how' => 'Marketing spend divided by new paying customers in the same period.'],
            'enquiries-to-sales' => ['title' => 'Turn more enquiries into sales', 'unit' => 'percent of enquiries', 'direction' => 'up', 'how' => 'New paying customers divided by enquiries, times 100. Ask each one how they heard about you and keep the answer.'],
        ],
    ],
    'operations' => [
        'figures' => ['tasks|Overdue' => 'Tasks overdue', 'assets|Work orders overdue' => 'Work orders overdue'],
        'suggested' => [
            'on-time-in-full' => ['title' => 'Finish more jobs complete and on time', 'unit' => 'percent of jobs', 'direction' => 'up', 'how' => 'Orders or jobs finished in full by the promised date, divided by all that were due, times 100.'],
            'redone-work' => ['title' => 'Redo less work', 'unit' => 'jobs redone a month', 'direction' => 'down', 'how' => 'Jobs done again and items rejected in the month.'],
            'cost-against-quote' => ['title' => 'Keep job costs within the quote', 'unit' => 'percent of quoted cost', 'direction' => 'down', 'how' => 'Actual cost divided by quoted cost for each finished job, times 100, averaged.'],
        ],
    ],
    'procurement' => [
        'figures' => ['finance|Bills overdue' => 'Bills overdue', 'finance|Bills due this week' => 'Bills due this week'],
        'suggested' => [
            'suppliers-on-time' => ['title' => 'Get more deliveries complete and on time', 'unit' => 'percent of deliveries', 'direction' => 'up', 'how' => 'Deliveries that arrived complete and on time, divided by all deliveries, times 100. Read it from the delivery notes.'],
            'days-of-stock' => ['title' => 'Hold less stock', 'unit' => 'days of stock', 'direction' => 'down', 'how' => 'Stock at cost divided by cost of sales in the period, times the days in the period.'],
            'stock-loss' => ['title' => 'Lose less stock', 'unit' => 'rand a month', 'direction' => 'down', 'how' => 'Stock in the books less stock counted, at cost.'],
        ],
    ],
    'service' => [
        'figures' => ['forms|New submissions' => 'New form submissions', 'emall|Returns to answer' => 'Returns to answer'],
        'suggested' => [
            'complaints' => ['title' => 'Get fewer complaints', 'unit' => 'complaints per 100 orders', 'direction' => 'down', 'how' => 'Complaints divided by orders, times 100.'],
            'first-reply' => ['title' => 'Answer customers sooner', 'unit' => 'hours to a first reply', 'direction' => 'down', 'how' => 'Put the hours from each request to its first real answer in order and take the middle one.'],
            'repeat-customers' => ['title' => 'Bring more customers back', 'unit' => 'percent of customers', 'direction' => 'up', 'how' => 'Customers this period who bought before, divided by all customers this period, times 100.'],
        ],
    ],
    'it' => [
        'figures' => ['assets|Support calls past their time' => 'Support calls past their time', 'agents|Failed runs this week' => 'Failed agent runs this week'],
        'suggested' => [
            'backup-tested' => ['title' => 'Test the backup more often', 'unit' => 'days since the last test', 'direction' => 'down', 'how' => 'Days since a backup was last restored in a test and worked.'],
            'two-step-sign-in' => ['title' => 'Protect every important account', 'unit' => 'accounts without two step sign in', 'direction' => 'down', 'how' => 'Important accounts, such as banking and email, that do not ask for a second step to sign in.'],
        ],
    ],
    'legal' => [
        'figures' => ['engage|Expiring this week' => 'Agreements expiring this week', 'files|Shared outside the company' => 'Files shared outside the business'],
        'suggested' => [
            'legal-dates' => ['title' => 'Meet every legal date', 'unit' => 'dates missed a year', 'direction' => 'down', 'how' => 'Returns, renewals and filings done after their due date, over 12 months.'],
            'penalties' => ['title' => 'Pay no penalties or interest', 'unit' => 'rand a year', 'direction' => 'down', 'how' => 'Penalties and interest paid in the last 12 months.'],
            'signed-contracts' => ['title' => 'Have a signed copy of every contract', 'unit' => 'contracts without one', 'direction' => 'down', 'how' => 'Active contracts with no signed copy on file.'],
        ],
    ],
    'projects' => [
        'figures' => ['projects|Tasks overdue' => 'Project tasks overdue', 'tasks|Overdue' => 'Tasks overdue'],
        'suggested' => [
            'finished-on-time' => ['title' => 'Finish more projects on time', 'unit' => 'percent of projects', 'direction' => 'up', 'how' => 'Projects finished by the agreed date, divided by all projects finished, times 100.'],
            'cost-against-budget' => ['title' => 'Keep projects within budget', 'unit' => 'percent of budget', 'direction' => 'down', 'how' => 'Actual cost divided by the agreed budget with approved changes, times 100.'],
        ],
    ],
    'research' => [
        'figures' => ['projects|Tasks overdue' => 'Project tasks overdue', 'analytics|Recommendations to consider' => 'Recommendations to consider'],
        'suggested' => [
            'new-product-sales' => ['title' => 'Sell more of what is new', 'unit' => 'percent of sales', 'direction' => 'up', 'how' => 'Sales of items launched in the last 12 months, divided by all sales, times 100.'],
            'tests-decided' => ['title' => 'End every test with a decision', 'unit' => 'tests without a decision', 'direction' => 'down', 'how' => 'Finished tests with no written decision to go ahead or stop.'],
        ],
    ],
];
