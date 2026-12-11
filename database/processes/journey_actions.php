<?php

// Business journey, Phase C3: the Dot platform page a library step opens, chosen by hand for steps where the page clearly fits the work
// (Dot.Finance since it opens the launched company's books, December 2026). slug => list of [step position from 0, the step's title, register key]. A step is
// given its page only while its title still matches, so a moderator's later edit is never overwritten. A moderator can change any of them.
return [
    'testing-a-business-idea' => [[4, 'Work out the startup costs and the break-even point', 'sheet.new_spreadsheet']],
    'working-out-start-up-costs-and-a-first-budget' => [[0, 'List the one-time start-up costs', 'sheet.new_spreadsheet']],
    'setting-prices-that-cover-your-costs' => [[5, 'Keep a dated costing sheet and price list', 'sheet.new_spreadsheet']],
    'forecasting-cash-flow-each-month' => [[0, 'Set up the forecast sheet', 'sheet.new_spreadsheet']],
    'running-a-project-from-start-to-finish' => [[0, 'Agree the goal, the scope and what done looks like in writing', 'projects.new_project']],
    'researching-customers-and-the-market' => [[4, 'Check what you heard with a short survey', 'forms.new_form']],
    'invoicing-and-following-up' => [[2, 'Invoice on the day you deliver', 'finance.new_invoice']],
    'writing-and-sending-a-quote' => [[2, 'Write the quote with everything it should show', 'finance.new_quote'], [6, 'Turn an accepted quote into an order or invoice', 'finance.new_invoice']],
    'taking-and-fulfilling-a-customer-order' => [[6, 'Invoice and give the customer a written record', 'finance.new_invoice']],
    'delivering-a-service-job-from-booking-to-sign-off' => [[5, 'Invoice on the day of sign-off', 'finance.new_invoice']],
    'keeping-customer-records-up-to-date' => [[0, 'Keep customer records in one place', 'finance.new_customer']],
    'running-performance-reviews' => [[5, 'Use one review form for everyone', 'forms.new_form']],
    'writing-the-first-company-policies' => [
        [1, 'Write the working hours and leave policy at or above the BCEA', 'docs.new_document'],
        [3, 'Write the health and safety policy', 'docs.new_document'],
        [4, 'Write the equipment, information and staff privacy policy', 'docs.new_document'],
    ],
    'approving-and-paying-expense-claims' => [[0, 'Write a short expense claims policy', 'docs.new_document']],
    'handling-returns-and-refunds' => [[0, 'Write a returns policy that matches the law', 'docs.new_document']],
    'training-employees-and-keeping-training-records' => [[7, 'Write a yearly training plan linked to performance reviews', 'docs.new_document']],
    'responding-to-a-data-breach' => [[6, 'Write a breach plan before you need it', 'docs.new_document']],
    'managing-passwords-and-system-access' => [[6, 'Write a recovery plan for the key accounts', 'docs.new_document']],
    'workplace-health-and-safety-basics' => [[8, 'Write a safety policy and walk through every month', 'docs.new_document']],
    'preventing-fraud-and-checking-payment-details' => [[6, 'Write a payment-approval policy', 'docs.new_document']],
    'launching-a-new-product-or-service' => [[5, 'Write the launch plan and hold a go or no-go review', 'docs.new_document']],
    'entering-a-new-market-or-area' => [[6, 'Write a market entry plan with review dates', 'docs.new_document']],
    'selling-or-buying-a-business' => [[8, 'Write a 100-day handover plan', 'docs.new_document']],
    'keeping-the-business-running-through-a-power-cut-or-outage' => [[7, 'Write the one-page plan and store a copy off-site', 'docs.new_document']],
    'writing-a-privacy-notice-and-meeting-popia-basics' => [[7, 'Prepare a PAIA manual', 'docs.new_document']],
    'setting-up-business-records-and-a-filing-system' => [[3, 'Set up folders and a naming rule', 'files.upload']],
    'taking-on-a-new-customer' => [[7, 'Keep a customer file and a credit register', 'files.upload']],
    'registering-for-income-tax-and-provisional-tax' => [
        [3, 'Put the provisional tax dates on a tax calendar', 'tasks.add_task'],
        [7, 'Keep a tax file for each year', 'files.upload'],
    ],
    'deciding-whether-to-register-for-vat' => [[7, 'Keep a VAT file', 'files.upload']],
    'choosing-and-protecting-the-business-name-and-brand' => [
        [6, 'Keep proof that you own the brand', 'files.upload'],
        [7, 'Diary renewals and watch for copies', 'tasks.add_task'],
    ],
    'registering-the-business' => [[8, 'Put the yearly filings on a calendar', 'tasks.add_task']],
    'filing-the-company-annual-return' => [[0, 'Diary the anniversary deadline and update contact details', 'tasks.add_task']],
    'finding-and-leasing-premises' => [[7, 'Record every key date and set reminders', 'tasks.add_task']],
    'submitting-the-vat-return' => [[9, 'Keep a VAT filing calendar for the year', 'tasks.add_task']],
    'hiring-and-onboarding-an-employee' => [[2, 'Issue and sign the written particulars on or before day one', 'hr.add_employee']],
    'writing-a-job-description-and-advert' => [[4, 'Place the advert and set the closing date', 'hr.new_vacancy']],
    'approving-and-recording-leave' => [[0, 'Receive the request and check the employee is covered', 'hr.new_leave_request']],
];
