<?php

return [
    /*
    | "How InfoDot works", point 4 (owner, 2026-12-12): the businesses named first, by their page's id (uuid). Each is shown only to people
    | its own profile setting lets see it: a members-only profile is shown to signed-in visitors and never to the public.
    */
    'network_featured' => [
        '67bf1313-cc77-4c06-b9b9-09ec77bba4aa', // Pure Systems Group
        '2ea5e3fd-f31d-4cc7-abb3-affe1b6679e3', // Inkonia Tattooz
    ],

    // The rest are the listed businesses whose profiles are closest to complete, at least this share of the profile filled in.
    'network_min_complete' => 0.75,
    'network_limit' => 6,

    /*
    | The next step page (owner brief 2026-12-27): the situations a visitor chooses from in the hero, in order. Each opens one published
    | process (`process`, a template slug), has its own headline and
    | description (the owner's own words, 2026-12-27: do not reword them without asking) and may carry a stage (config/onboarding.php)
    | into sign-up, where it is filled in on the company form for the person to check. A situation whose process is not published is left out.
    */
    'next_steps' => [
        'starting' => [
            'says' => 'Starting a business',
            'headline' => 'What if your business idea could become your next source of income?',
            'description' => 'Explore what it takes to start, assess your idea, understand the costs and follow a practical path from concept to your first customer.',
            'process' => 'testing-a-business-idea', 'stage' => 'idea',
        ],
        'operations' => [
            'says' => 'Business operations',
            'headline' => 'Is your business running the way it should?',
            'description' => 'From managing customers and finances to handling daily operations, discover the processes, systems and tools that keep your business working.',
            'process' => 'writing-standard-operating-procedures', 'stage' => 'running',
        ],
        'growth' => [
            'says' => 'Business growth',
            'headline' => 'What will it take to get your business to the next level?',
            'description' => 'Discover ways to attract more customers, increase sales, explore new opportunities and turn your business ambitions into measurable progress.',
            'process' => 'planning-and-running-a-marketing-campaign', 'stage' => 'growing',
        ],
        // People at any stage look for answers or contracts, so these two carry no stage.
        'knowledge' => [
            'says' => 'Business knowledge',
            'headline' => "Making business decisions shouldn't feel like guesswork.",
            'description' => 'Get access to researched answers, practical solutions and credible sources to help you make better-informed business decisions.',
            'process' => 'setting-prices-that-cover-your-costs', 'stage' => null,
        ],
        'team' => [
            'says' => 'Building a team',
            'headline' => "You can't build a bigger business with just your own hands.",
            'description' => 'Find out how to identify the skills you need, define responsibilities and build a team that can help your business do more using the tools and connected business systems available on InfoDot.',
            'process' => 'drawing-the-first-organisation-chart-and-roles', 'stage' => 'running',
        ],
        'opportunities' => [
            'says' => 'Business opportunities',
            'headline' => 'Is your business ready for bigger opportunities?',
            'description' => 'Build a business that is ready to compete. Get your documentation, registrations, compliance and business tools in order so you can pursue contracts, partnerships and new markets with confidence.',
            'process' => 'bidding-for-a-government-tender', 'stage' => null,
        ],
    ],
];
