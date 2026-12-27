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
    | process (`process`, a template slug), one public question (`question`, its library key), has its own headline and
    | answer (owner, 2026-12-27: the titles come from the everyday realities of starting and running a business) and may carry a stage (config/onboarding.php)
    | into sign-up, where it is filled in on the company form for the person to check. A situation whose process is not published is left out.
    */
    'next_steps' => [
        'begin' => [
            'says' => "I have an idea I haven't started",
            'headline' => 'How long has it been just an idea?',
            'answer' => 'Get it onto one page, then test it before you spend money on it.',
            'process' => 'testing-a-business-idea', 'question' => 'how-to-know-if-a-business-idea-is-viable', 'stage' => 'idea',
        ],
        'systems' => [
            'says' => 'I have no proper systems',
            'headline' => 'Still running your business without systems?',
            'answer' => 'Use systems from InfoDot, to build yours by department or trade skill.',
            'process' => 'setting-up-departments-as-the-business-grows', 'question' => 'how-to-build-systems-that-work-without-me', 'stage' => 'running',
        ],
        'next' => [
            'says' => "I can't tell what matters most",
            'headline' => 'Everything feels urgent. What matters most?',
            'answer' => 'Choose three to five goals for the year, and work on those first.',
            'process' => 'setting-yearly-goals-and-reviewing-them-monthly', 'question' => 'how-to-plan-my-week-as-a-business-owner', 'stage' => 'running',
        ],
        // Somebody at any stage looks for guidance, so this one carries none.
        'guidance' => [
            'says' => 'Everyone tells me something different',
            'headline' => 'Everyone has advice. Whose can you trust?',
            'answer' => 'Read researched answers that name their sources, and check them yourself.',
            'process' => 'setting-prices-that-cover-your-costs', 'question' => 'how-do-i-know-if-my-prices-are-too-low', 'stage' => null,
        ],
        'alone' => [
            'says' => "I'm doing every job myself",
            'headline' => 'How many jobs are you doing by yourself?',
            'answer' => 'Put a name to every job, then hand them over one at a time.',
            'process' => 'drawing-the-first-organisation-chart-and-roles', 'question' => 'how-to-stop-doing-everything-myself-and-delegate', 'stage' => 'running',
        ],
        'ambition' => [
            'says' => 'I want to grow but lack the means',
            'headline' => 'Big plans, but how do you get there?',
            'answer' => 'Find out what funders look for, and get it ready step by step.',
            'process' => 'getting-ready-for-investors-or-a-loan', 'question' => 'how-to-fund-business-growth', 'stage' => 'growing',
        ],
    ],
];
