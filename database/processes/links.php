<?php

/*
 * Business navigation N2: how the library's processes connect, in the order a person needs them. Every line was decided by reading the two
 * processes, not by matching words.
 *
 * For each process:
 * - before: what should be in place first, in the words of the process's own "before you start".
 * - next: what usually follows, with the reason a person is shown. A process that repeats may lead back to an earlier one.
 * - instead_of: another process that fits better in the case described.
 * - uses: other processes one of its steps points to. They carry no reason of their own.
 *
 * A line is good practice unless it says otherwise. 'optional' depends on the case. 'law' needs an official source, which the tests check.
 * After a change run: php artisan knowledge:links
 */
return [
    'invoicing-and-following-up' => [
        'next' => [
            'forecasting-cash-flow-each-month' => ['why' => 'Use the dates customers really pay to see what cash is coming.'],
            'reviewing-doubtful-debts-and-writing-off-bad-debts' => ['why' => 'Decide what to do about invoices nobody is going to pay.'],
        ],
    ],
    'monthly-bookkeeping-close' => [
        'next' => [
            'reviewing-the-monthly-management-accounts' => ['why' => 'The books are closed, so read what they say.'],
            'forecasting-cash-flow-each-month' => ['why' => 'Start the forecast from a bank balance you can trust.'],
        ],
    ],
    'registering-the-business' => [
        'next' => [
            'opening-the-business-bank-account' => ['why' => 'Keep the money of the business apart from your own from the first day.'],
            'registering-for-income-tax-and-provisional-tax' => ['why' => 'Get access to eFiling and find out which tax dates apply to you.'],
            'filing-the-company-annual-return' => ['why' => 'A company files an annual return with CIPC every year. Put the date in your calendar now.', 'requirement' => 'law', 'source' => 'https://annualreturns.cipc.co.za/docs/FAQ_Annual_Returns.pdf'],
        ],
    ],
    'filing-the-company-annual-return' => [
        'next' => [
            'running-the-yearly-compliance-calendar' => ['why' => 'Put next year\'s date in the calendar now.'],
        ],
    ],
    'hiring-and-onboarding-an-employee' => [
        'next' => [
            'monthly-payroll-and-emp201' => ['why' => 'A new employer applies to SARS for employees\' tax within 21 business days, unless no employee is liable for tax.', 'requirement' => 'law', 'source' => 'https://www.sars.gov.za/types-of-tax/pay-as-you-earn/registering/'],
            'workplace-health-and-safety-basics' => ['why' => 'You are responsible for the safety of the people you employ.'],
            'training-employees-and-keeping-training-records' => ['why' => 'Teach the work and keep a record of it.'],
        ],
    ],
    'monthly-payroll-and-emp201' => [
        'next' => [
            'keeping-working-time-and-overtime-records' => ['why' => 'Pay is only right when the hours are.'],
            'approving-and-recording-leave' => ['why' => 'Leave changes what is paid, so record it before the pay run.'],
        ],
    ],
    'handling-a-disciplinary-matter-fairly' => [
        'next' => [
            'writing-the-first-company-policies' => ['why' => 'If the rule was not clear, write it down for everyone.'],
        ],
    ],
    'approving-and-recording-leave' => [
        'next' => [
            'planning-the-week-s-work-and-capacity' => ['why' => 'Plan the work around who is there.'],
        ],
    ],
    'handling-a-customer-complaint' => [
        'next' => [
            'collecting-and-acting-on-customer-feedback' => ['why' => 'One complaint may be a pattern. Ask other customers.'],
            'checking-quality-before-work-goes-out' => ['why' => 'Change the check that let the problem through.'],
        ],
    ],
    'buying-from-a-supplier' => [
        'next' => [
            'opening-an-account-with-a-supplier' => ['why' => 'If you will buy from them again, agree terms and open an account.'],
            'receiving-stock-and-checking-deliveries' => ['why' => 'Check what arrives before you sign for it.'],
        ],
    ],
    'monthly-stock-count' => [
        'next' => [
            'reordering-stock-before-it-runs-out' => ['why' => 'You know what you really have, so set the level at which you reorder.'],
        ],
    ],
    'keeping-the-business-running-through-a-power-cut-or-outage' => [
        'next' => [
            'backing-up-business-data' => ['why' => 'Make sure your work survives the outage too.'],
            'keeping-a-risk-register' => ['why' => 'Add what else could stop the business.'],
        ],
    ],
    'testing-a-business-idea' => [
        'next' => [
            'researching-customers-and-the-market' => ['why' => 'People showed interest, so find out who else would buy and how many there are.'],
            'working-out-start-up-costs-and-a-first-budget' => ['why' => 'A tested idea is worth costing before you spend on it.'],
        ],
    ],
    'researching-customers-and-the-market' => [
        'next' => [
            'defining-what-you-sell-and-to-whom' => ['why' => 'You know who the customers are, so decide exactly what you will offer them.'],
            'researching-competitors' => ['why' => 'See who already serves these customers and what they charge.'],
        ],
    ],
    'researching-competitors' => [
        'next' => [
            'defining-what-you-sell-and-to-whom' => ['why' => 'Knowing what others offer helps you say what is different about yours.'],
            'setting-prices-that-cover-your-costs' => ['why' => 'You have seen what others charge, so check what you need to charge.'],
        ],
    ],
    'defining-what-you-sell-and-to-whom' => [
        'next' => [
            'setting-prices-that-cover-your-costs' => ['why' => 'You have decided what you sell, so work out a price that covers it.'],
            'writing-a-one-page-business-plan' => ['why' => 'What you sell and to whom is the heart of a one page plan.'],
        ],
    ],
    'writing-a-one-page-business-plan' => [
        'next' => [
            'choosing-a-legal-structure' => ['why' => 'The plan is clear, so choose how the business will be owned.'],
            'setting-yearly-goals-and-reviewing-them-monthly' => ['why' => 'Turn the plan into a few goals with numbers and dates.'],
        ],
    ],
    'working-out-start-up-costs-and-a-first-budget' => [
        'next' => [
            'choosing-a-legal-structure' => ['why' => 'You know what starting costs, so choose how the business will be owned.'],
            'writing-a-one-page-business-plan' => ['why' => 'Put the costs and the money you need into a plan others can read.'],
        ],
    ],
    'setting-prices-that-cover-your-costs' => [
        'next' => [
            'writing-customer-terms-and-conditions' => ['why' => 'Your prices are set, so write down when and how customers pay them.'],
            'writing-and-sending-a-quote' => ['why' => 'With prices worked out you can quote with confidence.'],
        ],
    ],
    'choosing-a-legal-structure' => [
        'next' => [
            'agreeing-ownership-and-roles-between-founders' => ['why' => 'If you start with others, agree who owns what before you register.'],
            'registering-the-business' => ['why' => 'The structure is chosen, so register it.'],
        ],
    ],
    'agreeing-ownership-and-roles-between-founders' => [
        'next' => [
            'registering-the-business' => ['why' => 'Ownership is agreed, so the registration can show it correctly.'],
        ],
    ],
    'choosing-and-protecting-the-business-name-and-brand' => [
        'next' => [
            'registering-the-business' => ['why' => 'Use the name you chose when you register.'],
            'setting-up-a-website-and-online-presence' => ['why' => 'Put the name where customers will look for it.'],
        ],
    ],
    'opening-the-business-bank-account' => [
        'before' => [
            'registering-the-business' => ['why' => 'For a company, it is registered with CIPC', 'requirement' => 'optional'],
        ],
        'next' => [
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Every payment now goes through one account, so start recording them.'],
            'registering-for-income-tax-and-provisional-tax' => ['why' => 'SARS asks for the bank details of the business.'],
        ],
        'uses' => ['monthly-bookkeeping-close'],
    ],
    'registering-for-income-tax-and-provisional-tax' => [
        'before' => [
            'registering-the-business' => ['why' => 'For a company, it is registered with CIPC', 'requirement' => 'optional'],
            'opening-the-business-bank-account' => ['why' => 'A business bank account'],
        ],
        'next' => [
            'deciding-whether-to-register-for-vat' => ['why' => 'Your tax reference is in place, so check whether you must or want to register for VAT.'],
            'paying-provisional-tax' => ['why' => 'A provisional taxpayer pays income tax during the year, on dates SARS sets.', 'requirement' => 'law', 'source' => 'https://www.sars.gov.za/types-of-tax/provisional-tax/'],
        ],
    ],
    'deciding-whether-to-register-for-vat' => [
        'before' => [
            'registering-for-income-tax-and-provisional-tax' => ['why' => 'The business has an income tax reference and eFiling access'],
        ],
        'next' => [
            'submitting-the-vat-return' => ['why' => 'A registered VAT vendor must send SARS a return for every tax period.', 'requirement' => 'law', 'source' => 'https://www.sars.gov.za/types-of-tax/value-added-tax/obligations-of-a-vat-vendor/'],
            'tracking-expenses-and-receipts' => ['why' => 'You need valid tax invoices to claim VAT back.'],
        ],
        'uses' => ['monthly-bookkeeping-close', 'opening-the-business-bank-account'],
    ],
    'getting-a-trading-licence-and-zoning-approval' => [
        'before' => [
            'registering-the-business' => ['why' => 'The business registered where it applies', 'requirement' => 'optional'],
        ],
        'next' => [
            'getting-business-insurance' => ['why' => 'You may trade from the address, so cover what is in it.'],
            'running-the-yearly-compliance-calendar' => ['why' => 'Licences expire, so write down the renewal date.'],
        ],
    ],
    'setting-up-business-records-and-a-filing-system' => [
        'next' => [
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Your papers have a place, so set up the books they support.'],
            'backing-up-business-data' => ['why' => 'Protect the records you have just put in order.'],
        ],
    ],
    'setting-up-bookkeeping-from-day-one' => [
        'before' => [
            'setting-up-business-records-and-a-filing-system' => ['why' => 'A place to file paper and digital records'],
            'registering-the-business' => ['why' => 'The business registered where it applies', 'requirement' => 'optional'],
        ],
        'next' => [
            'tracking-expenses-and-receipts' => ['why' => 'The books are ready, so capture every slip as you spend.'],
            'monthly-bookkeeping-close' => ['why' => 'Close the books each month so that the figures stay right.'],
        ],
    ],
    'choosing-business-software-and-accounts' => [
        'next' => [
            'managing-passwords-and-system-access' => ['why' => 'You have the accounts, so decide who can get into them.'],
            'backing-up-business-data' => ['why' => 'Make sure the work in them can be recovered.'],
        ],
    ],
    'getting-business-insurance' => [
        'next' => [
            'keeping-a-fixed-asset-register' => ['why' => 'A list of what you own supports a claim.'],
            'keeping-a-risk-register' => ['why' => 'Insurance covers some risks. Write down the others and what you will do about them.'],
        ],
        'uses' => ['registering-the-business'],
    ],
    'finding-and-leasing-premises' => [
        'next' => [
            'getting-a-trading-licence-and-zoning-approval' => ['why' => 'Check that you may trade from the address.'],
            'getting-business-insurance' => ['why' => 'Cover the premises and what is in them before you move in.'],
            'opening-and-closing-the-business-each-day' => ['why' => 'Agree who opens, who locks up and what they check.'],
        ],
    ],
    'tracking-expenses-and-receipts' => [
        'before' => [
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Books and a chart of accounts'],
            'setting-up-business-records-and-a-filing-system' => ['why' => 'A folder per month for slips'],
            'opening-the-business-bank-account' => ['why' => 'A business bank account used only for the business'],
        ],
        'next' => [
            'monthly-bookkeeping-close' => ['why' => 'The slips are captured, so match them to the bank each month.'],
        ],
    ],
    'writing-customer-terms-and-conditions' => [
        'before' => [
            'defining-what-you-sell-and-to-whom' => ['why' => 'A clear description of what you sell and to whom'],
            'setting-prices-that-cover-your-costs' => ['why' => 'Prices set'],
        ],
        'next' => [
            'writing-and-sending-a-quote' => ['why' => 'Send your terms with every quote.'],
            'taking-on-a-new-customer' => ['why' => 'Get each new customer to accept the terms at the start.'],
        ],
        'uses' => ['handling-a-customer-complaint', 'invoicing-and-following-up'],
    ],
    'writing-a-privacy-notice-and-meeting-popia-basics' => [
        'before' => [
            'registering-the-business' => ['why' => 'The business registered where it applies', 'requirement' => 'optional'],
        ],
        'next' => [
            'managing-passwords-and-system-access' => ['why' => 'Limit who can open the personal information you keep.'],
            'responding-to-a-data-breach' => ['why' => 'Know what to do before anything goes wrong.'],
        ],
        'uses' => ['choosing-business-software-and-accounts', 'setting-up-business-records-and-a-filing-system'],
    ],
    'writing-the-first-company-policies' => [
        'before' => [
            'hiring-and-onboarding-an-employee' => ['why' => 'Written particulars of employment for each employee'],
        ],
        'next' => [
            'training-employees-and-keeping-training-records' => ['why' => 'A policy works once everyone has been taken through it.'],
            'approving-and-recording-leave' => ['why' => 'Put the leave rule into daily use.'],
        ],
        'uses' => ['handling-a-disciplinary-matter-fairly', 'registering-the-business', 'writing-a-privacy-notice-and-meeting-popia-basics'],
    ],
    'drawing-the-first-organisation-chart-and-roles' => [
        'before' => [
            'agreeing-ownership-and-roles-between-founders' => ['why' => 'Founders who share ownership have agreed their roles', 'requirement' => 'optional'],
        ],
        'next' => [
            'writing-a-job-description-and-advert' => ['why' => 'The chart shows which role is missing. Describe it before you advertise.'],
            'writing-standard-operating-procedures' => ['why' => 'You know who does what, so write down how it is done.'],
        ],
        'uses' => ['hiring-and-onboarding-an-employee'],
    ],
    'getting-a-b-bbee-affidavit-or-certificate' => [
        'before' => [
            'registering-the-business' => ['why' => 'The business is registered'],
            'monthly-bookkeeping-close' => ['why' => 'Financial statements or management accounts for the latest financial year'],
        ],
        'next' => [
            'registering-on-the-central-supplier-database' => ['why' => 'Government buyers look at your B-BBEE status on this database.'],
        ],
    ],
    'registering-on-the-central-supplier-database' => [
        'before' => [
            'registering-the-business' => ['why' => 'The business is registered'],
            'getting-a-b-bbee-affidavit-or-certificate' => ['why' => 'Valid B-BBEE proof'],
        ],
        'next' => [
            'bidding-for-a-government-tender' => ['why' => 'You are on the database, so you can answer tenders and requests for quotes.'],
        ],
    ],
    'answering-a-customer-enquiry' => [
        'before' => [
            'defining-what-you-sell-and-to-whom' => ['why' => 'A clear description of what you sell and to whom'],
            'setting-prices-that-cover-your-costs' => ['why' => 'A price list or a way to work out prices'],
        ],
        'next' => [
            'writing-and-sending-a-quote' => ['why' => 'You know what the customer needs, so send a price.'],
            'reviewing-the-sales-pipeline-each-week' => ['why' => 'Keep a list of open enquiries so that none is forgotten.'],
        ],
        'uses' => ['writing-a-privacy-notice-and-meeting-popia-basics'],
    ],
    'writing-and-sending-a-quote' => [
        'before' => [
            'setting-prices-that-cover-your-costs' => ['why' => 'Prices worked out from your costs'],
            'writing-customer-terms-and-conditions' => ['why' => 'Written terms and conditions'],
            'deciding-whether-to-register-for-vat' => ['why' => 'Knowing whether you are registered for VAT'],
        ],
        'next' => [
            'taking-on-a-new-customer' => ['why' => 'The quote is accepted, so set the customer up properly.'],
            'invoicing-and-following-up' => ['why' => 'Once the work is agreed, invoice it and follow up on the payment.'],
        ],
        'uses' => ['answering-a-customer-enquiry'],
    ],
    'taking-on-a-new-customer' => [
        'before' => [
            'writing-customer-terms-and-conditions' => ['why' => 'Written customer terms and conditions'],
            'writing-a-privacy-notice-and-meeting-popia-basics' => ['why' => 'A privacy notice'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'A way to record customers and invoices'],
        ],
        'next' => [
            'taking-and-fulfilling-a-customer-order' => ['why' => 'The customer is set up, so take the first order.'],
            'invoicing-and-following-up' => ['why' => 'Send the first invoice on the terms you agreed.'],
        ],
    ],
    'opening-an-account-with-a-supplier' => [
        'before' => [
            'buying-from-a-supplier' => ['why' => 'A supplier you have chosen and checked'],
            'registering-the-business' => ['why' => 'A business bank account and up-to-date CIPC annual returns'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'A way to record supplier invoices and payments'],
        ],
        'next' => [
            'approving-purchases-and-issuing-purchase-orders' => ['why' => 'The account is open, so agree who may order on it.'],
            'receiving-stock-and-checking-deliveries' => ['why' => 'Check what arrives against what you ordered.'],
            'paying-suppliers' => ['why' => 'Pay on the terms you agreed, after checking the bank details.'],
        ],
    ],
    'finding-your-first-customers' => [
        'before' => [
            'defining-what-you-sell-and-to-whom' => ['why' => 'A clear description of what you sell and to whom'],
            'researching-customers-and-the-market' => ['why' => 'Some research on your customers'],
            'setting-prices-that-cover-your-costs' => ['why' => 'A price that covers your costs'],
        ],
        'next' => [
            'answering-a-customer-enquiry' => ['why' => 'People will start asking, so answer all of them the same good way.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Your first customers can tell you what to improve.'],
        ],
        'uses' => ['writing-a-privacy-notice-and-meeting-popia-basics'],
    ],
    'setting-up-a-website-and-online-presence' => [
        'before' => [
            'choosing-and-protecting-the-business-name-and-brand' => ['why' => 'A business name'],
            'choosing-business-software-and-accounts' => ['why' => 'A business email address and protected accounts'],
            'writing-customer-terms-and-conditions' => ['why' => 'Customer terms if you sell online', 'requirement' => 'optional'],
        ],
        'next' => [
            'posting-on-social-media-every-week' => ['why' => 'Give people a reason to find you again.'],
            'answering-a-customer-enquiry' => ['why' => 'The site will bring questions, so agree who answers and how fast.'],
        ],
        'uses' => ['defining-what-you-sell-and-to-whom', 'handling-a-customer-complaint', 'writing-a-privacy-notice-and-meeting-popia-basics'],
    ],
    'paying-suppliers' => [
        'before' => [
            'opening-the-business-bank-account' => ['why' => 'A business bank account with online banking'],
            'opening-an-account-with-a-supplier' => ['why' => 'A supplier record with confirmed bank details and payment terms'],
            'buying-from-a-supplier' => ['why' => 'Orders and signed delivery notes for what you buy'],
        ],
        'next' => [
            'preventing-fraud-and-checking-payment-details' => ['why' => 'A changed bank account is a common trick. Agree how you check.'],
            'monthly-bookkeeping-close' => ['why' => 'Match the payments to the bank statement.'],
        ],
        'uses' => ['tracking-expenses-and-receipts'],
    ],
    'handling-petty-cash' => [
        'before' => [
            'opening-the-business-bank-account' => ['why' => 'A business bank account'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'A chart of accounts and a way to record expenses'],
        ],
        'next' => [
            'monthly-bookkeeping-close' => ['why' => 'Take the petty cash slips into the books each month.'],
        ],
        'uses' => ['tracking-expenses-and-receipts'],
    ],
    'approving-and-paying-expense-claims' => [
        'before' => [
            'setting-up-bookkeeping-from-day-one' => ['why' => 'A chart of accounts and a way to record expenses'],
            'tracking-expenses-and-receipts' => ['why' => 'A way to capture and file slips'],
            'monthly-payroll-and-emp201' => ['why' => 'For employees, a payroll that runs each month', 'requirement' => 'optional'],
        ],
        'next' => [
            'monthly-bookkeeping-close' => ['why' => 'Record the claims in the month they belong to.'],
        ],
    ],
    'forecasting-cash-flow-each-month' => [
        'before' => [
            'monthly-bookkeeping-close' => ['why' => 'Books that are up to date each month'],
            'invoicing-and-following-up' => ['why' => 'A list of unpaid customer invoices'],
            'opening-the-business-bank-account' => ['why' => 'A separate business bank account'],
        ],
        'next' => [
            'setting-the-yearly-budget' => ['why' => 'A few months of forecasts make a better budget.'],
        ],
        'uses' => ['monthly-payroll-and-emp201'],
    ],
    'reviewing-the-monthly-management-accounts' => [
        'before' => [
            'monthly-bookkeeping-close' => ['why' => 'Books closed and reconciled for the month'],
            'setting-the-yearly-budget' => ['why' => 'A budget for the year'],
            'forecasting-cash-flow-each-month' => ['why' => 'A cash forecast'],
        ],
        'next' => [
            'forecasting-cash-flow-each-month' => ['why' => 'Take what you learned into the next months.'],
            'building-a-monthly-performance-dashboard' => ['why' => 'Put the few figures that matter on one page.'],
        ],
        'uses' => ['setting-prices-that-cover-your-costs'],
    ],
    'setting-the-yearly-budget' => [
        'before' => [
            'monthly-bookkeeping-close' => ['why' => 'At least some months of trading figures from closed books'],
            'registering-for-income-tax-and-provisional-tax' => ['why' => 'Knowing which taxes to budget for'],
            'deciding-whether-to-register-for-vat' => ['why' => 'Knowing whether you charge VAT'],
        ],
        'next' => [
            'reviewing-the-monthly-management-accounts' => ['why' => 'Compare each month with the budget you approved.'],
            'setting-yearly-goals-and-reviewing-them-monthly' => ['why' => 'Give the money in the budget a goal.'],
        ],
        'instead_of' => [
            'working-out-start-up-costs-and-a-first-budget' => ['why' => 'Use this if you have not opened yet, or only just have.'],
        ],
        'uses' => ['forecasting-cash-flow-each-month', 'monthly-payroll-and-emp201', 'setting-prices-that-cover-your-costs'],
    ],
    'submitting-the-vat-return' => [
        'before' => [
            'deciding-whether-to-register-for-vat' => ['why' => 'The business is registered for VAT and has its notice of registration'],
            'monthly-bookkeeping-close' => ['why' => 'Books closed monthly'],
            'tracking-expenses-and-receipts' => ['why' => 'Slips and invoices captured as you go'],
        ],
        'next' => [
            'running-the-yearly-compliance-calendar' => ['why' => 'Put the next VAT dates where nobody can miss them.'],
        ],
    ],
    'paying-provisional-tax' => [
        'before' => [
            'registering-for-income-tax-and-provisional-tax' => ['why' => 'You know you are a provisional taxpayer and have eFiling access with provisional tax on the profile'],
            'monthly-bookkeeping-close' => ['why' => 'Books closed monthly'],
        ],
        'next' => [
            'filing-the-company-income-tax-return' => ['why' => 'The return at the end of the year settles what you paid during it.'],
            'running-the-yearly-compliance-calendar' => ['why' => 'Put the next payment date where nobody can miss it.'],
        ],
    ],
    'filing-the-company-income-tax-return' => [
        'before' => [
            'registering-the-business' => ['why' => 'The company is registered with CIPC'],
            'registering-for-income-tax-and-provisional-tax' => ['why' => 'The company has an income tax reference and eFiling access'],
            'year-end-and-the-annual-financial-statements' => ['why' => 'The year\'s books closed and the annual financial statements under way'],
        ],
        'next' => [
            'setting-the-yearly-budget' => ['why' => 'Plan the new year with the final figures of the old one.'],
        ],
    ],
    'year-end-and-the-annual-financial-statements' => [
        'before' => [
            'monthly-bookkeeping-close' => ['why' => 'Books kept every month'],
            'keeping-a-fixed-asset-register' => ['why' => 'A fixed asset register'],
        ],
        'next' => [
            'filing-the-company-income-tax-return' => ['why' => 'A company sends SARS an income tax return for every financial year.', 'requirement' => 'law', 'source' => 'https://www.sars.gov.za/faq/faq-when-must-the-itr14-return-be-submitted-to-sars/'],
            'filing-the-company-annual-return' => ['why' => 'CIPC asks for the statements, or a short financial form, with the annual return.'],
        ],
        'uses' => ['invoicing-and-following-up', 'monthly-stock-count'],
    ],
    'keeping-a-fixed-asset-register' => [
        'before' => [
            'monthly-bookkeeping-close' => ['why' => 'Books kept every month'],
            'tracking-expenses-and-receipts' => ['why' => 'Purchase invoices kept'],
            'getting-business-insurance' => ['why' => 'An insurance policy, or a plan to get one'],
        ],
        'next' => [
            'maintaining-equipment-and-vehicles' => ['why' => 'You know what you own, so plan its services.'],
            'getting-business-insurance' => ['why' => 'Check that what is on the list is covered.'],
        ],
        'uses' => ['year-end-and-the-annual-financial-statements'],
    ],
    'taking-and-fulfilling-a-customer-order' => [
        'before' => [
            'writing-and-sending-a-quote' => ['why' => 'A price list or quote for what you sell'],
            'invoicing-and-following-up' => ['why' => 'A way to invoice and agreed payment terms'],
            'monthly-stock-count' => ['why' => 'A stock list you trust'],
            'setting-up-a-website-and-online-presence' => ['why' => 'For online sales, a website with the required information', 'requirement' => 'optional'],
        ],
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The order is delivered, so send the invoice.'],
            'checking-quality-before-work-goes-out' => ['why' => 'Catch a mistake before the customer does.'],
        ],
        'uses' => ['buying-from-a-supplier', 'handling-returns-and-refunds', 'taking-on-a-new-customer'],
    ],
    'handling-returns-and-refunds' => [
        'before' => [
            'writing-customer-terms-and-conditions' => ['why' => 'Written customer terms'],
            'handling-a-customer-complaint' => ['why' => 'A way to handle disputes'],
        ],
        'next' => [
            'checking-quality-before-work-goes-out' => ['why' => 'Look at why things come back and check for it before they go out.'],
        ],
        'uses' => ['buying-from-a-supplier'],
    ],
    'delivering-a-service-job-from-booking-to-sign-off' => [
        'before' => [
            'writing-and-sending-a-quote' => ['why' => 'A price list and quote template'],
            'invoicing-and-following-up' => ['why' => 'A way to invoice and agreed payment terms'],
            'handling-a-customer-complaint' => ['why' => 'A way to handle disputes'],
        ],
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The customer has signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'reviewing-the-sales-pipeline-each-week' => [
        'before' => [
            'answering-a-customer-enquiry' => ['why' => 'A way to receive and answer enquiries'],
            'writing-and-sending-a-quote' => ['why' => 'A way to price and send quotes'],
        ],
        'next' => [
            'keeping-customers-coming-back' => ['why' => 'Existing customers are the other half of your sales.'],
            'forecasting-cash-flow-each-month' => ['why' => 'Likely sales belong in the cash forecast.'],
        ],
        'uses' => ['finding-your-first-customers', 'invoicing-and-following-up', 'taking-on-a-new-customer'],
    ],
    'planning-and-running-a-marketing-campaign' => [
        'before' => [
            'defining-what-you-sell-and-to-whom' => ['why' => 'A clear offer'],
            'setting-prices-that-cover-your-costs' => ['why' => 'A price for the offer'],
            'answering-a-customer-enquiry' => ['why' => 'A way to answer enquiries'],
            'writing-a-privacy-notice-and-meeting-popia-basics' => ['why' => 'A privacy notice and basic POPIA practices'],
        ],
        'next' => [
            'answering-a-customer-enquiry' => ['why' => 'A campaign brings enquiries. Answer them while people are interested.'],
            'reviewing-the-sales-pipeline-each-week' => ['why' => 'See which of the new enquiries turn into sales.'],
        ],
        'uses' => ['finding-your-first-customers', 'researching-customers-and-the-market'],
    ],
    'posting-on-social-media-every-week' => [
        'before' => [
            'setting-up-a-website-and-online-presence' => ['why' => 'Business pages on at least one platform in the business\'s name'],
            'writing-a-privacy-notice-and-meeting-popia-basics' => ['why' => 'A privacy notice'],
        ],
        'next' => [
            'planning-and-running-a-marketing-campaign' => ['why' => 'You know which posts people respond to, so plan a campaign around them.'],
        ],
        'uses' => ['answering-a-customer-enquiry', 'finding-your-first-customers', 'handling-a-customer-complaint'],
    ],
    'collecting-and-acting-on-customer-feedback' => [
        'before' => [
            'writing-a-privacy-notice-and-meeting-popia-basics' => ['why' => 'A privacy notice'],
            'handling-a-customer-complaint' => ['why' => 'A complaint routine'],
            'setting-up-a-website-and-online-presence' => ['why' => 'A Google Business Profile or other review page, if you use one', 'requirement' => 'optional'],
        ],
        'next' => [
            'keeping-customers-coming-back' => ['why' => 'You know what customers value, so give them a reason to return.'],
            'checking-quality-before-work-goes-out' => ['why' => 'Turn repeated remarks into something you check every time.'],
        ],
        'instead_of' => [
            'answering-a-customer-enquiry' => ['why' => 'Use this for questions from people who have not bought yet.'],
        ],
        'uses' => ['finding-your-first-customers', 'keeping-customer-records-up-to-date'],
    ],
    'keeping-customer-records-up-to-date' => [
        'before' => [
            'writing-a-privacy-notice-and-meeting-popia-basics' => ['why' => 'A privacy notice and a registered Information Officer'],
            'taking-on-a-new-customer' => ['why' => 'A way to set up new customers'],
        ],
        'next' => [
            'keeping-and-destroying-records-on-time' => ['why' => 'Delete the details you no longer have a reason to keep.'],
        ],
    ],
    'running-a-customer-contract-and-its-renewal' => [
        'before' => [
            'writing-and-sending-a-quote' => ['why' => 'A signed contract or accepted quote'],
            'writing-customer-terms-and-conditions' => ['why' => 'Standard customer terms'],
            'invoicing-and-following-up' => ['why' => 'A way to invoice and follow up'],
        ],
        'next' => [
            'keeping-one-register-of-all-contracts' => ['why' => 'Put every contract and its dates on one list.'],
        ],
        'uses' => ['handling-a-customer-complaint', 'keeping-customer-records-up-to-date', 'setting-prices-that-cover-your-costs'],
    ],
    'writing-a-job-description-and-advert' => [
        'before' => [
            'drawing-the-first-organisation-chart-and-roles' => ['why' => 'An idea of who the person will report to'],
            'writing-a-privacy-notice-and-meeting-popia-basics' => ['why' => 'A privacy notice'],
        ],
        'next' => [
            'interviewing-and-choosing-a-candidate' => ['why' => 'The advert is closed, so choose fairly from the people who applied.'],
        ],
        'uses' => ['hiring-and-onboarding-an-employee'],
    ],
    'interviewing-and-choosing-a-candidate' => [
        'before' => [
            'writing-a-job-description-and-advert' => ['why' => 'An approved job description and a closed advert'],
            'writing-a-privacy-notice-and-meeting-popia-basics' => ['why' => 'A privacy notice'],
        ],
        'next' => [
            'hiring-and-onboarding-an-employee' => ['why' => 'You have chosen, so make the offer and prepare the first day.'],
        ],
    ],
    'running-performance-reviews' => [
        'before' => [
            'writing-a-job-description-and-advert' => ['why' => 'A job description for each role'],
            'hiring-and-onboarding-an-employee' => ['why' => 'Employees who have finished probation'],
        ],
        'next' => [
            'training-employees-and-keeping-training-records' => ['why' => 'Give people the training the review showed they need.'],
            'reviewing-pay-once-a-year' => ['why' => 'Use the reviews when you decide on pay.'],
        ],
        'instead_of' => [
            'managing-poor-work-performance-fairly' => ['why' => 'Use this if someone\'s work falls short and support has not helped.'],
            'handling-a-disciplinary-matter-fairly' => ['why' => 'Use this if a rule was broken.'],
        ],
    ],
    'handling-an-employee-grievance' => [
        'before' => [
            'writing-the-first-company-policies' => ['why' => 'Written company policies with a grievance procedure'],
            'hiring-and-onboarding-an-employee' => ['why' => 'Written particulars of employment for each employee'],
        ],
        'next' => [
            'writing-the-first-company-policies' => ['why' => 'Fix the rule or habit that led to the grievance.'],
        ],
        'uses' => ['handling-a-disciplinary-matter-fairly', 'writing-a-privacy-notice-and-meeting-popia-basics'],
    ],
    'when-an-employee-resigns-or-leaves' => [
        'before' => [
            'hiring-and-onboarding-an-employee' => ['why' => 'Written particulars of employment with the notice period'],
            'approving-and-recording-leave' => ['why' => 'Up-to-date leave records'],
            'monthly-payroll-and-emp201' => ['why' => 'A running payroll registered for PAYE and UIF'],
        ],
        'next' => [
            'managing-passwords-and-system-access' => ['why' => 'Close every account the person could use.'],
            'writing-a-job-description-and-advert' => ['why' => 'Decide whether the role is still the same before you fill it.'],
        ],
        'instead_of' => [
            'handling-a-disciplinary-matter-fairly' => ['why' => 'Follow this first if you are ending the employment for misconduct.'],
            'managing-poor-work-performance-fairly' => ['why' => 'Follow this first if you are ending the employment for poor work.'],
        ],
        'uses' => ['handling-an-employee-grievance', 'writing-a-privacy-notice-and-meeting-popia-basics'],
    ],
    'managing-poor-work-performance-fairly' => [
        'before' => [
            'hiring-and-onboarding-an-employee' => ['why' => 'A job description and written particulars of employment for the employee'],
            'drawing-the-first-organisation-chart-and-roles' => ['why' => 'Roles written down'],
            'running-performance-reviews' => ['why' => 'Regular reviews where the standard is discussed'],
        ],
        'next' => [
            'training-employees-and-keeping-training-records' => ['why' => 'Record the help and training you gave.'],
        ],
        'instead_of' => [
            'handling-a-disciplinary-matter-fairly' => ['why' => 'Use this if a rule was broken. Poor work is not misconduct.'],
        ],
        'uses' => ['when-an-employee-resigns-or-leaves', 'writing-a-privacy-notice-and-meeting-popia-basics'],
    ],
    'keeping-working-time-and-overtime-records' => [
        'before' => [
            'hiring-and-onboarding-an-employee' => ['why' => 'At least one employee with written particulars of employment'],
            'monthly-payroll-and-emp201' => ['why' => 'A payroll that runs each month'],
        ],
        'next' => [
            'monthly-payroll-and-emp201' => ['why' => 'Take the hours into the next pay run.'],
        ],
        'uses' => ['approving-and-recording-leave'],
    ],
    'training-employees-and-keeping-training-records' => [
        'before' => [
            'drawing-the-first-organisation-chart-and-roles' => ['why' => 'Role descriptions for each job'],
            'hiring-and-onboarding-an-employee' => ['why' => 'Employees taken on with written particulars'],
        ],
        'next' => [
            'running-performance-reviews' => ['why' => 'Talk about how the new skill is being used.'],
        ],
        'uses' => ['monthly-payroll-and-emp201'],
    ],
    'reviewing-pay-once-a-year' => [
        'before' => [
            'hiring-and-onboarding-an-employee' => ['why' => 'Employees on payroll with written particulars'],
            'setting-the-yearly-budget' => ['why' => 'A yearly budget'],
            'forecasting-cash-flow-each-month' => ['why' => 'A cash flow forecast'],
        ],
        'next' => [
            'setting-the-yearly-budget' => ['why' => 'Put the new pay into the budget.'],
        ],
        'uses' => ['monthly-payroll-and-emp201', 'running-performance-reviews'],
    ],
    'receiving-stock-and-checking-deliveries' => [
        'before' => [
            'buying-from-a-supplier' => ['why' => 'Suppliers you have checked and orders placed in writing'],
            'opening-an-account-with-a-supplier' => ['why' => 'Agreed delivery, returns and payment terms with each regular supplier'],
        ],
        'next' => [
            'paying-suppliers' => ['why' => 'The delivery is checked, so the invoice can be paid.'],
            'monthly-stock-count' => ['why' => 'Count each month to see that the records match the shelf.'],
        ],
        'uses' => ['reviewing-suppliers-every-quarter'],
    ],
    'reordering-stock-before-it-runs-out' => [
        'before' => [
            'monthly-stock-count' => ['why' => 'A stock record that matches the shelf closely enough to trust'],
            'buying-from-a-supplier' => ['why' => 'Suppliers with agreed terms'],
        ],
        'next' => [
            'reviewing-suppliers-every-quarter' => ['why' => 'See which suppliers deliver on time.'],
        ],
        'uses' => ['forecasting-cash-flow-each-month'],
    ],
    'reviewing-suppliers-every-quarter' => [
        'before' => [
            'buying-from-a-supplier' => ['why' => 'Suppliers chosen and checked'],
            'opening-an-account-with-a-supplier' => ['why' => 'Agreed terms with each key supplier'],
            'receiving-stock-and-checking-deliveries' => ['why' => 'A record of deliveries'],
        ],
        'next' => [
            'keeping-one-register-of-all-contracts' => ['why' => 'Record what you agreed and when it can be changed.'],
        ],
        'uses' => ['getting-a-b-bbee-affidavit-or-certificate', 'paying-suppliers'],
    ],
    'opening-and-closing-the-business-each-day' => [
        'before' => [
            'handling-petty-cash' => ['why' => 'Petty cash set up separately'],
        ],
        'next' => [
            'keeping-the-business-running-through-a-power-cut-or-outage' => ['why' => 'Know what to do when the day does not start normally.'],
            'writing-standard-operating-procedures' => ['why' => 'Write down the next task that must be done the same way every day.'],
        ],
        'uses' => ['training-employees-and-keeping-training-records'],
    ],
    'checking-quality-before-work-goes-out' => [
        'before' => [
            'defining-what-you-sell-and-to-whom' => ['why' => 'A clear list of what you sell'],
            'taking-and-fulfilling-a-customer-order' => ['why' => 'A way to take orders, if you sell goods', 'requirement' => 'optional'],
            'delivering-a-service-job-from-booking-to-sign-off' => ['why' => 'A way to book jobs, if you sell a service', 'requirement' => 'optional'],
            'handling-returns-and-refunds' => ['why' => 'A returns routine'],
            'handling-a-customer-complaint' => ['why' => 'A complaints routine'],
        ],
        'next' => [
            'writing-standard-operating-procedures' => ['why' => 'Write down the way of working that passes the check.'],
        ],
    ],
    'maintaining-equipment-and-vehicles' => [
        'before' => [
            'keeping-a-fixed-asset-register' => ['why' => 'A list of what the business owns'],
            'getting-business-insurance' => ['why' => 'Insurance for equipment and vehicles'],
            'training-employees-and-keeping-training-records' => ['why' => 'Users trained on the equipment they use'],
        ],
        'next' => [
            'keeping-the-business-running-through-a-power-cut-or-outage' => ['why' => 'Plan for the day a machine or the power fails anyway.'],
        ],
    ],
    'running-a-project-from-start-to-finish' => [
        'before' => [
            'writing-and-sending-a-quote' => ['why' => 'Where there is a customer, an accepted quote', 'requirement' => 'optional'],
        ],
        'next' => [
            'writing-standard-operating-procedures' => ['why' => 'Keep what worked, so the next project starts from it.'],
        ],
        'instead_of' => [
            'delivering-a-service-job-from-booking-to-sign-off' => ['why' => 'Use this for a routine job, such as a repair or a service call.'],
        ],
        'uses' => ['invoicing-and-following-up', 'running-the-weekly-staff-meeting'],
    ],
    'running-the-weekly-staff-meeting' => [
        'next' => [
            'planning-the-week-s-work-and-capacity' => ['why' => 'Turn what was said into a plan for the week.'],
        ],
        'uses' => ['running-a-project-from-start-to-finish'],
    ],
    'keeping-and-destroying-records-on-time' => [
        'before' => [
            'setting-up-business-records-and-a-filing-system' => ['why' => 'Your records are filed in known places'],
            'writing-a-privacy-notice-and-meeting-popia-basics' => ['why' => 'You know who your Information Officer is'],
        ],
        'next' => [
            'backing-up-business-data' => ['why' => 'Make sure the records you must keep are safe.'],
        ],
        'uses' => ['keeping-customer-records-up-to-date'],
    ],
    'answering-a-request-for-personal-information' => [
        'before' => [
            'writing-a-privacy-notice-and-meeting-popia-basics' => ['why' => 'A registered Information Officer'],
        ],
        'next' => [
            'keeping-customer-records-up-to-date' => ['why' => 'Correct what the request showed was wrong or old.'],
        ],
        'uses' => ['keeping-and-destroying-records-on-time'],
    ],
    'responding-to-a-data-breach' => [
        'before' => [
            'writing-a-privacy-notice-and-meeting-popia-basics' => ['why' => 'A registered Information Officer with an eServices portal login', 'requirement' => 'law', 'source' => 'https://inforegulator.org.za/wp-content/uploads/2025/05/stepbystepguide.pdf'],
        ],
        'next' => [
            'managing-passwords-and-system-access' => ['why' => 'Close the way they got in.'],
            'keeping-a-risk-register' => ['why' => 'Record what happened and what you changed.'],
        ],
        'uses' => ['backing-up-business-data'],
    ],
    'managing-passwords-and-system-access' => [
        'before' => [
            'choosing-business-software-and-accounts' => ['why' => 'Business accounts in the business\'s name, not personal accounts'],
            'writing-a-privacy-notice-and-meeting-popia-basics' => ['why' => 'A basic understanding of the personal information you hold'],
        ],
        'next' => [
            'backing-up-business-data' => ['why' => 'Access is under control, so make sure nothing can be lost.'],
        ],
        'uses' => ['responding-to-a-data-breach', 'when-an-employee-resigns-or-leaves'],
    ],
    'backing-up-business-data' => [
        'before' => [
            'setting-up-business-records-and-a-filing-system' => ['why' => 'A filing system that says where records are kept'],
            'managing-passwords-and-system-access' => ['why' => 'Passwords and two-step verification on the business accounts'],
        ],
        'next' => [
            'responding-to-a-cyber-attack-or-lost-device' => ['why' => 'You can recover the data. Now agree what you do first in an attack.'],
        ],
        'uses' => ['keeping-the-business-running-through-a-power-cut-or-outage', 'responding-to-a-data-breach'],
    ],
    'making-an-insurance-claim' => [
        'before' => [
            'getting-business-insurance' => ['why' => 'Business insurance in place, with the policy schedule and wording on file'],
            'keeping-a-fixed-asset-register' => ['why' => 'An asset register with serial numbers, values and photos'],
        ],
        'next' => [
            'getting-business-insurance' => ['why' => 'Check whether the cover still fits what you own.'],
            'keeping-a-risk-register' => ['why' => 'Record what happened and how you will prevent it.'],
        ],
    ],
    'workplace-health-and-safety-basics' => [
        'before' => [
            'registering-the-business' => ['why' => 'The business is registered with the Compensation Fund'],
        ],
        'next' => [
            'reporting-an-injury-at-work' => ['why' => 'Know what to do and whom to tell before anyone is hurt.'],
            'training-employees-and-keeping-training-records' => ['why' => 'Take everyone through the safety rules and record it.'],
        ],
        'uses' => ['maintaining-equipment-and-vehicles', 'opening-and-closing-the-business-each-day', 'writing-the-first-company-policies'],
    ],
    'reporting-an-injury-at-work' => [
        'before' => [
            'registering-the-business' => ['why' => 'The business is registered with the Compensation Fund and you know its registration number'],
            'workplace-health-and-safety-basics' => ['why' => 'A stocked first aid box and emergency numbers on the wall'],
        ],
        'next' => [
            'workplace-health-and-safety-basics' => ['why' => 'Fix what caused the injury.'],
        ],
        'instead_of' => [
            'managing-long-illness-or-injury' => ['why' => 'Use this once the reports are done and the person stays away.'],
        ],
    ],
    'running-the-yearly-compliance-calendar' => [
        'before' => [
            'registering-the-business' => ['why' => 'The business is registered with the bodies that apply to it'],
        ],
        'next' => [
            'keeping-a-risk-register' => ['why' => 'A missed date is one risk. Write down the others.'],
        ],
        'uses' => ['filing-the-company-annual-return', 'filing-the-company-income-tax-return', 'getting-a-b-bbee-affidavit-or-certificate', 'getting-a-trading-licence-and-zoning-approval', 'getting-business-insurance', 'maintaining-equipment-and-vehicles', 'monthly-payroll-and-emp201', 'paying-provisional-tax', 'submitting-the-vat-return', 'writing-a-privacy-notice-and-meeting-popia-basics'],
    ],
    'setting-yearly-goals-and-reviewing-them-monthly' => [
        'before' => [
            'writing-a-one-page-business-plan' => ['why' => 'A one-page business plan'],
            'setting-the-yearly-budget' => ['why' => 'A budget for the year, or one being drafted'],
            'reviewing-the-monthly-management-accounts' => ['why' => 'Monthly management accounts'],
        ],
        'next' => [
            'building-a-monthly-performance-dashboard' => ['why' => 'Show each goal\'s figure where everyone can see it.'],
        ],
        'uses' => ['running-performance-reviews'],
    ],
    'running-the-yearly-strategy-review' => [
        'before' => [
            'writing-a-one-page-business-plan' => ['why' => 'A one-page business plan'],
            'reviewing-the-monthly-management-accounts' => ['why' => 'Monthly management accounts for the year'],
            'researching-competitors' => ['why' => 'Recent notes on your competitors'],
            'researching-customers-and-the-market' => ['why' => 'Recent notes on your customers'],
        ],
        'next' => [
            'setting-yearly-goals-and-reviewing-them-monthly' => ['why' => 'Turn each priority into a goal with a number and a date.'],
            'setting-the-yearly-budget' => ['why' => 'Put the cost of each priority in the budget.'],
        ],
        'uses' => ['forecasting-cash-flow-each-month'],
    ],
    'building-a-monthly-performance-dashboard' => [
        'before' => [
            'monthly-bookkeeping-close' => ['why' => 'Books closed each month'],
            'reviewing-the-monthly-management-accounts' => ['why' => 'Monthly management accounts'],
            'setting-yearly-goals-and-reviewing-them-monthly' => ['why' => 'Goals for the year'],
        ],
        'next' => [
            'running-the-yearly-strategy-review' => ['why' => 'A year of figures is the best start for the review.'],
        ],
    ],
    'writing-standard-operating-procedures' => [
        'before' => [
            'drawing-the-first-organisation-chart-and-roles' => ['why' => 'A clear idea of the main tasks in the business and who does them'],
        ],
        'next' => [
            'training-employees-and-keeping-training-records' => ['why' => 'Take people through the new procedure and record it.'],
            'automating-a-repeated-task' => ['why' => 'A task that is always done the same way can often be automated.'],
        ],
        'uses' => ['checking-quality-before-work-goes-out', 'opening-and-closing-the-business-each-day', 'writing-the-first-company-policies'],
    ],
    'keeping-customers-coming-back' => [
        'before' => [
            'writing-a-privacy-notice-and-meeting-popia-basics' => ['why' => 'A privacy notice and basic POPIA practices'],
            'handling-a-customer-complaint' => ['why' => 'A way to log and handle complaints'],
        ],
        'next' => [
            'keeping-customer-records-up-to-date' => ['why' => 'You can only invite people back when their details are right.'],
        ],
        'uses' => ['collecting-and-acting-on-customer-feedback'],
    ],
    'preventing-fraud-and-checking-payment-details' => [
        'before' => [
            'paying-suppliers' => ['why' => 'A regular payment routine'],
            'monthly-bookkeeping-close' => ['why' => 'Monthly books'],
        ],
        'next' => [
            'keeping-a-risk-register' => ['why' => 'Give each fraud risk an owner and an action.'],
        ],
        'uses' => ['handling-petty-cash', 'managing-passwords-and-system-access', 'monthly-payroll-and-emp201', 'responding-to-a-data-breach'],
    ],
    'keeping-a-risk-register' => [
        'before' => [
            'getting-business-insurance' => ['why' => 'Your insurance schedule'],
            'keeping-the-business-running-through-a-power-cut-or-outage' => ['why' => 'A continuity plan, once you work at the Advanced level', 'requirement' => 'optional'],
        ],
        'next' => [
            'running-the-yearly-strategy-review' => ['why' => 'Take the serious risks into next year\'s plan.'],
        ],
        'uses' => ['backing-up-business-data', 'holding-board-and-shareholder-meetings', 'preventing-fraud-and-checking-payment-details'],
    ],
    'holding-board-and-shareholder-meetings' => [
        'before' => [
            'registering-the-business' => ['why' => 'A registered company'],
            'agreeing-ownership-and-roles-between-founders' => ['why' => 'The MOI and any shareholders agreement'],
        ],
        'next' => [
            'filing-the-company-annual-return' => ['why' => 'Changes to directors or owners must match what CIPC has.'],
            'keeping-and-destroying-records-on-time' => ['why' => 'Minutes and resolutions are records you must keep.'],
        ],
        'uses' => ['reviewing-the-monthly-management-accounts'],
    ],
    'automating-a-repeated-task' => [
        'before' => [
            'choosing-business-software-and-accounts' => ['why' => 'The software you use'],
            'managing-passwords-and-system-access' => ['why' => 'The logins, and who may use them'],
            'writing-a-privacy-notice-and-meeting-popia-basics' => ['why' => 'Basic POPIA steps in place'],
        ],
        'next' => [
            'writing-standard-operating-procedures' => ['why' => 'Update the written procedure, so people know what the system now does.'],
        ],
    ],
    'appointing-a-manager-or-supervisor' => [
        'before' => [
            'hiring-and-onboarding-an-employee' => ['why' => 'Employment contracts and written particulars for current staff'],
            'drawing-the-first-organisation-chart-and-roles' => ['why' => 'An organisation chart, even a simple one'],
            'setting-the-yearly-budget' => ['why' => 'A yearly budget that can carry the extra pay'],
        ],
        'next' => [
            'running-the-weekly-staff-meeting' => ['why' => 'A short weekly meeting helps a new manager start well.'],
            'setting-up-departments-as-the-business-grows' => ['why' => 'With managers in place you can share the work between departments.'],
        ],
        'uses' => ['approving-and-recording-leave', 'handling-a-disciplinary-matter-fairly', 'interviewing-and-choosing-a-candidate', 'managing-poor-work-performance-fairly', 'running-performance-reviews', 'training-employees-and-keeping-training-records', 'writing-a-job-description-and-advert'],
    ],
    'setting-up-departments-as-the-business-grows' => [
        'before' => [
            'drawing-the-first-organisation-chart-and-roles' => ['why' => 'An organisation chart and role descriptions'],
            'hiring-and-onboarding-an-employee' => ['why' => 'Employment contracts and written particulars for every employee'],
            'setting-the-yearly-budget' => ['why' => 'A yearly budget'],
        ],
        'next' => [
            'building-a-monthly-performance-dashboard' => ['why' => 'Give each department a few figures to watch.'],
        ],
        'uses' => ['appointing-a-manager-or-supervisor', 'running-the-weekly-staff-meeting', 'setting-yearly-goals-and-reviewing-them-monthly', 'writing-a-job-description-and-advert'],
    ],
    'launching-a-new-product-or-service' => [
        'before' => [
            'setting-prices-that-cover-your-costs' => ['why' => 'Prices that cover your current costs'],
            'forecasting-cash-flow-each-month' => ['why' => 'A cash flow forecast that shows the money you can spend on the launch'],
        ],
        'next' => [
            'planning-and-running-a-marketing-campaign' => ['why' => 'Tell more people about what you have launched.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask the first buyers what to change.'],
        ],
        'instead_of' => [
            'testing-a-business-idea' => ['why' => 'Use this if the whole business idea is new.'],
        ],
        'uses' => ['choosing-and-protecting-the-business-name-and-brand', 'researching-customers-and-the-market', 'running-a-project-from-start-to-finish'],
    ],
    'entering-a-new-market-or-area' => [
        'before' => [
            'setting-prices-that-cover-your-costs' => ['why' => 'Prices that cover your costs'],
            'setting-the-yearly-budget' => ['why' => 'A yearly budget'],
            'forecasting-cash-flow-each-month' => ['why' => 'A cash flow forecast'],
        ],
        'next' => [
            'opening-a-second-location' => ['why' => 'If sales in the new area hold, a second site may follow.'],
            'finding-your-first-customers' => ['why' => 'A new area starts with its first customers, as the business did.'],
        ],
        'uses' => ['building-a-monthly-performance-dashboard', 'getting-a-trading-licence-and-zoning-approval', 'researching-competitors', 'researching-customers-and-the-market', 'running-the-yearly-strategy-review', 'setting-up-a-website-and-online-presence', 'writing-customer-terms-and-conditions'],
    ],
    'opening-a-second-location' => [
        'before' => [
            'writing-standard-operating-procedures' => ['why' => 'A first location that is profitable and runs on written procedures'],
            'appointing-a-manager-or-supervisor' => ['why' => 'A manager or supervisor at the first location'],
            'forecasting-cash-flow-each-month' => ['why' => 'A cash flow forecast that shows you can carry the new site'],
            'registering-the-business' => ['why' => 'The business registered with CIPC, SARS and the Compensation Fund'],
        ],
        'next' => [
            'setting-up-departments-as-the-business-grows' => ['why' => 'Two sites need clear lines about who runs what.'],
        ],
        'uses' => ['building-a-monthly-performance-dashboard', 'finding-and-leasing-premises', 'getting-a-trading-licence-and-zoning-approval', 'getting-business-insurance', 'hiring-and-onboarding-an-employee', 'receiving-stock-and-checking-deliveries', 'running-a-project-from-start-to-finish', 'workplace-health-and-safety-basics'],
    ],
    'bidding-for-a-government-tender' => [
        'before' => [
            'registering-the-business' => ['why' => 'A registered business with a business bank account'],
            'registering-on-the-central-supplier-database' => ['why' => 'An active CSD profile'],
            'getting-a-b-bbee-affidavit-or-certificate' => ['why' => 'Valid B-BBEE proof'],
        ],
        'next' => [
            'running-a-customer-contract-and-its-renewal' => ['why' => 'If you win, track what you promised and when.'],
        ],
    ],
    'getting-ready-for-investors-or-a-loan' => [
        'before' => [
            'monthly-bookkeeping-close' => ['why' => 'Books kept up to date each month'],
            'year-end-and-the-annual-financial-statements' => ['why' => 'The last year-end finished'],
            'filing-the-company-annual-return' => ['why' => 'The company\'s annual returns filed'],
            'writing-a-one-page-business-plan' => ['why' => 'A business plan'],
        ],
        'next' => [
            'applying-for-a-government-grant-or-incentive' => ['why' => 'The same documents support an application for a grant.'],
        ],
        'uses' => ['forecasting-cash-flow-each-month', 'holding-board-and-shareholder-meetings', 'reviewing-the-monthly-management-accounts'],
    ],
    'applying-for-a-government-grant-or-incentive' => [
        'before' => [
            'registering-the-business' => ['why' => 'A registered business with tax affairs in order'],
            'getting-a-b-bbee-affidavit-or-certificate' => ['why' => 'Valid B-BBEE proof'],
            'writing-a-one-page-business-plan' => ['why' => 'A business plan'],
        ],
        'next' => [
            'running-a-project-from-start-to-finish' => ['why' => 'A grant must be spent and reported on as you promised. Run it as a project.'],
        ],
        'uses' => ['getting-ready-for-investors-or-a-loan'],
    ],
    'exporting-for-the-first-time' => [
        'before' => [
            'registering-the-business' => ['why' => 'The business is registered with CIPC and SARS'],
            'submitting-the-vat-return' => ['why' => 'If you are a VAT vendor, your VAT returns are up to date', 'requirement' => 'optional'],
            'setting-prices-that-cover-your-costs' => ['why' => 'A price that covers your costs'],
        ],
        'next' => [
            'preventing-fraud-and-checking-payment-details' => ['why' => 'Check payment details with care when buyer and bank are abroad.'],
        ],
        'uses' => ['researching-customers-and-the-market', 'taking-and-fulfilling-a-customer-order'],
    ],
    'forming-a-partnership-or-joint-venture' => [
        'before' => [
            'registering-the-business' => ['why' => 'Your own business is registered and in good standing'],
        ],
        'next' => [
            'keeping-one-register-of-all-contracts' => ['why' => 'Record the agreement and its dates.'],
        ],
        'instead_of' => [
            'agreeing-ownership-and-roles-between-founders' => ['why' => 'Use this if you are founders sharing one company.'],
        ],
        'uses' => ['choosing-a-legal-structure', 'getting-a-b-bbee-affidavit-or-certificate', 'holding-board-and-shareholder-meetings', 'opening-the-business-bank-account'],
    ],
    'planning-succession-for-key-people' => [
        'before' => [
            'drawing-the-first-organisation-chart-and-roles' => ['why' => 'An organisation chart or a list of who does what'],
        ],
        'next' => [
            'keeping-a-risk-register' => ['why' => 'Losing a key person is a risk to keep watching.'],
        ],
        'uses' => ['appointing-a-manager-or-supervisor', 'managing-passwords-and-system-access', 'training-employees-and-keeping-training-records', 'writing-standard-operating-procedures'],
    ],
    'selling-or-buying-a-business' => [
        'before' => [
            'year-end-and-the-annual-financial-statements' => ['why' => 'Up-to-date books and signed annual financial statements'],
            'holding-board-and-shareholder-meetings' => ['why' => 'Board and shareholder decisions taken and minuted properly'],
            'planning-succession-for-key-people' => ['why' => 'A plan for who runs the business if key people leave'],
        ],
        'next' => [
            'setting-up-departments-as-the-business-grows' => ['why' => 'After a purchase, decide who runs what.'],
        ],
    ],
    'closing-a-business-properly' => [
        'before' => [
            'monthly-bookkeeping-close' => ['why' => 'Books up to date to the month you stop trading'],
            'filing-the-company-annual-return' => ['why' => 'CIPC annual returns filed'],
            'keeping-and-destroying-records-on-time' => ['why' => 'A clear list of the records you hold'],
        ],
        'next' => [
            'keeping-and-destroying-records-on-time' => ['why' => 'Some records must be kept after the business has closed.'],
        ],
        'uses' => ['monthly-payroll-and-emp201', 'when-an-employee-resigns-or-leaves'],
    ],
    'retrenching-employees-fairly' => [
        'before' => [
            'forecasting-cash-flow-each-month' => ['why' => 'A clear picture of the money'],
        ],
        'next' => [
            'when-an-employee-resigns-or-leaves' => ['why' => 'Pay what is due and close each person\'s access.'],
            'drawing-the-first-organisation-chart-and-roles' => ['why' => 'Show who now does the work that remains.'],
        ],
        'instead_of' => [
            'managing-poor-work-performance-fairly' => ['why' => 'Use this if the real issue is one person\'s work.'],
            'handling-a-disciplinary-matter-fairly' => ['why' => 'Use this if the real issue is one person\'s behaviour.'],
        ],
    ],
    'preparing-the-employment-equity-plan-and-report' => [
        'before' => [
            'drawing-the-first-organisation-chart-and-roles' => ['why' => 'Written jobs and an organisation chart'],
        ],
        'next' => [
            'reviewing-pay-once-a-year' => ['why' => 'Close the pay gaps the report showed.'],
        ],
        'uses' => ['bidding-for-a-government-tender', 'keeping-and-destroying-records-on-time'],
    ],
    'managing-long-illness-or-injury' => [
        'before' => [
            'approving-and-recording-leave' => ['why' => 'Leave records for the current 36-month sick leave cycle'],
        ],
        'next' => [
            'workplace-health-and-safety-basics' => ['why' => 'Fix what may have caused it.'],
        ],
        'uses' => ['reporting-an-injury-at-work', 'when-an-employee-resigns-or-leaves', 'writing-a-privacy-notice-and-meeting-popia-basics'],
    ],
    'running-health-and-safety-representatives-and-the-committee' => [
        'before' => [
            'workplace-health-and-safety-basics' => ['why' => 'The hazard list and the safety duties'],
            'reporting-an-injury-at-work' => ['why' => 'The records of incidents'],
        ],
        'next' => [
            'running-the-yearly-compliance-calendar' => ['why' => 'Put the meeting and training dates in the calendar.'],
        ],
        'uses' => ['training-employees-and-keeping-training-records'],
    ],
    'answering-a-legal-claim-or-letter-of-demand' => [
        'next' => [
            'writing-customer-terms-and-conditions' => ['why' => 'Close the gap in your terms that the claim used.'],
            'keeping-a-risk-register' => ['why' => 'Record a claim that could happen again.'],
        ],
        'instead_of' => [
            'invoicing-and-following-up' => ['why' => 'Use this for money owed to you.'],
            'handling-a-customer-complaint' => ['why' => 'Use this if the customer is unhappy but has not claimed.'],
        ],
        'uses' => ['handling-a-disciplinary-matter-fairly', 'making-an-insurance-claim'],
    ],
    'keeping-one-register-of-all-contracts' => [
        'before' => [
            'setting-up-business-records-and-a-filing-system' => ['why' => 'One safe place for signed documents'],
        ],
        'next' => [
            'running-a-customer-contract-and-its-renewal' => ['why' => 'Follow each customer contract to its renewal.'],
        ],
        'uses' => ['keeping-a-risk-register', 'keeping-and-destroying-records-on-time', 'reviewing-suppliers-every-quarter', 'writing-the-first-company-policies'],
    ],
    'reviewing-doubtful-debts-and-writing-off-bad-debts' => [
        'before' => [
            'monthly-bookkeeping-close' => ['why' => 'Invoices, credit notes and payments are up to date'],
            'invoicing-and-following-up' => ['why' => 'Reminders and a letter of demand have been sent'],
        ],
        'next' => [
            'taking-on-a-new-customer' => ['why' => 'Check new customers before you give them credit.'],
        ],
        'uses' => ['filing-the-company-income-tax-return', 'submitting-the-vat-return'],
    ],
    'responding-to-a-cyber-attack-or-lost-device' => [
        'before' => [
            'backing-up-business-data' => ['why' => 'A backup that an attacker cannot reach'],
            'managing-passwords-and-system-access' => ['why' => 'A list of accounts and who can get in'],
        ],
        'next' => [
            'managing-passwords-and-system-access' => ['why' => 'Close the way they got in.'],
        ],
        'instead_of' => [
            'keeping-the-business-running-through-a-power-cut-or-outage' => ['why' => 'Use this for a power cut or another outage.'],
        ],
        'uses' => ['keeping-a-risk-register', 'making-an-insurance-claim', 'preventing-fraud-and-checking-payment-details', 'responding-to-a-data-breach'],
    ],
    'planning-the-week-s-work-and-capacity' => [
        'before' => [
            'keeping-working-time-and-overtime-records' => ['why' => 'Working hours agreed in writing with each employee'],
        ],
        'next' => [
            'keeping-working-time-and-overtime-records' => ['why' => 'Compare the plan with the hours people worked.'],
        ],
        'uses' => ['approving-and-recording-leave', 'delivering-a-service-job-from-booking-to-sign-off', 'forecasting-cash-flow-each-month', 'maintaining-equipment-and-vehicles', 'managing-subcontractors-from-appointment-to-payment', 'reordering-stock-before-it-runs-out', 'reviewing-the-sales-pipeline-each-week', 'running-the-weekly-staff-meeting'],
    ],
    'managing-subcontractors-from-appointment-to-payment' => [
        'before' => [
            'workplace-health-and-safety-basics' => ['why' => 'Your own Compensation Fund registration and safety basics in place'],
        ],
        'next' => [
            'keeping-one-register-of-all-contracts' => ['why' => 'Put each subcontract on the list.'],
        ],
        'instead_of' => [
            'buying-from-a-supplier' => ['why' => 'Use this for buying goods.'],
            'hiring-and-onboarding-an-employee' => ['why' => 'Use this for taking on staff.'],
        ],
        'uses' => ['approving-purchases-and-issuing-purchase-orders', 'delivering-a-service-job-from-booking-to-sign-off', 'monthly-payroll-and-emp201', 'paying-suppliers'],
    ],
    'handling-customer-support-requests' => [
        'before' => [
            'handling-returns-and-refunds' => ['why' => 'A returns policy that matches the law'],
        ],
        'next' => [
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Requests that keep coming back show what to fix.'],
        ],
        'instead_of' => [
            'answering-a-customer-enquiry' => ['why' => 'Use this for somebody who wants to buy.'],
            'handling-a-customer-complaint' => ['why' => 'Use this for somebody who is unhappy with what you did.'],
        ],
        'uses' => ['delivering-a-service-job-from-booking-to-sign-off', 'running-a-customer-contract-and-its-renewal', 'writing-standard-operating-procedures'],
    ],
    'approving-purchases-and-issuing-purchase-orders' => [
        'before' => [
            'buying-from-a-supplier' => ['why' => 'Suppliers you have checked'],
            'setting-the-yearly-budget' => ['why' => 'A yearly budget, even a simple one'],
        ],
        'next' => [
            'receiving-stock-and-checking-deliveries' => ['why' => 'Compare the delivery with the order.'],
            'paying-suppliers' => ['why' => 'Pay only what was ordered and received.'],
        ],
        'uses' => ['drawing-the-first-organisation-chart-and-roles', 'forecasting-cash-flow-each-month', 'handling-petty-cash', 'keeping-and-destroying-records-on-time', 'preventing-fraud-and-checking-payment-details', 'reordering-stock-before-it-runs-out', 'reviewing-suppliers-every-quarter'],
    ],
    'choosing-the-range-and-buying-for-the-season' => [
        'before' => [
            'monthly-stock-count' => ['why' => 'A recent stock count'],
            'forecasting-cash-flow-each-month' => ['why' => 'A view of the cash available'],
        ],
        'next' => [
            'planning-prices-promotions-and-markdowns' => ['why' => 'Plan how each line sells through before you need the space.'],
        ],
        'instead_of' => [
            'reordering-stock-before-it-runs-out' => ['why' => 'Use this to top up lines you always keep.'],
        ],
        'uses' => ['approving-purchases-and-issuing-purchase-orders', 'buying-from-a-supplier', 'receiving-stock-and-checking-deliveries', 'reviewing-suppliers-every-quarter', 'setting-prices-that-cover-your-costs'],
    ],
    'planning-prices-promotions-and-markdowns' => [
        'next' => [
            'choosing-the-range-and-buying-for-the-season' => ['why' => 'Use what sold and what did not for the next season.'],
        ],
        'instead_of' => [
            'setting-prices-that-cover-your-costs' => ['why' => 'Use this to work out the normal price first.'],
        ],
        'uses' => ['handling-returns-and-refunds', 'monthly-stock-count', 'planning-and-running-a-marketing-campaign'],
    ],
    'preventing-stock-loss-in-a-shop' => [
        'before' => [
            'monthly-stock-count' => ['why' => 'Stock records that you count against'],
            'receiving-stock-and-checking-deliveries' => ['why' => 'Deliveries checked at the door'],
        ],
        'next' => [
            'cashing-up-the-till-at-the-end-of-a-shift' => ['why' => 'Losses happen at the till too.'],
        ],
        'uses' => ['handling-a-disciplinary-matter-fairly', 'making-an-insurance-claim', 'reporting-an-injury-at-work'],
    ],
    'cashing-up-the-till-at-the-end-of-a-shift' => [
        'next' => [
            'preventing-stock-loss-in-a-shop' => ['why' => 'If the till is right and stock is still missing, look at the shelf.'],
        ],
        'uses' => ['handling-a-disciplinary-matter-fairly', 'handling-petty-cash', 'monthly-bookkeeping-close', 'opening-and-closing-the-business-each-day', 'preventing-fraud-and-checking-payment-details'],
    ],
    'doing-the-daily-food-safety-checks' => [
        'before' => [
            'training-food-handlers-and-keeping-the-records' => ['why' => 'Staff trained in handling food safely'],
        ],
        'next' => [
            'closing-a-restaurant-shift-with-cash-cards-and-tips' => ['why' => 'Finish the day the same way every night.'],
        ],
        'uses' => ['handling-a-customer-complaint', 'keeping-the-business-running-through-a-power-cut-or-outage', 'maintaining-equipment-and-vehicles', 'opening-and-closing-the-business-each-day', 'reviewing-suppliers-every-quarter'],
    ],
    'costing-recipes-and-pricing-the-menu' => [
        'before' => [
            'deciding-whether-to-register-for-vat' => ['why' => 'A clear answer on whether the business is registered for VAT'],
        ],
        'next' => [
            'monthly-stock-count' => ['why' => 'Count the kitchen to see whether the recipes are followed.'],
        ],
        'uses' => ['handling-a-disciplinary-matter-fairly', 'setting-prices-that-cover-your-costs'],
    ],
    'training-food-handlers-and-keeping-the-records' => [
        'next' => [
            'doing-the-daily-food-safety-checks' => ['why' => 'Trained people can now do the daily checks.'],
        ],
        'uses' => ['handling-a-disciplinary-matter-fairly', 'hiring-and-onboarding-an-employee', 'keeping-and-destroying-records-on-time', 'training-employees-and-keeping-training-records'],
    ],
    'closing-a-restaurant-shift-with-cash-cards-and-tips' => [
        'next' => [
            'preventing-fraud-and-checking-payment-details' => ['why' => 'Add a surprise count now and then.'],
        ],
        'uses' => ['doing-the-daily-food-safety-checks', 'handling-a-disciplinary-matter-fairly', 'handling-petty-cash', 'monthly-bookkeeping-close', 'opening-and-closing-the-business-each-day', 'submitting-the-vat-return'],
    ],
    'pricing-a-building-job-from-the-drawings' => [
        'next' => [
            'writing-and-sending-a-quote' => ['why' => 'The price is worked out, so put it in a proper quote.'],
        ],
        'uses' => ['bidding-for-a-government-tender', 'managing-subcontractors-from-appointment-to-payment', 'opening-a-building-site-with-its-safety-file'],
    ],
    'opening-a-building-site-with-its-safety-file' => [
        'before' => [
            'workplace-health-and-safety-basics' => ['why' => 'The safety basics of the business in place'],
        ],
        'next' => [
            'keeping-a-daily-site-diary' => ['why' => 'Work has started, so write down what happens each day.'],
        ],
        'uses' => ['managing-subcontractors-from-appointment-to-payment', 'reporting-an-injury-at-work', 'running-health-and-safety-representatives-and-the-committee'],
    ],
    'keeping-a-daily-site-diary' => [
        'before' => [
            'opening-a-building-site-with-its-safety-file' => ['why' => 'The safety file on site with its registers'],
        ],
        'next' => [
            'handling-changes-and-claiming-progress-payments' => ['why' => 'The diary is your proof when you claim.'],
        ],
        'uses' => ['keeping-and-destroying-records-on-time', 'keeping-working-time-and-overtime-records', 'planning-the-week-s-work-and-capacity', 'reporting-an-injury-at-work', 'running-a-project-from-start-to-finish'],
    ],
    'handling-changes-and-claiming-progress-payments' => [
        'before' => [
            'pricing-a-building-job-from-the-drawings' => ['why' => 'The price sheet the job was quoted from'],
            'keeping-a-daily-site-diary' => ['why' => 'A diary with photos'],
        ],
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The claim is agreed, so invoice it.'],
        ],
        'uses' => ['answering-a-legal-claim-or-letter-of-demand', 'checking-quality-before-work-goes-out', 'forecasting-cash-flow-each-month', 'managing-subcontractors-from-appointment-to-payment'],
    ],
    'starting-an-advertising-or-creative-agency' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-an-outdoor-advertising-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-graphic-design-studio' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-makeup-hair-and-special-effects-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-costume-and-wardrobe-hire-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-subtitling-dubbing-and-audiobook-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-cultural-heritage-and-art-experience-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-an-online-publication-or-magazine' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-an-online-course-and-workshop-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-live-streaming-production-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-an-event-management-company' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
        'uses' => ['choosing-a-legal-structure', 'registering-the-business'],
    ],
    'promoting-a-concert-or-festival' => [
        'next' => [
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record what it earned and what it cost.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask people what to keep and what to change next time.'],
        ],
        'uses' => ['registering-the-business'],
    ],
    'starting-a-stage-sound-and-lighting-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-film-and-tv-production-company' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-video-production-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-post-production-and-editing-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-an-animation-and-visual-effects-studio' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-film-equipment-rental-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-screenwriting-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-casting-agency' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-film-location-services-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-an-independent-cinema-or-film-screening-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-video-game-studio' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
        'uses' => ['choosing-a-legal-structure', 'registering-the-business'],
    ],
    'starting-a-fashion-label' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
        'uses' => ['choosing-a-legal-structure', 'registering-the-business'],
    ],
    'starting-a-book-publishing-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
        'uses' => ['choosing-a-legal-structure', 'registering-the-business'],
    ],
    'starting-an-esports-events-and-player-management-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-gaming-lounge-or-vr-arcade' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-virtual-and-augmented-reality-studio' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-media-planning-and-buying-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-wedding-and-corporate-entertainment-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'organising-sports-entertainment-events' => [
        'next' => [
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record what it earned and what it cost.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask people what to keep and what to change next time.'],
        ],
    ],
    'starting-a-literary-agency' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-game-testing-and-localisation-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'making-documentaries-and-short-films' => [
        'next' => [
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record what it earned and what it cost.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask people what to keep and what to change next time.'],
        ],
    ],
    'starting-a-social-media-management-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-an-influencer-marketing-and-creator-management-agency' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-public-relations-agency' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-an-independent-record-label' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-music-recording-studio' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'earning-from-your-own-music' => [
        'next' => [
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record what it earned and what it cost.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask people what to keep and what to change next time.'],
        ],
    ],
    'starting-an-artist-management-and-booking-agency' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
        'uses' => ['opening-the-business-bank-account', 'registering-the-business'],
    ],
    'starting-a-dj-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
        'uses' => ['choosing-a-legal-structure', 'opening-the-business-bank-account'],
    ],
    'starting-an-online-radio-station' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
        'uses' => ['choosing-a-legal-structure'],
    ],
    'starting-a-music-school-or-teaching-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-music-publishing-and-licensing-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-an-entertainment-merchandise-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-voice-over-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
        'uses' => ['choosing-a-legal-structure'],
    ],
    'producing-a-theatre-show' => [
        'next' => [
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record what it earned and what it cost.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask people what to keep and what to change next time.'],
        ],
    ],
    'starting-a-content-creator-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
        'uses' => ['registering-the-business'],
    ],
    'starting-a-commercial-photography-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-brand-activation-and-experiential-marketing-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'producing-exhibitions-and-trade-shows' => [
        'next' => [
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record what it earned and what it cost.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask people what to keep and what to change next time.'],
        ],
    ],
    'starting-a-podcast-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
        'uses' => ['choosing-a-legal-structure', 'registering-the-business'],
    ],
    'starting-a-talent-and-modelling-agency' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
        'uses' => ['registering-the-business'],
    ],
    'starting-a-dance-or-performing-arts-school' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'producing-fashion-shows-and-pageants' => [
        'next' => [
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record what it earned and what it cost.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask people what to keep and what to change next time.'],
        ],
    ],
    'starting-an-event-ticketing-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-live-entertainment-venue-or-nightclub' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-stand-up-comedy-business' => [
        'next' => [
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'starting-a-cctv-and-access-control-business' => [
        'next' => [
            'running-cctv-and-access-control-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-cctv-and-access-control-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-an-electrical-contracting-business' => [
        'next' => [
            'running-electrical-contracting-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-electrical-contracting-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-a-furniture-making-business' => [
        'next' => [
            'running-furniture-orders-from-design-to-delivery' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-furniture-orders-from-design-to-delivery' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-a-motor-repair-workshop' => [
        'next' => [
            'running-motor-repair-workshop-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-motor-repair-workshop-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-a-network-installation-business' => [
        'next' => [
            'running-network-installation-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-network-installation-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
        'uses' => ['delivering-a-service-job-from-booking-to-sign-off'],
    ],
    'starting-a-plumbing-business' => [
        'next' => [
            'running-plumbing-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-plumbing-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-a-waterproofing-business' => [
        'next' => [
            'running-waterproofing-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-waterproofing-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-a-small-building-business' => [
        'next' => [
            'running-building-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-building-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-a-roofing-business' => [
        'next' => [
            'running-roofing-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-roofing-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-a-painting-business' => [
        'next' => [
            'running-painting-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-painting-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-a-tiling-and-flooring-business' => [
        'next' => [
            'running-tiling-and-flooring-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-tiling-and-flooring-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-a-ceiling-and-drywall-business' => [
        'next' => [
            'running-ceiling-and-drywall-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-ceiling-and-drywall-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-a-paving-and-landscaping-business' => [
        'next' => [
            'running-paving-and-landscaping-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-paving-and-landscaping-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-a-welding-and-steelwork-business' => [
        'next' => [
            'running-welding-and-steelwork-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-welding-and-steelwork-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-an-aluminium-and-glass-business' => [
        'next' => [
            'running-aluminium-and-glass-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-aluminium-and-glass-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-a-solar-and-inverter-business' => [
        'next' => [
            'running-solar-and-inverter-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-solar-and-inverter-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-a-generator-service-business' => [
        'next' => [
            'running-generator-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-generator-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-an-air-conditioning-and-refrigeration-business' => [
        'next' => [
            'running-air-conditioning-and-refrigeration-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-air-conditioning-and-refrigeration-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-an-appliance-repair-business' => [
        'next' => [
            'running-appliance-repair-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-appliance-repair-jobs' => [
        'next' => [
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the repair is fresh in the customer\'s mind.'],
            'monthly-stock-count' => ['why' => 'Count the spare parts, so the next repair does not wait for one.'],
        ],
    ],
    'starting-an-electric-motor-and-pump-repair-business' => [
        'next' => [
            'running-motor-and-pump-repair-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-motor-and-pump-repair-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-an-automation-and-control-business' => [
        'next' => [
            'running-automation-and-control-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-automation-and-control-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-a-gas-installation-business' => [
        'next' => [
            'running-gas-installation-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-gas-installation-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-a-phone-and-computer-repair-business' => [
        'next' => [
            'running-phone-and-computer-repair-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-phone-and-computer-repair-jobs' => [
        'next' => [
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the repair is fresh in the customer\'s mind.'],
            'monthly-stock-count' => ['why' => 'Count the spare parts, so the next repair does not wait for one.'],
        ],
    ],
    'starting-a-fibre-installation-business' => [
        'next' => [
            'running-fibre-installation-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-fibre-installation-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],
    'starting-an-electric-fence-and-gate-motor-business' => [
        'next' => [
            'running-electric-fence-and-gate-motor-jobs' => ['why' => 'The business is ready, so run each job the same careful way.'],
            'finding-your-first-customers' => ['why' => 'The business is ready, so find the people who will pay for it.'],
            'setting-up-bookkeeping-from-day-one' => ['why' => 'Record the money that comes in and goes out from the first job.'],
        ],
    ],
    'running-electric-fence-and-gate-motor-jobs' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The job is signed off, so send the invoice.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Ask while the job is fresh in the customer\'s mind.'],
        ],
    ],

    // Customer acquisition C1: the ways of finding customers.
    'asking-customers-for-introductions' => [
        'next' => [
            'answering-a-customer-enquiry' => ['why' => 'Somebody new contacts you, so answer well and fast.'],
            'working-with-referral-partners' => ['why' => 'Customers now send people, so ask other businesses to do the same.'],
        ],
    ],
    'getting-found-on-google-maps' => [
        'next' => [
            'earning-customer-reviews' => ['why' => 'People can find you, so give them a reason to trust you.'],
            'answering-a-customer-enquiry' => ['why' => 'Calls come in from the profile, so answer them the same careful way.'],
        ],
    ],
    'earning-customer-reviews' => [
        'next' => [
            'collecting-and-acting-on-customer-feedback' => ['why' => 'Reviews show what to fix, so change one thing at a time.'],
            'asking-customers-for-introductions' => ['why' => 'A customer who praised your work may know somebody with the same need.'],
        ],
    ],
    'winning-customers-on-whatsapp' => [
        'next' => [
            'writing-and-sending-a-quote' => ['why' => 'A chat becomes a job when the price is in writing.'],
            'keeping-customers-coming-back' => ['why' => 'People who bought through a chat are easy to look after there.'],
        ],
    ],
    'networking-to-find-customers' => [
        'next' => [
            'writing-and-sending-a-quote' => ['why' => 'Somebody you met wants a price, so send it while they remember you.'],
            'working-with-referral-partners' => ['why' => 'Some people you met serve the same customers, so agree to recommend each other.'],
        ],
    ],
    'working-with-referral-partners' => [
        'next' => [
            'answering-a-customer-enquiry' => ['why' => 'A partner sent somebody, so answer the same day.'],
            'forming-a-partnership-or-joint-venture' => ['why' => 'A partner who works well with you may be ready for larger work together.'],
        ],
    ],
    'visiting-businesses-to-sell' => [
        'next' => [
            'writing-and-sending-a-quote' => ['why' => 'A visit ended with interest, so send the price you promised.'],
            'reviewing-the-sales-pipeline-each-week' => ['why' => 'You now have several possible sales, so go through them every week.'],
        ],
    ],
    'asking-permission-to-send-marketing-messages' => [
        'next' => [
            'phoning-people-who-agreed-to-a-call' => ['why' => 'Some people agreed to a call, so plan it well.'],
            'planning-and-running-a-marketing-campaign' => ['why' => 'You have people who agreed to hear from you, so plan what to tell them.'],
        ],
    ],
    'phoning-people-who-agreed-to-a-call' => [
        'next' => [
            'writing-and-sending-a-quote' => ['why' => 'The call ended with interest, so send the price you promised.'],
            'reviewing-the-sales-pipeline-each-week' => ['why' => 'You now have several possible sales, so go through them every week.'],
        ],
    ],

    // Customer acquisition C6, first batch.
    'winning-customers-on-linkedin' => [
        'next' => [
            'networking-to-find-customers' => ['why' => 'You know some names now, so meet a few of them in person.'],
            'writing-and-sending-a-quote' => ['why' => 'A talk ended with interest, so send the price you promised.'],
        ],
    ],
    'advertising-on-google-search' => [
        'next' => [
            'answering-a-customer-enquiry' => ['why' => 'You paid for each of these calls, so answer them fast and well.'],
            'earning-customer-reviews' => ['why' => 'People who compare you with others can read what your customers say.'],
        ],
    ],
    'advertising-on-facebook-and-instagram' => [
        'next' => [
            'answering-a-customer-enquiry' => ['why' => 'People write because of the advert, so answer them the same day.'],
            'keeping-customers-coming-back' => ['why' => 'You paid to win these customers, so look after them.'],
        ],
    ],
    'selling-at-markets-and-pop-ups' => [
        'next' => [
            'keeping-customers-coming-back' => ['why' => 'Some people asked to hear from you, so tell them where you are next.'],
            'setting-prices-that-cover-your-costs' => ['why' => 'You counted what the day left you, so check your prices.'],
        ],
    ],
    'giving-talks-and-workshops' => [
        'next' => [
            'asking-permission-to-send-marketing-messages' => ['why' => 'Some people want to hear more, so get their agreement in the right way.'],
            'making-short-videos-to-find-customers' => ['why' => 'The questions from the room can each become a short video.'],
        ],
    ],
    'exhibiting-at-a-trade-show' => [
        'next' => [
            'writing-and-sending-a-quote' => ['why' => 'Visitors asked for a price, so send it while they remember you.'],
            'reviewing-the-sales-pipeline-each-week' => ['why' => 'You came home with many open talks. Look at them every week.'],
        ],
    ],
    'making-short-videos-to-find-customers' => [
        'next' => [
            'winning-customers-on-whatsapp' => ['why' => 'People who saw a video send a message, so be ready to answer.'],
            'posting-on-social-media-every-week' => ['why' => 'A fixed day each week keeps the videos coming.'],
        ],
    ],
    'advertising-with-flyers-and-local-media' => [
        'next' => [
            'answering-a-customer-enquiry' => ['why' => 'People will phone, so agree how each call is answered.'],
            'planning-and-running-a-marketing-campaign' => ['why' => 'One small test worked, so plan the next one with a budget.'],
        ],
    ],
    'demonstrating-what-you-sell' => [
        'next' => [
            'writing-and-sending-a-quote' => ['why' => 'They have seen it work, so put the price in writing.'],
            'collecting-and-acting-on-customer-feedback' => ['why' => 'You wrote down what stopped people. Use it.'],
        ],
    ],
    'selling-through-resellers-and-agents' => [
        'next' => [
            'running-a-customer-contract-and-its-renewal' => ['why' => 'You signed an agreement, so watch its dates and terms.'],
            'reviewing-doubtful-debts-and-writing-off-bad-debts' => ['why' => 'Partners pay later than people at a till, so watch what is open.'],
        ],
    ],
    'joining-an-industry-association' => [
        'next' => [
            'networking-to-find-customers' => ['why' => 'The meetings help only when you talk to people and follow up.'],
            'working-with-referral-partners' => ['why' => 'A member who passes on work can become a steady partner.'],
        ],
    ],
    'winning-back-past-customers' => [
        'next' => [
            'keeping-customers-coming-back' => ['why' => 'They are back, so look after them before they go quiet again.'],
            'handling-a-customer-complaint' => ['why' => 'Some left after a problem. Deal with the next one sooner.'],
        ],
    ],
    'selling-on-an-online-marketplace' => [
        'next' => [
            'setting-prices-that-cover-your-costs' => ['why' => 'You know the real fees now, so check your prices again.'],
            'setting-up-a-website-and-online-presence' => ['why' => 'A site of your own means you do not depend on one marketplace.'],
        ],
    ],
    'subcontracting-for-larger-businesses' => [
        'next' => [
            'invoicing-and-following-up' => ['why' => 'The work is done, so make sure the money comes on the agreed day.'],
            'getting-on-the-supplier-list-of-a-large-company' => ['why' => 'You have work to show and papers in order, so offer them to a larger buyer.'],
        ],
    ],
    'getting-on-the-supplier-list-of-a-large-company' => [
        'next' => [
            'writing-and-sending-a-quote' => ['why' => 'A buyer asks for a price, so send a complete one.'],
            'reviewing-the-sales-pipeline-each-week' => ['why' => 'These sales take months, so look at each of them every week.'],
        ],
    ],
    'selling-more-to-customers-you-have' => [
        'next' => [
            'keeping-customers-coming-back' => ['why' => 'They bought again, so stay in touch in a way they like.'],
            'asking-customers-for-introductions' => ['why' => 'A customer who came back is a good person to ask who else needs you.'],
        ],
    ],
];
