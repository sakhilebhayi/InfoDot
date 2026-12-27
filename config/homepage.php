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
    | process (`process`, a template slug), one public question (`question`, its library key) and carries its stage (config/onboarding.php)
    | into sign-up, where it is filled in on the company form for the person to check. A situation whose process is not published is left out.
    */
    'next_steps' => [
        'idea' => ['says' => 'I have a business idea', 'process' => 'testing-a-business-idea', 'question' => 'how-to-know-if-a-business-idea-is-viable', 'stage' => 'idea'],
        'skill' => ['says' => 'I have a skill to sell', 'process' => 'defining-what-you-sell-and-to-whom', 'question' => 'how-to-turn-a-skill-or-hobby-into-a-business', 'stage' => 'idea'],
        'starting' => ['says' => "I'm starting a business", 'process' => 'registering-the-business', 'question' => 'how-to-register-a-company-in-south-africa', 'stage' => 'starting'],
        'solo' => ['says' => 'I work for myself', 'process' => 'setting-prices-that-cover-your-costs', 'question' => 'how-do-i-know-if-my-prices-are-too-low', 'stage' => 'running'],
        'running' => ['says' => 'I run a small business', 'process' => 'invoicing-and-following-up', 'question' => 'how-to-ask-customers-for-a-deposit', 'stage' => 'running'],
        'established' => ['says' => 'We want to run better', 'process' => 'writing-standard-operating-procedures', 'question' => 'how-to-build-systems-that-work-without-me', 'stage' => 'established'],
    ],
];
