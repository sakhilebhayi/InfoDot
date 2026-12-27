<?php

/*
 * Guided onboarding G4: how often a library process usually comes round, for the processes whose every step is worth doing again. Each was
 * read before it was listed. A process that is mostly set up once and then kept going (petty cash, passwords, backups, a risk register) is
 * left out, because starting all of it again would repeat the setting up. It is only a suggestion: the business confirms it with a date.
 */
return [
    'doing-the-daily-food-safety-checks' => ['daily', 'Every day you trade.'],

    'planning-the-week-s-work-and-capacity' => ['weekly', 'The same day every week, such as Thursday for the week ahead.'],
    'reviewing-the-sales-pipeline-each-week' => ['weekly', 'The same day every week, such as Monday.'],
    'posting-on-social-media-every-week' => ['weekly', 'The day you plan and post.'],
    'running-the-weekly-staff-meeting' => ['weekly', 'The day of the meeting.'],

    'monthly-bookkeeping-close' => ['monthly', 'The first week of the new month, once the bank statement is available.'],
    'monthly-payroll-and-emp201' => ['monthly', 'The day of the pay run.'],
    'monthly-stock-count' => ['monthly', 'A quiet day outside trading hours.'],
    'forecasting-cash-flow-each-month' => ['monthly', 'As soon as the month’s books are closed.'],
    'reviewing-the-monthly-management-accounts' => ['monthly', 'A few days after the month’s books are closed.'],
    'paying-suppliers' => ['monthly', 'Your payment run day. Choose every week if you pay weekly.'],
    'keeping-customers-coming-back' => ['monthly', 'The start of the month.'],

    'submitting-the-vat-return' => ['two_monthly', 'The day your VAT period ends. Most vendors file every two months. Choose every month if SARS put you in Category C.'],

    'reviewing-suppliers-every-quarter' => ['quarterly', 'The end of the quarter.'],

    'filing-the-company-annual-return' => ['yearly', 'One month before the anniversary of the company’s registration with CIPC.'],
    'setting-the-yearly-budget' => ['yearly', 'Two to three months before your financial year starts.'],
    'year-end-and-the-annual-financial-statements' => ['yearly', 'One month before your financial year ends.'],
    'filing-the-company-income-tax-return' => ['yearly', 'When the annual financial statements are being prepared.'],
    'setting-yearly-goals-and-reviewing-them-monthly' => ['yearly', 'A month or two before your financial year starts.'],
    'running-the-yearly-compliance-calendar' => ['yearly', 'After your financial year ends.'],
    'running-the-yearly-strategy-review' => ['yearly', 'Two to three months before your financial year starts.'],
    'reviewing-pay-once-a-year' => ['yearly', 'The month you review pay.'],
    'keeping-and-destroying-records-on-time' => ['yearly', 'A fixed date, such as the month after your financial year ends.'],
];
