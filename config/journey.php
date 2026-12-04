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
        'operations' => ['label' => 'Operations', 'milestone' => 'Your business is becoming more connected.'],
        'customers' => ['label' => 'Customers', 'milestone' => 'Customers have started to reach you.'],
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
];
