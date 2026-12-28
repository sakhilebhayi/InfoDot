<?php

/*
|--------------------------------------------------------------------------
| Process recommendations (business journey, Phase D)
|--------------------------------------------------------------------------
|
| Each rule recommends one library process to a business and says why, in a sentence the business can check against what it told InfoDot.
| Rules, not AI: App\Services\Journey\ProcessRecommendations reads only what the business said about itself (its discovery answers and
| profile), the platforms it holds and the processes it already has or has set aside. Nothing is estimated.
|
| A process is only ever recommended while it is still to do: one the business has adopted, says is already in place, or has set aside as
| not for it is never shown. The first rule that holds for a process is the one shown, so rules are ordered do-first, then can-wait, then
| later.
|
| A rule:
|   process   the library template's slug (database/processes/journey_levels.php)
|   priority  first (do this first), wait (can wait) or later
|   when      every condition must hold:
|               industry   => [keys of config/industries.php]
|               stage      => [keys of config('onboarding.stages')]
|               offering   => [keys of config('journey.offerings')]
|               model      => [keys of config('journey.business_models')]
|               size       => [keys of config('onboarding.size_bands')]
|               employees  => minimum number of employees (from the employee count, or none when the business says it employs nobody)
|               employs    => [keys of JourneySetting::EMPLOYS]
|               challenges => [keys of config('journey.challenges')], any one of them
|               objectives => [keys of config('onboarding.objectives')], any one of them
|               lacks      => [platform keys] the business does not hold
|   reason    the sentence shown. :company, :industry, :stage, :offering, :model, :size and :employees are filled in from the facts.
|
| A condition on a fact the business has not given yet does not guess: the rule waits, and the business is asked for that fact (see
| `questions`), when every other condition already holds. A rule with no condition, or one this file does not describe, never fires.
|
*/

return [

    // How many recommendations a business sees at once, at most, and how many questions.
    'limit' => 8,
    'question_limit' => 3,

    'priorities' => [
        'first' => 'Do first',
        'wait' => 'Can wait',
        'later' => 'Later',
    ],

    // What InfoDot asks for when a rule needs a fact the business has not given. `field` is the question's id on the discovery page.
    'questions' => [
        'industry' => ['ask' => 'What industry is the business in?', 'where' => 'business'],
        'stage' => ['ask' => 'Where is the business now: an idea, just starting, running, growing or established?', 'where' => 'discovery'],
        'offering' => ['ask' => 'Does the business sell products, services or both?', 'where' => 'discovery'],
        'model' => ['ask' => 'Does it sell to other businesses, to the public, or both?', 'where' => 'discovery'],
        'size' => ['ask' => 'How many people work in the business, including you?', 'where' => 'discovery'],
        'employees' => ['ask' => 'How many people does the business employ?', 'where' => 'discovery'],
        'challenges' => ['ask' => 'What are the biggest challenges for the business right now?', 'where' => 'discovery'],
        'objectives' => ['ask' => 'What does the business most want help with?', 'where' => 'discovery'],
    ],

    'rules' => [
        // ------------------------------------------------------------------ do first

        // Where the business is.
        ['process' => 'testing-a-business-idea', 'priority' => 'first', 'when' => ['stage' => ['idea']],
            'reason' => 'You said :company is still an idea. Testing it with a few real customers costs little and shows whether people will pay.'],
        ['process' => 'working-out-start-up-costs-and-a-first-budget', 'priority' => 'first', 'when' => ['stage' => ['idea', 'starting']],
            'reason' => 'You said :company is :stage. Knowing the start-up costs early shows how much money you need before you spend it.'],
        ['process' => 'registering-the-business', 'priority' => 'first', 'when' => ['stage' => ['starting']],
            'reason' => 'You said :company is :stage. Registering it is what most banks, customers and suppliers ask for first.'],
        ['process' => 'opening-the-business-bank-account', 'priority' => 'first', 'when' => ['stage' => ['starting']],
            'reason' => 'You said :company is :stage. A separate bank account keeps the business money apart from your own from the first sale.'],
        ['process' => 'setting-up-bookkeeping-from-day-one', 'priority' => 'first', 'when' => ['stage' => ['starting', 'running']],
            'reason' => 'You said :company is :stage. Books kept from the start make tax returns and loan applications far easier.'],

        // What it sells.
        ['process' => 'monthly-stock-count', 'priority' => 'first', 'when' => ['offering' => ['products', 'both']],
            'reason' => 'You sell :offering and have no stock count yet. A monthly count shows what is really on the shelf and what has gone missing.'],
        ['process' => 'taking-and-fulfilling-a-customer-order', 'priority' => 'first', 'when' => ['offering' => ['products', 'both']],
            'reason' => 'You sell :offering. One way of taking and filling an order means fewer wrong or late deliveries.'],
        ['process' => 'writing-and-sending-a-quote', 'priority' => 'first', 'when' => ['offering' => ['services', 'both']],
            'reason' => 'You sell :offering. A clear written quote sets the price and the scope before any work starts.'],
        ['process' => 'delivering-a-service-job-from-booking-to-sign-off', 'priority' => 'first', 'when' => ['offering' => ['services', 'both']],
            'reason' => 'You sell :offering. Running every job the same way, from booking to the customer signing it off, is what lets you charge for it with confidence.'],

        // Its industry.
        ['process' => 'opening-and-closing-the-business-each-day', 'priority' => 'first', 'when' => ['industry' => ['retail', 'hospitality']],
            'reason' => ':company is in :industry. Opening and closing the same way every day protects the cash, the stock and the premises.'],
        ['process' => 'handling-returns-and-refunds', 'priority' => 'first', 'when' => ['industry' => ['retail']],
            'reason' => ':company is in :industry. Customers will bring things back, and a set way of handling it keeps refunds fair and recorded.'],
        ['process' => 'writing-customer-terms-and-conditions', 'priority' => 'first', 'when' => ['industry' => ['professional', 'technology']],
            'reason' => ':company sells professional work. Written terms say what is included, when you are paid and what happens if a client is unhappy.'],
        ['process' => 'running-a-customer-contract-and-its-renewal', 'priority' => 'first', 'when' => ['industry' => ['professional', 'technology']],
            'reason' => ':company sells professional work. Tracking each client contract to its end date means none runs out or renews unnoticed.'],
        ['process' => 'workplace-health-and-safety-basics', 'priority' => 'first', 'when' => ['industry' => ['mining', 'construction', 'manufacturing']],
            'reason' => ':company is in :industry, where work can be dangerous. Health and safety rules come before the first shift, not after an accident.'],
        ['process' => 'reporting-an-injury-at-work', 'priority' => 'first', 'when' => ['industry' => ['mining', 'construction', 'manufacturing']],
            'reason' => ':company is in :industry. Knowing exactly what to do and whom to tell when someone is hurt saves time when it matters.'],
        ['process' => 'maintaining-equipment-and-vehicles', 'priority' => 'first', 'when' => ['industry' => ['mining', 'construction', 'logistics', 'agriculture']],
            'reason' => ':company is in :industry and depends on its equipment. Planned maintenance costs less than a breakdown on the job.'],

        // Who it sells to.
        ['process' => 'invoicing-and-following-up', 'priority' => 'first', 'when' => ['model' => ['businesses', 'both']],
            'reason' => 'You sell to other businesses, which usually pay on invoice. A set way of invoicing and following up gets you paid on time.'],

        // Its people.
        ['process' => 'monthly-payroll-and-emp201', 'priority' => 'first', 'when' => ['employees' => 1],
            'reason' => ':company employs :employees. Pay and the monthly EMP201 return to SARS are due every month.'],

        // What it says it struggles with.
        ['process' => 'testing-a-business-idea', 'priority' => 'first', 'when' => ['challenges' => ['idea']],
            'reason' => 'You said finding a profitable idea is one of your biggest challenges. A small test shows whether people will pay before you spend much.'],
        ['process' => 'writing-a-one-page-business-plan', 'priority' => 'first', 'when' => ['challenges' => ['start']],
            'reason' => 'You said knowing how to start is one of your biggest challenges. One page puts the customer, the price and the costs side by side.'],
        ['process' => 'registering-the-business', 'priority' => 'first', 'when' => ['challenges' => ['compliance'], 'stage' => ['idea', 'starting']],
            'reason' => 'You said registration and compliance is one of your biggest challenges. This shows what to register, where, and in what order.'],
        ['process' => 'hiring-and-onboarding-an-employee', 'priority' => 'first', 'when' => ['challenges' => ['employees'], 'employs' => ['none', 'planning']],
            'reason' => 'You said managing employees is one of your biggest challenges. Starting the first person well, with the terms in writing, prevents most of it.'],
        ['process' => 'finding-your-first-customers', 'priority' => 'first', 'when' => ['challenges' => ['customers'], 'stage' => ['idea', 'starting']],
            'reason' => 'You said finding customers is one of your biggest challenges, and :company is :stage.'],
        ['process' => 'forecasting-cash-flow-each-month', 'priority' => 'first', 'when' => ['challenges' => ['finances']],
            'reason' => 'You said managing finances is one of your biggest challenges. A monthly cash flow forecast shows a shortfall before it arrives.'],
        ['process' => 'running-the-yearly-compliance-calendar', 'priority' => 'first', 'when' => ['challenges' => ['compliance']],
            'reason' => 'You said registration and compliance is one of your biggest challenges. One calendar of every return and renewal means none is missed.'],

        // ------------------------------------------------------------------ can wait

        ['process' => 'writing-a-one-page-business-plan', 'priority' => 'wait', 'when' => ['stage' => ['idea', 'starting']],
            'reason' => 'You said :company is :stage. A one-page plan is enough to test the idea and to show a bank or a partner.'],
        ['process' => 'reordering-stock-before-it-runs-out', 'priority' => 'wait', 'when' => ['offering' => ['products', 'both']],
            'reason' => 'You sell :offering. Reordering at a set level stops sales being lost to empty shelves.'],
        ['process' => 'receiving-stock-and-checking-deliveries', 'priority' => 'wait', 'when' => ['offering' => ['products', 'both']],
            'reason' => 'You sell :offering. Checking each delivery against the order catches short or damaged stock before you pay for it.'],
        ['process' => 'handling-returns-and-refunds', 'priority' => 'wait', 'when' => ['offering' => ['products', 'both'], 'model' => ['public', 'both']],
            'reason' => 'You sell :offering to the public, who may bring them back. A set way of handling returns keeps refunds fair and recorded.'],
        ['process' => 'handling-petty-cash', 'priority' => 'wait', 'when' => ['industry' => ['retail', 'hospitality']],
            'reason' => ':company is in :industry, where small cash payments are common. A petty cash float with slips keeps them accounted for.'],
        ['process' => 'writing-a-privacy-notice-and-meeting-popia-basics', 'priority' => 'wait', 'when' => ['industry' => ['professional', 'healthcare', 'finance', 'technology']],
            'reason' => ':company is in :industry and keeps personal information about clients. POPIA sets out how it may be collected and kept.'],
        ['process' => 'getting-a-b-bbee-affidavit-or-certificate', 'priority' => 'wait', 'when' => ['industry' => ['mining', 'construction']],
            'reason' => ':company is in :industry. Large customers in :industry often ask suppliers for their B-BBEE status before they buy.'],
        ['process' => 'approving-and-recording-leave', 'priority' => 'wait', 'when' => ['employees' => 1],
            'reason' => ':company employs :employees. Leave approved and recorded the same way for everyone avoids disputes later.'],
        ['process' => 'drawing-the-first-organisation-chart-and-roles', 'priority' => 'wait', 'when' => ['employees' => 5],
            'reason' => ':company employs :employees. Writing down who does what, and who reports to whom, stops work falling between people.'],
        ['process' => 'planning-and-running-a-marketing-campaign', 'priority' => 'wait', 'when' => ['challenges' => ['marketing', 'customers']],
            'reason' => 'You said marketing or finding customers is one of your biggest challenges. A planned campaign is easier to measure than one-off posts.'],
        ['process' => 'running-the-weekly-staff-meeting', 'priority' => 'wait', 'when' => ['challenges' => ['employees'], 'employs' => ['yes']],
            'reason' => 'You said managing employees is one of your biggest challenges. A short weekly meeting tells everyone what matters and brings problems up early.'],
        ['process' => 'reviewing-the-sales-pipeline-each-week', 'priority' => 'wait', 'when' => ['challenges' => ['revenue']],
            'reason' => 'You said growing revenue is one of your biggest challenges. A weekly look at every open deal shows which ones need a push.'],
        ['process' => 'writing-standard-operating-procedures', 'priority' => 'wait', 'when' => ['challenges' => ['operations', 'productivity']],
            'reason' => 'You said running the daily work is one of your biggest challenges. Written procedures let others do a job the way you would.'],

        // ------------------------------------------------------------------ later

        ['process' => 'appointing-a-manager-or-supervisor', 'priority' => 'later', 'when' => ['size' => ['6-20', '21-100', '100+']],
            'reason' => 'You said :company has :size. At that size one person can no longer oversee every job.'],
        ['process' => 'running-the-weekly-staff-meeting', 'priority' => 'later', 'when' => ['employees' => 5],
            'reason' => ':company employs :employees. A short weekly meeting keeps everyone working on the same priorities.'],
        ['process' => 'entering-a-new-market-or-area', 'priority' => 'later', 'when' => ['challenges' => ['expansion'], 'stage' => ['growing', 'established']],
            'reason' => 'You said expanding is one of your biggest challenges, and :company is :stage.'],
    ],

];
