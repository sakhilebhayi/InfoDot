<?php

/**
 * The journey emails (R-78 phase 2). Each one answers a real situation, has one action, and stops the moment the person has done what it asks.
 * Nothing is sent unless JOURNEY_MAIL_ENABLED=true. Wording rules: plain, no promises of income, nothing called free without saying what.
 *
 * `after_hours` counts from the anchor named by the sequence. `transactional` emails help finish something the person started (confirming an
 * address); every other sequence is guidance, can be switched off by the person, and carries a one-click unsubscribe.
 */
return [
    'enabled' => (bool) env('JOURNEY_MAIL_ENABLED', false),

    // Nobody whose anchor is older than this is chased (the "gone quiet" emails use their own days). Keeps a first run from reaching back years.
    'max_age_days' => (int) env('JOURNEY_MAIL_MAX_AGE_DAYS', 30),
    // At most one journey email to a person in this many hours, whichever sequences are due.
    'min_gap_hours' => (int) env('JOURNEY_MAIL_MIN_GAP_HOURS', 72),
    // At most this many emails in one run, so a slow host is never flooded.
    'per_run' => (int) env('JOURNEY_MAIL_PER_RUN', 60),
    'max_attempts' => 3,
    'retry_after_hours' => 6,

    'sequences' => [
        'verify' => [
            'label' => 'Confirm your email address',
            'transactional' => true,
            'steps' => [
                'verify_24h' => ['after_hours' => 24, 'subject' => 'Please confirm your email address', 'heading' => 'One step left to open your account',
                    'lines' => ['Your InfoDot account is waiting for you to confirm your email address. It keeps your account safe and lets us reach you about your business.', 'Sign in and choose "Resend verification email" if you cannot find the first message. Check your spam folder too.'],
                    'action' => 'Confirm my email'],
                'verify_72h' => ['after_hours' => 72, 'subject' => 'Your InfoDot account still needs confirming', 'heading' => 'We will keep your place for now',
                    'lines' => ['This is our last reminder about confirming your email address. Until you do, you cannot use the rest of InfoDot.', 'If the link does not work, or you did not create this account, write to support@infodot.co.za and we will help.'],
                    'action' => 'Confirm my email'],
            ],
        ],
        'profile' => [
            'label' => 'Business profile',
            'transactional' => false,
            'steps' => [
                'profile_24h' => ['after_hours' => 24, 'subject' => 'Your business deserves a place to grow', 'heading' => 'Give your business a home on InfoDot',
                    'lines' => ['A business profile is how customers, partners and InfoDot know who you are. A name and a sentence about what you do is enough to start.'],
                    'action' => 'Continue setting up'],
                'profile_120h' => ['after_hours' => 120, 'subject' => 'Finish your business profile', 'heading' => 'You are close to a complete profile',
                    'lines' => ['A complete profile shows customers who you are and helps InfoDot suggest knowledge and tools that fit. It takes a few minutes and you can change anything later.'],
                    'action' => 'Finish my profile'],
            ],
        ],
        'platforms' => [
            'label' => 'First platforms',
            'transactional' => false,
            'steps' => [
                'platforms_72h' => ['after_hours' => 72, 'subject' => 'Which tools could help your business first?', 'heading' => 'InfoDot is the start; the platforms are the tools',
                    'lines' => ['The Dot platforms each handle one part of running a business, such as tasks, documents, forms or finances. You do not need all of them.', 'We suggest the few that fit what you told us. Switching one on costs nothing today and can be switched off again.'],
                    'action' => 'See the suggestions'],
                'platforms_240h' => ['after_hours' => 240, 'subject' => 'Pick one tool and start small', 'heading' => 'One platform is enough to begin',
                    'lines' => ['Choose the single task that costs you the most time and switch on the platform for it. Add others later if you need them.'],
                    'action' => 'Choose a platform'],
            ],
        ],
        'team' => [
            'label' => 'Invite your colleagues',
            'transactional' => false,
            'steps' => [
                'team_168h' => ['after_hours' => 168, 'subject' => 'Build your business together', 'heading' => 'You do not have to do everything alone',
                    'lines' => ['Invite a colleague or partner and give them the access they need. You choose their role, you see who has been invited, and you can withdraw an invitation at any time.', 'Only invite people you want to work with. There is no need to invite anyone today.'],
                    'action' => 'Invite someone'],
            ],
        ],
        'stalled' => [
            'label' => 'Journey stalled',
            'transactional' => false,
            'steps' => [],  // one email per stage, built from the person's actual next step
            'after_idle_days' => 7,
        ],
        'education' => [
            'label' => 'Business knowledge',
            'transactional' => false,
            'steps' => [],  // one email per knowledge category, chosen from what the person said they need
            'after_days' => 10,
        ],
        'inactive' => [
            'label' => 'Gone quiet',
            'transactional' => false,
            'steps' => [
                'inactive_30d' => ['after_days' => 30, 'subject' => 'Welcome back to InfoDot whenever you are ready', 'heading' => 'Your business is where you left it',
                    'lines' => ['It has been a while. Your company, its people and everything you set up are still here.', 'If something stopped you, tell us at support@infodot.co.za and we will help.'],
                    'action' => 'Pick up where I left off'],
                'inactive_90d' => ['after_days' => 90, 'subject' => 'Is there anything we can help with?', 'heading' => 'We have not seen you for a while',
                    'lines' => ['If InfoDot did not fit what you needed, we would like to know why. Reply to support@infodot.co.za with a line or two.', 'If you would rather not hear from us about this, you can stop these emails with the link below.'],
                    'action' => 'Open InfoDot'],
            ],
        ],
    ],
];
