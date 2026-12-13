<?php

// Business journey, Phase C3: the Dot platform page a library step opens, chosen by hand for steps where the page clearly fits the work
// (Dot.Finance since it opens the launched company's books, December 2026). slug => list of [step position from 0, the step's title, register key]. A step is
// given its page only while its title still matches, so a moderator's later edit is never overwritten. A moderator can change any of them.
return [
    'testing-a-business-idea' => [[4, 'Work out the startup costs and the break-even point', 'sheet.start_up_costs', 'sheet.new_spreadsheet']],
    'working-out-start-up-costs-and-a-first-budget' => [[0, 'List the one-time start-up costs', 'sheet.start_up_costs', 'sheet.new_spreadsheet']],
    'setting-prices-that-cover-your-costs' => [[5, 'Keep a dated costing sheet and price list', 'sheet.new_spreadsheet']],
    'forecasting-cash-flow-each-month' => [[0, 'Set up the forecast sheet', 'sheet.new_spreadsheet']],
    'running-a-project-from-start-to-finish' => [[0, 'Agree the goal, the scope and what done looks like in writing', 'projects.new_project'], [1, 'Set the budget, the people and who decides', 'sheet.project_budget']],
    'researching-customers-and-the-market' => [[4, 'Check what you heard with a short survey', 'forms.new_form']],
    'invoicing-and-following-up' => [[2, 'Invoice on the day you deliver', 'finance.new_invoice']],
    'writing-and-sending-a-quote' => [[2, 'Write the quote with everything it should show', 'finance.new_quote'], [6, 'Turn an accepted quote into an order or invoice', 'finance.new_invoice']],
    'taking-and-fulfilling-a-customer-order' => [[6, 'Invoice and give the customer a written record', 'finance.new_invoice']],
    'delivering-a-service-job-from-booking-to-sign-off' => [[5, 'Invoice on the day of sign-off', 'finance.new_invoice']],
    'keeping-customer-records-up-to-date' => [[0, 'Keep customer records in one place', 'finance.new_customer']],
    'running-performance-reviews' => [[5, 'Use one review form for everyone', 'forms.new_form']],
    'writing-the-first-company-policies' => [
        [1, 'Write the working hours and leave policy at or above the BCEA', 'docs.company_policy_pack', 'docs.new_document'],
        [2, 'Write the conduct and discipline rules', 'docs.company_policy_pack'],
        [3, 'Write the health and safety policy', 'docs.company_policy_pack', 'docs.new_document'],
        [4, 'Write the equipment, information and staff privacy policy', 'docs.company_policy_pack', 'docs.new_document'],
    ],
    'approving-and-paying-expense-claims' => [[0, 'Write a short expense claims policy', 'docs.new_document'], [1, 'Submit the claim with the slips', 'forms.expense_claim']],
    'handling-returns-and-refunds' => [[0, 'Write a returns policy that matches the law', 'docs.new_document'], [1, 'Receive the return and check the item and the proof of purchase', 'forms.returns_refund_request']],
    'training-employees-and-keeping-training-records' => [[7, 'Write a yearly training plan linked to performance reviews', 'docs.new_document'], [8, 'Check whether the training made a difference', 'forms.training_evaluation']],
    'responding-to-a-data-breach' => [[6, 'Write a breach plan before you need it', 'docs.new_document']],
    'managing-passwords-and-system-access' => [[6, 'Write a recovery plan for the key accounts', 'docs.new_document']],
    'workplace-health-and-safety-basics' => [[8, 'Write a safety policy and walk through every month', 'docs.new_document']],
    'preventing-fraud-and-checking-payment-details' => [[6, 'Write a payment-approval policy', 'docs.new_document']],
    'launching-a-new-product-or-service' => [[5, 'Write the launch plan and hold a go or no-go review', 'docs.new_document'], [6, 'Plan the launch and announce it', 'projects.product_launch']],
    'entering-a-new-market-or-area' => [[6, 'Write a market entry plan with review dates', 'docs.new_document']],
    'selling-or-buying-a-business' => [[8, 'Write a 100-day handover plan', 'docs.new_document']],
    'keeping-the-business-running-through-a-power-cut-or-outage' => [[7, 'Write the one-page plan and store a copy off-site', 'docs.business_continuity_plan', 'docs.new_document']],
    'writing-a-privacy-notice-and-meeting-popia-basics' => [[7, 'Prepare a PAIA manual', 'docs.new_document']],
    'setting-up-business-records-and-a-filing-system' => [[3, 'Set up folders and a naming rule', 'files.business_records', 'files.upload']],
    'taking-on-a-new-customer' => [[4, 'Set the customer up in your records', 'sheet.customer_register'], [7, 'Keep a customer file and a credit register', 'files.upload']],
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
    'appointing-a-manager-or-supervisor' => [[5, 'Announce the appointment and hand over in stages', 'press.company_announcement']],
    'writing-a-job-description-and-advert' => [[1, 'Write the job description', 'docs.job_description'], [3, 'Write the advert from the job description', 'design.recruitment_poster'], [4, 'Place the advert and set the closing date', 'hr.new_vacancy'], [5, 'Collect the applications safely', 'forms.job_application']],
    'approving-and-recording-leave' => [[0, 'Receive the request and check the employee is covered', 'hr.new_leave_request'], [7, 'Review balances at the end of each cycle', 'sheet.leave_tracker']],
    // Actionable workflows W1 (December 2026): steps that start from a named template on Docs, Sheet, Forms or Projects.
    'answering-a-customer-enquiry' => [[1, 'Write a set first answer and reply quickly', 'docs.customer_service_procedure'], [3, 'Record each enquiry, using the details only for the enquiry', 'forms.customer_enquiry']],
    'when-an-employee-resigns-or-leaves' => [[7, 'Hold an exit conversation', 'forms.exit_interview']],
    'collecting-and-acting-on-customer-feedback' => [[2, 'Ask every customer after the job or delivery', 'forms.client_satisfaction_survey']],
    'reporting-an-injury-at-work' => [
        [1, 'Write down what happened the same day', 'docs.safety_incident_report'],
        [7, 'Keep an incident register that includes near misses', 'sheet.incident_register'],
    ],
    'maintaining-equipment-and-vehicles' => [[7, 'Keep a maintenance log for each item', 'sheet.maintenance_schedule']],
    'tracking-expenses-and-receipts' => [[8, 'Keep an expense register and a missing-slip list', 'sheet.expense_tracker']],
    'reviewing-the-sales-pipeline-each-week' => [[0, 'Put every open opportunity on one list', 'sheet.sales_tracker']],
    'getting-ready-for-investors-or-a-loan' => [[2, 'Build a cash flow forecast that shows the money in use', 'sheet.cash_flow']],
    'running-the-weekly-staff-meeting' => [[7, 'Use a simple meeting note template', 'docs.meeting_notes']],
    'holding-board-and-shareholder-meetings' => [
        [6, 'Keep minutes and resolutions for at least seven years', 'docs.meeting_notes'],
        [8, 'Send board packs with the management accounts', 'docs.board_memorandum'],
    ],
    'planning-and-running-a-marketing-campaign' => [[0, 'Set one goal and one audience', 'projects.marketing_campaign']],

    // Actionable workflows T3 (December 2026): steps that open one of the templates added in Dot.docs #265 and Dot.Sheet #490. A fourth
    // element names the blank page an earlier entry gave the step; the step moves to the template only while it still shows that page.
    'writing-a-one-page-business-plan' => [[1, 'Fill in the nine blocks', 'docs.one_page_business_plan']],
    'writing-standard-operating-procedures' => [[1, 'Write it with the person who does the work', 'docs.standard_operating_procedure']],
    'finding-your-first-customers' => [[2, 'Make a simple offer and a clear ask', 'docs.sales_proposal']],
    'writing-customer-terms-and-conditions' => [[0, 'List what your terms must cover', 'docs.customer_terms_and_conditions']],
    'reviewing-suppliers-every-quarter' => [[2, 'Score each supplier', 'sheet.supplier_register']],
    'opening-an-account-with-a-supplier' => [[6, 'Keep a supplier record with terms and renewal dates', 'sheet.supplier_register']],
    'buying-from-a-supplier' => [[5, 'Record each delivery against the order', 'sheet.procurement_tracker']],
    'building-a-monthly-performance-dashboard' => [[3, 'Build the dashboard on one page or screen', 'sheet.performance_dashboard']],
    'setting-yearly-goals-and-reviewing-them-monthly' => [[6, 'Keep a one-page goals sheet', 'sheet.performance_dashboard']],
    'keeping-a-risk-register' => [[0, 'List what could hurt the business', 'sheet.risk_register']],
    'keeping-a-fixed-asset-register' => [[1, 'Record each asset', 'sheet.fixed_asset_register']],
    'setting-the-yearly-budget' => [[3, 'List overheads line by line', 'sheet.monthly_budget']],

    // Connected template library: the Dot.Forms Priority 1 forms (Dot.Forms #200).
    'handling-a-customer-complaint' => [[0, 'Log the complaint the same day', 'forms.customer_complaint']],
];
