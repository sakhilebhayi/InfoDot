<?php

/**
 * The business journey (R-78 phase 1). Each stage is judged from facts that exist in the database; nothing is ticked because a page was opened.
 * A stage with no measurable fact yet is shown as "not tracked yet" and never as done.
 */
return [
    'stages' => [
        'account' => ['label' => 'Account', 'milestone' => 'Your account is ready.'],
        'profile' => ['label' => 'Business profile', 'milestone' => 'Your business has a home on InfoDot.'],
        'discovery' => ['label' => 'Discovery', 'milestone' => 'InfoDot knows where you are, so the advice can fit.'],
        'planning' => ['label' => 'Planning', 'milestone' => 'Your business has a clear direction.'],
        'tools' => ['label' => 'Business tools', 'milestone' => 'Your business tools are ready.'],
        'operations' => ['label' => 'Operations', 'milestone' => 'You are running the business with a connected tool.'],
        'customers' => ['label' => 'Customers', 'milestone' => 'Customers can find you and write to you.'],
        'revenue' => ['label' => 'Revenue', 'milestone' => 'Your sales are visible.'],
        'growth' => ['label' => 'Growth', 'milestone' => 'You can see where the business has room to grow.'],
    ],

    // Platforms whose use shows the planning stage is under way.
    'planning_platforms' => ['docs', 'sheet', 'projects'],

    // Planning is for businesses that are not yet running. A business already operating is not asked to start from the basics.
    'planning_stages' => ['idea', 'starting', null],

    'offerings' => [
        'products' => 'Products',
        'services' => 'Services',
        'both' => 'Both products and services',
        'undecided' => 'Not yet decided',
    ],

    // Business journey, Phase D: who the business sells to, asked when a recommendation depends on it.
    'business_models' => [
        'businesses' => 'Other businesses',
        'public' => 'The public',
        'both' => 'Both businesses and the public',
    ],

    'challenges' => [
        'idea' => 'Finding a profitable business idea',
        'start' => 'Understanding how to start',
        'compliance' => 'Business registration and compliance',
        'customers' => 'Finding customers',
        'marketing' => 'Marketing and sales',
        'finances' => 'Managing finances',
        'employees' => 'Managing employees',
        'operations' => 'Managing daily operations',
        'productivity' => 'Improving productivity',
        'revenue' => 'Growing revenue',
        'expansion' => 'Expanding my business',
    ],
    'max_challenges' => 5,

    // The 14 knowledge categories of the journey. Each is an InfoDot topic (created by migration, managed by moderators like any topic). `stages` are the
    // business stages (config/onboarding.php) it suits; `challenges` the discovery answers it answers.
    'knowledge' => [
        'finding-a-business-idea' => ['name' => 'Finding a business idea', 'about' => 'Spotting needs people will pay for.', 'stages' => ['idea'], 'challenges' => ['idea']],
        'validating-a-business-opportunity' => ['name' => 'Validating a business opportunity', 'about' => 'Testing an idea before spending money on it.', 'stages' => ['idea', 'starting'], 'challenges' => ['idea']],
        'getting-a-business-started' => ['name' => 'Getting a business started', 'about' => 'The practical first steps.', 'stages' => ['idea', 'starting'], 'challenges' => ['start']],
        'registering-and-complying' => ['name' => 'Registering and complying', 'about' => 'Registration, tax and other requirements to check.', 'stages' => ['starting'], 'challenges' => ['compliance']],
        'understanding-customers' => ['name' => 'Understanding customers', 'about' => 'Who they are, what they need and how they buy.', 'stages' => ['idea', 'starting', 'running'], 'challenges' => ['customers']],
        'creating-a-business-plan' => ['name' => 'Creating a business plan', 'about' => 'Turning knowledge into a plan you can follow.', 'stages' => ['idea', 'starting'], 'challenges' => ['start']],
        'pricing-products-and-services' => ['name' => 'Pricing products and services', 'about' => 'Setting prices that cover costs and make sense to buyers.', 'stages' => ['starting', 'running'], 'challenges' => ['revenue']],
        'marketing-and-sales' => ['name' => 'Marketing and sales', 'about' => 'Finding customers and turning interest into orders.', 'stages' => ['starting', 'running', 'growing'], 'challenges' => ['marketing', 'customers']],
        'financial-management' => ['name' => 'Financial management', 'about' => 'Cash flow, expenses and knowing where you stand.', 'stages' => ['running', 'growing', 'established'], 'challenges' => ['finances']],
        'operations-and-productivity' => ['name' => 'Operations and productivity', 'about' => 'Running the day-to-day with less friction.', 'stages' => ['running', 'growing', 'established'], 'challenges' => ['operations', 'productivity']],
        'hiring-and-managing-people' => ['name' => 'Hiring and managing people', 'about' => 'Taking people on and keeping them working well.', 'stages' => ['growing', 'established'], 'challenges' => ['employees']],
        'customer-retention' => ['name' => 'Customer retention', 'about' => 'Keeping the customers you have.', 'stages' => ['running', 'growing', 'established'], 'challenges' => ['customers', 'revenue']],
        'revenue-generation' => ['name' => 'Revenue generation', 'about' => 'Ways a business can earn more, honestly.', 'stages' => ['running', 'growing'], 'challenges' => ['revenue']],
        'business-expansion' => ['name' => 'Business expansion', 'about' => 'Growing into new products, places or markets.', 'stages' => ['growing', 'established'], 'challenges' => ['expansion']],
    ],
];
