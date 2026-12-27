<?php

/*
 * Guided onboarding G1: what each library process is to one business. The first rule that holds decides; a process with no rule that holds
 * is good practice (should), and the pages say the sentence in `default` once.
 *
 *   label    must        the law requires it of this business, or later work cannot start without it
 *            should      good practice for this kind and size of business
 *            optional    only if it suits the business, or only when something happens
 *            left_out    does not apply; the business can bring it back
 *   when     every condition must hold (App\Services\Journey\JourneyFacts). [] always holds, so it comes last. A condition on something the
 *            business has not said never holds: nothing is guessed, and never that the law applies
 *   reason   the sentence shown
 *   source   for a duty in law: the official page or Act it comes from. A source that a process merely lists is not a duty
 *   before   for a must that is not law: the process that cannot start without it
 *
 * Every must has a source or a before, which the tests check. What a business answered itself always comes before these rules.
 */

$trading = ['starting', 'running', 'growing', 'established'];
$own = ['sole_proprietor', 'partnership'];
$happens = 'Only when it happens. Knowing where it is saves time on the day.';
$food = 'https://www.health.gov.za/wp-content/uploads/2024/10/Regulations-governing-general-hygiene-requirements-for-food-premises-the-transport-of-food-and-related-matters-R638-of-2018.pdf';
$bcea = 'https://admin.labour.gov.za/DocumentCenter/Acts/Basic%20Conditions%20of%20Employment/Act%20-%20Basic%20Conditions%20of%20Employment.pdf';
$ohsa = 'https://www.gov.za/documents/occupational-health-and-safety-act';

return [
    'default' => 'Good practice for most businesses.',

    'rules' => [
        // ---------------------------------------------------------------- 1. Business foundations
        'testing-a-business-idea' => [
            ['label' => 'must', 'when' => ['stage' => ['idea']], 'before' => 'working-out-start-up-costs-and-a-first-budget', 'reason' => 'Find out whether people will pay before you work out what it costs to start.'],
            ['label' => 'optional', 'when' => ['stage' => ['running', 'growing', 'established']], 'reason' => 'The business already sells. Use it again for a new idea.'],
        ],
        'defining-what-you-sell-and-to-whom' => [
            ['label' => 'must', 'when' => ['stage' => ['idea', 'starting']], 'before' => 'setting-prices-that-cover-your-costs', 'reason' => 'You can only set a price once it is clear what you sell and to whom.'],
        ],
        'researching-competitors' => [
            ['label' => 'optional', 'when' => ['stage' => ['running', 'growing', 'established']], 'reason' => 'Useful when sales change or a new competitor opens nearby.'],
        ],
        'researching-customers-and-the-market' => [
            ['label' => 'optional', 'when' => ['stage' => ['running', 'growing', 'established']], 'reason' => 'Useful before a new product or a new area.'],
        ],
        'working-out-start-up-costs-and-a-first-budget' => [
            ['label' => 'left_out', 'when' => ['stage' => ['running', 'growing', 'established']], 'reason' => 'You said the business is already running.'],
        ],
        'choosing-a-legal-structure' => [
            ['label' => 'left_out', 'when' => ['legal' => ['company', 'sole_proprietor', 'partnership', 'cooperative', 'non_profit', 'public_entity']], 'reason' => 'You have already said what the business is in law.'],
            ['label' => 'must', 'when' => ['stage' => ['idea', 'starting']], 'before' => 'registering-the-business', 'reason' => 'What you register, and whether you must, depends on this choice.'],
        ],
        'agreeing-ownership-and-roles-between-founders' => [
            ['label' => 'left_out', 'when' => ['legal' => ['sole_proprietor']], 'reason' => 'A sole proprietor owns the business alone.'],
            ['label' => 'left_out', 'when' => ['size' => ['solo']], 'reason' => 'You said it is just you.'],
            ['label' => 'should', 'when' => ['legal' => ['partnership']], 'reason' => 'Partners who agree on money and roles early have less to argue about later.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only if more than one person owns the business.'],
        ],
        'registering-the-business' => [
            ['label' => 'left_out', 'when' => ['registered' => true], 'reason' => 'The business already has a registration number.'],
            ['label' => 'optional', 'when' => ['legal' => $own], 'reason' => 'You trade in your own name, so there is no company to register. Use this if you decide to form one.'],
            ['label' => 'should', 'when' => [], 'reason' => 'You may trade in your own name, but many customers and lenders ask for a registered company.'],
        ],
        'deciding-whether-to-register-for-vat' => [
            ['label' => 'should', 'when' => [], 'reason' => 'It is only compulsory above a yearly amount of sales, so check where you stand.'],
        ],
        'registering-for-income-tax-and-provisional-tax' => [
            ['label' => 'must', 'when' => ['legal' => ['company'], 'stage' => $trading], 'before' => 'filing-the-company-income-tax-return', 'reason' => 'SARS usually gives a new company its tax number by itself. You need that number, and access to eFiling, before the company can file.'],
            ['label' => 'must', 'when' => ['legal' => $own, 'stage' => $trading], 'source' => 'https://www.sars.gov.za/types-of-tax/provisional-tax/', 'reason' => 'What the business earns is your own income for tax, and someone who earns business income pays tax during the year.'],
        ],
        'getting-a-trading-licence-and-zoning-approval' => [
            ['label' => 'must', 'when' => ['food' => true, 'stage' => $trading], 'source' => $food, 'reason' => 'A place where food is handled for the public needs a Certificate of Acceptability. Selling meals can also need a business licence.'],
            ['label' => 'should', 'when' => [], 'reason' => 'Some work needs a licence, and your municipality decides what may be done where, even at home. Check before you spend.'],
        ],
        'opening-the-business-bank-account' => [
            ['label' => 'must', 'when' => ['stage' => $trading], 'before' => 'monthly-bookkeeping-close', 'reason' => 'The monthly books start from the business bank statement.'],
        ],

        // ---------------------------------------------------------------- 2. Setting up the business
        'setting-up-bookkeeping-from-day-one' => [
            ['label' => 'must', 'when' => ['stage' => $trading], 'source' => 'https://www.sars.gov.za/businesses-and-employers/small-businesses-taxpayers/starting-a-business-and-tax/record-keeping/', 'reason' => 'A business must keep records that show what it earned and spent, and SARS may ask to see them.'],
        ],
        'writing-a-privacy-notice-and-meeting-popia-basics' => [
            ['label' => 'must', 'when' => ['stage' => $trading], 'source' => 'https://www.gov.za/sites/default/files/gcis_document/201409/3706726-11act4of2013protectionofpersonalinforcorrect.pdf', 'reason' => 'POPIA applies to every business that keeps names, numbers or other details of people.'],
        ],
        'finding-your-first-customers' => [
            ['label' => 'optional', 'when' => ['stage' => ['running', 'growing', 'established']], 'reason' => 'You already have customers. Use it for a new group of customers.'],
        ],
        'writing-the-first-company-policies' => [
            ['label' => 'should', 'when' => ['employs' => ['yes']], 'reason' => 'You employ people, and written rules treat everyone the same.'],
            ['label' => 'left_out', 'when' => ['employs' => ['none']], 'reason' => 'You said you employ nobody.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only once you employ someone.'],
        ],
        'opening-an-account-with-a-supplier' => [
            ['label' => 'should', 'when' => ['stock' => true], 'reason' => 'You buy goods to sell, and an account sets the price and when you pay.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only if you buy from the same supplier often.'],
        ],
        'finding-and-leasing-premises' => [
            ['label' => 'left_out', 'when' => ['premises' => false], 'reason' => 'This kind of business can usually be run without premises of its own.'],
            ['label' => 'should', 'when' => ['premises' => true, 'stage' => ['idea', 'starting']], 'reason' => 'This kind of business needs a place, and a lease is hard to get out of.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only when you need a first place, or a different one.'],
        ],
        'getting-a-b-bbee-affidavit-or-certificate' => [
            ['label' => 'optional', 'when' => [], 'reason' => 'Only if customers or tenders ask for it.'],
        ],
        'registering-on-the-central-supplier-database' => [
            ['label' => 'optional', 'when' => [], 'reason' => 'Only if you want to sell to government.'],
        ],

        // ---------------------------------------------------------------- 3. Running the business
        'filing-the-company-annual-return' => [
            ['label' => 'must', 'when' => ['legal' => ['company'], 'stage' => $trading], 'source' => 'https://annualreturns.cipc.co.za/docs/FAQ_Annual_Returns.pdf', 'reason' => 'Every company files a return with CIPC each year, even when it did not trade.'],
            ['label' => 'left_out', 'when' => ['legal' => $own], 'reason' => 'Only companies and close corporations file this.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only if the business is a registered company. If it is, the law requires it.'],
        ],
        'filing-the-company-income-tax-return' => [
            ['label' => 'must', 'when' => ['legal' => ['company'], 'stage' => $trading], 'source' => 'https://www.sars.gov.za/faq/faq-when-must-the-itr14-return-be-submitted-to-sars/', 'reason' => 'A company sends SARS its own income tax return every year.'],
            ['label' => 'left_out', 'when' => ['legal' => $own], 'reason' => 'You declare what the business earns in your own tax return.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only if the business is a registered company. If it is, the law requires it.'],
        ],
        'year-end-and-the-annual-financial-statements' => [
            ['label' => 'must', 'when' => ['legal' => ['company'], 'stage' => $trading], 'before' => 'filing-the-company-income-tax-return', 'reason' => 'The company tax return is prepared from the financial statements.'],
        ],
        'paying-provisional-tax' => [
            ['label' => 'must', 'when' => ['legal' => ['company', ...$own], 'stage' => $trading], 'source' => 'https://www.sars.gov.za/types-of-tax/provisional-tax/', 'reason' => 'Companies, and people who earn business income, pay income tax during the year. A business registered for turnover tax uses that instead.'],
        ],
        'submitting-the-vat-return' => [
            ['label' => 'optional', 'when' => [], 'reason' => 'Only if the business is registered for VAT. If it is, the law requires a return for every tax period.'],
        ],
        'answering-a-request-for-personal-information' => [['label' => 'optional', 'when' => [], 'reason' => $happens]],
        'responding-to-a-data-breach' => [['label' => 'optional', 'when' => [], 'reason' => $happens]],
        'responding-to-a-cyber-attack-or-lost-device' => [['label' => 'optional', 'when' => [], 'reason' => $happens]],
        'making-an-insurance-claim' => [['label' => 'optional', 'when' => [], 'reason' => $happens]],
        'answering-a-legal-claim-or-letter-of-demand' => [['label' => 'optional', 'when' => [], 'reason' => $happens]],
        'handling-returns-and-refunds' => [
            ['label' => 'left_out', 'when' => ['stock' => false], 'reason' => 'You do not usually sell goods that people bring back.'],
        ],
        'keeping-a-fixed-asset-register' => [
            ['label' => 'should', 'when' => ['equipment' => true], 'reason' => 'You depend on equipment, and the list helps with tax and insurance.'],
            ['label' => 'optional', 'when' => ['equipment' => false], 'reason' => 'Useful once you own more than a computer or two.'],
        ],
        'approving-and-paying-expense-claims' => [
            ['label' => 'should', 'when' => ['employs' => ['yes']], 'reason' => 'People who pay for something out of their own pocket want to know when they get it back.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only when other people spend money for the business.'],
        ],
        'handling-petty-cash' => [['label' => 'optional', 'when' => [], 'reason' => 'Only if the business keeps cash for small payments.']],
        'monthly-stock-count' => [
            ['label' => 'should', 'when' => ['stock' => true], 'reason' => 'You keep goods to sell. A count shows what is really there.'],
            ['label' => 'optional', 'when' => ['stock' => false, 'jobs' => true, 'equipment' => true], 'reason' => 'Only if you keep materials for your jobs.'],
            ['label' => 'left_out', 'when' => ['stock' => false], 'reason' => 'You do not usually keep goods to sell.'],
        ],
        'reordering-stock-before-it-runs-out' => [
            ['label' => 'should', 'when' => ['stock' => true], 'reason' => 'You keep goods to sell, and an empty shelf sells nothing.'],
            ['label' => 'optional', 'when' => ['stock' => false, 'jobs' => true, 'equipment' => true], 'reason' => 'Only if you keep materials for your jobs.'],
            ['label' => 'left_out', 'when' => ['stock' => false], 'reason' => 'You do not usually keep goods to sell.'],
        ],
        'receiving-stock-and-checking-deliveries' => [
            ['label' => 'should', 'when' => ['stock' => true], 'reason' => 'You buy goods to sell. Check them before you pay for them.'],
            ['label' => 'optional', 'when' => ['stock' => false, 'jobs' => true, 'equipment' => true], 'reason' => 'Only if materials are delivered to you.'],
            ['label' => 'left_out', 'when' => ['stock' => false], 'reason' => 'You do not usually receive goods to sell.'],
        ],
        'maintaining-equipment-and-vehicles' => [
            ['label' => 'should', 'when' => ['equipment' => true], 'reason' => 'Your work stops when your equipment does.'],
            ['label' => 'optional', 'when' => ['equipment' => false], 'reason' => 'Only if you depend on a vehicle or machine.'],
        ],
        'opening-and-closing-the-business-each-day' => [
            ['label' => 'should', 'when' => ['premises' => true], 'reason' => 'You have a place to open and lock up, often with cash and goods inside.'],
            ['label' => 'left_out', 'when' => ['premises' => false], 'reason' => 'This kind of business usually has no premises to open and close.'],
        ],
        'delivering-a-service-job-from-booking-to-sign-off' => [
            ['label' => 'should', 'when' => ['jobs' => true], 'reason' => 'You work job by job. The same steps every time mean fewer call-backs.'],
            ['label' => 'left_out', 'when' => ['jobs' => false], 'reason' => 'You do not usually do jobs for customers.'],
        ],
        'taking-and-fulfilling-a-customer-order' => [
            ['label' => 'should', 'when' => ['stock' => true], 'reason' => 'You sell goods, and one way of filling orders means fewer mistakes.'],
            ['label' => 'left_out', 'when' => ['stock' => false], 'reason' => 'You do not usually sell goods to order.'],
        ],
        'running-a-project-from-start-to-finish' => [['label' => 'optional', 'when' => [], 'reason' => 'Only for work that takes more than a few days.']],
        'running-a-customer-contract-and-its-renewal' => [
            ['label' => 'should', 'when' => ['industry' => ['professional', 'technology', 'finance']], 'reason' => 'Your work often runs on contracts, and their end dates are easy to miss.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only if customers sign contracts that run over time.'],
        ],
        'planning-and-running-a-marketing-campaign' => [['label' => 'optional', 'when' => [], 'reason' => 'Only when you have an offer or a season to promote.']],
        'planning-the-week-s-work-and-capacity' => [
            ['label' => 'should', 'when' => ['jobs' => true], 'reason' => 'You work job by job, so the week needs a plan before it is full.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Useful when there is more work than time.'],
        ],
        'handling-customer-support-requests' => [['label' => 'optional', 'when' => [], 'reason' => 'Only if customers ask for help after they buy.']],
        'approving-purchases-and-issuing-purchase-orders' => [
            ['label' => 'should', 'when' => ['employees' => 5], 'reason' => 'With this many people, someone should agree to a purchase before it is made.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only when people other than the owner buy for the business.'],
        ],
        'keeping-one-register-of-all-contracts' => [['label' => 'optional', 'when' => [], 'reason' => 'Useful once there are more than a few agreements.']],

        // ---------------------------------------------------------------- 4. Taking on and managing staff
        'writing-a-job-description-and-advert' => [['label' => 'optional', 'when' => [], 'reason' => 'Only when you are hiring.']],
        'interviewing-and-choosing-a-candidate' => [['label' => 'optional', 'when' => [], 'reason' => 'Only when you are hiring.']],
        'hiring-and-onboarding-an-employee' => [
            ['label' => 'must', 'when' => ['employs' => ['yes']], 'source' => $bcea, 'reason' => 'An employee must be given the terms of the job in writing when they start.'],
            ['label' => 'should', 'when' => [], 'reason' => 'You plan to hire. Read it before the first person starts.'],
        ],
        'monthly-payroll-and-emp201' => [
            ['label' => 'must', 'when' => ['employs' => ['yes']], 'source' => 'https://www.sars.gov.za/types-of-tax/pay-as-you-earn/', 'reason' => 'An employer takes tax off pay where it is due and pays it to SARS every month.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only once you employ someone.'],
        ],
        'workplace-health-and-safety-basics' => [
            ['label' => 'must', 'when' => ['employs' => ['yes']], 'source' => $ohsa, 'reason' => 'Every employer must keep the workplace as safe as is reasonably possible.'],
        ],
        'keeping-working-time-and-overtime-records' => [
            ['label' => 'must', 'when' => ['employees' => 5], 'source' => $bcea, 'reason' => 'An employer with five or more people must keep a record of the time each one worked and what they were paid.'],
            ['label' => 'should', 'when' => [], 'reason' => 'Pay is only right when the hours are.'],
        ],
        'preparing-the-employment-equity-plan-and-report' => [
            ['label' => 'must', 'when' => ['employees' => 50], 'source' => 'https://www.gov.za/sites/default/files/gcis_document/202304/48418employment-equity-amendment-act42022.pdf', 'reason' => 'An employer of 50 people or more must have an employment equity plan and report on it every year.'],
            ['label' => 'left_out', 'when' => ['employees_below' => 50], 'reason' => 'It applies from 50 employees.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only from 50 employees.'],
        ],
        'running-health-and-safety-representatives-and-the-committee' => [
            ['label' => 'must', 'when' => ['employees' => 21], 'source' => $ohsa, 'reason' => 'A workplace with more than 20 employees must appoint health and safety representatives in writing.'],
            ['label' => 'left_out', 'when' => ['employees_below' => 21], 'reason' => 'It applies to a workplace with more than 20 employees.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only for a workplace with more than 20 employees.'],
        ],
        'reporting-an-injury-at-work' => [
            ['label' => 'should', 'when' => ['industry' => ['construction', 'mining', 'manufacturing', 'logistics', 'agriculture']], 'reason' => 'People get hurt in this kind of work. Know whom to tell, and how fast, before it happens.'],
            ['label' => 'optional', 'when' => [], 'reason' => $happens],
        ],
        'managing-poor-work-performance-fairly' => [['label' => 'optional', 'when' => [], 'reason' => $happens]],
        'handling-a-disciplinary-matter-fairly' => [['label' => 'optional', 'when' => [], 'reason' => $happens]],
        'handling-an-employee-grievance' => [['label' => 'optional', 'when' => [], 'reason' => $happens]],
        'when-an-employee-resigns-or-leaves' => [['label' => 'optional', 'when' => [], 'reason' => $happens]],
        'managing-long-illness-or-injury' => [['label' => 'optional', 'when' => [], 'reason' => $happens]],
        'retrenching-employees-fairly' => [['label' => 'optional', 'when' => [], 'reason' => 'Only when you start to think a job may have to go. Read it before you decide.']],
        'running-the-weekly-staff-meeting' => [
            ['label' => 'should', 'when' => ['employees' => 5], 'reason' => 'With this many people, a short weekly meeting keeps the work together.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Useful once there are more than a few people.'],
        ],
        'running-performance-reviews' => [
            ['label' => 'should', 'when' => ['employees' => 5], 'reason' => 'With this many people, you can no longer talk about work only in passing.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Useful once there are more than a few people.'],
        ],
        'setting-up-departments-as-the-business-grows' => [
            ['label' => 'should', 'when' => ['employees' => 20], 'reason' => 'With this many people, each part of the business needs someone who answers for it.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only when one person can no longer oversee all the work.'],
        ],
        'appointing-a-manager-or-supervisor' => [
            ['label' => 'should', 'when' => ['employees' => 10], 'reason' => 'With this many people, the owner can no longer oversee every job.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only when one person can no longer oversee all the work.'],
        ],
        'managing-subcontractors-from-appointment-to-payment' => [
            ['label' => 'should', 'when' => ['industry' => ['construction']], 'reason' => 'Building work often depends on other contractors, and their work becomes your problem.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only if another business does part of your work.'],
        ],

        // ---------------------------------------------------------------- 5. Improving performance
        'reviewing-the-sales-pipeline-each-week' => [
            ['label' => 'should', 'when' => ['model' => ['businesses', 'both']], 'reason' => 'You sell to other businesses, where a sale takes time and is easily forgotten.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only if you follow up quotes or enquiries before people buy.'],
        ],
        'reviewing-suppliers-every-quarter' => [
            ['label' => 'should', 'when' => ['stock' => true], 'reason' => 'What you sell is only as good as what you buy.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only if you depend on a few suppliers.'],
        ],
        'automating-a-repeated-task' => [['label' => 'optional', 'when' => [], 'reason' => 'Only when the same task keeps taking your time.']],
        'reviewing-doubtful-debts-and-writing-off-bad-debts' => [
            ['label' => 'should', 'when' => ['model' => ['businesses', 'both']], 'reason' => 'You sell to other businesses, and some of them will not pay.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only if customers pay you later.'],
        ],

        // ---------------------------------------------------------------- 6. Expansion and long-term growth
        'launching-a-new-product-or-service' => [['label' => 'optional', 'when' => [], 'reason' => 'Only if you want to sell something new.']],
        'entering-a-new-market-or-area' => [['label' => 'optional', 'when' => [], 'reason' => 'Only if you want to sell somewhere new.']],
        'bidding-for-a-government-tender' => [['label' => 'optional', 'when' => [], 'reason' => 'Only if you want to sell to government.']],
        'applying-for-a-government-grant-or-incentive' => [['label' => 'optional', 'when' => [], 'reason' => 'Only if you have a project that a programme supports.']],
        'exporting-for-the-first-time' => [['label' => 'optional', 'when' => [], 'reason' => 'Only if you want to sell outside South Africa.']],
        'getting-ready-for-investors-or-a-loan' => [['label' => 'optional', 'when' => [], 'reason' => 'Only if you want to borrow or bring in an investor.']],
        'opening-a-second-location' => [
            ['label' => 'left_out', 'when' => ['premises' => false], 'reason' => 'This kind of business usually has no premises to add to.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only if the first place is busy and makes a profit.'],
        ],
        'forming-a-partnership-or-joint-venture' => [['label' => 'optional', 'when' => [], 'reason' => 'Only if you want to work with another business.']],
        'holding-board-and-shareholder-meetings' => [
            ['label' => 'left_out', 'when' => ['legal' => $own], 'reason' => 'Only companies have a board and shareholders.'],
            ['label' => 'should', 'when' => ['legal' => ['company']], 'reason' => 'Some company decisions are only valid when the board or shareholders make them.'],
            ['label' => 'optional', 'when' => [], 'reason' => 'Only if the business is a company.'],
        ],
        'selling-or-buying-a-business' => [['label' => 'optional', 'when' => [], 'reason' => 'Only if you want to sell or buy one.']],
        'closing-a-business-properly' => [['label' => 'optional', 'when' => [], 'reason' => 'Only if you decide to stop.']],

        // ---------------------------------------------------------------- Written for one industry (config/industry_packs.php)
        'doing-the-daily-food-safety-checks' => [
            ['label' => 'must', 'when' => ['food' => true, 'stage' => $trading], 'source' => $food, 'reason' => 'The person in charge of a food business must keep the premises, the equipment and the food safe every day.'],
        ],
        'training-food-handlers-and-keeping-the-records' => [
            ['label' => 'must', 'when' => ['food' => true, 'employs' => ['yes']], 'source' => $food, 'reason' => 'Everyone who handles food must be trained in food safety.'],
        ],
        'opening-a-building-site-with-its-safety-file' => [
            ['label' => 'must', 'when' => ['industry' => ['construction'], 'employs' => ['yes']], 'source' => 'https://www.gov.za/sites/default/files/gcis_document/201409/37305rg10113gon84.pdf', 'reason' => 'A contractor must have a health and safety plan and file for the site before work starts.'],
        ],
    ],
];
