<?php

/**
 * The journey emails (R-78 phase 2). Each one answers a real situation, has one action, and stops the moment the person has done what it asks.
 * Nothing is sent unless JOURNEY_MAIL_ENABLED=true. Wording rules: plain, no promises of income, nothing called free without saying what.
 *
 * `after_hours` counts from the anchor named by the sequence. `transactional` emails help finish something the person started (confirming an
 * address); every other sequence is guidance, can be switched off by the person, and carries a one-click unsubscribe.
 *
 * Progress emails E0 (owner, 2027-01-01): only verify, profile and stalled are on as built, in the words the owner approved. A sequence with
 * `enabled` false waits for its own approval; the admin page can switch it on. In the words, `:business` and `:missing` are filled in for each
 * person (`:Business` at the start of a sentence); `after` comes below the button. `needs_business` says who a version is for, and
 * `records_as` makes two versions of one email count as the same email.
 */
return [
    'enabled' => (bool) env('JOURNEY_MAIL_ENABLED', false),

    // Nobody whose anchor is older than this is chased (the "gone quiet" emails use their own days). Keeps a first run from reaching back years.
    'max_age_days' => (int) env('JOURNEY_MAIL_MAX_AGE_DAYS', 90),
    // At most one journey email to a person in this many hours, whichever sequences are due.
    'min_gap_hours' => (int) env('JOURNEY_MAIL_MIN_GAP_HOURS', 48),
    // And never more than this many in any seven days. The Privacy Policy says two: change both together.
    'max_per_week' => 2,
    // At most this many emails in one run, so a slow host is never flooded.
    'per_run' => (int) env('JOURNEY_MAIL_PER_RUN', 60),
    'max_attempts' => 3,
    'retry_after_hours' => 6,

    'sequences' => [
        'verify' => [
            'label' => 'Confirm your email address',
            'transactional' => true,
            'steps' => [
                'verify_24h' => ['after_hours' => 24, 'subject' => 'Please confirm your email address',
                    'lines' => ['Your InfoDot account is almost ready. We only need to know that this email address is yours.', 'Press the button and sign in. Then choose “Send the link again”, and open the link we email you. If it does not arrive in a few minutes, look in your spam folder.'],
                    'action' => 'Confirm my email',
                    'after' => ['Did you not create this account? Then you can ignore this email.']],
                'verify_72h' => ['after_hours' => 72, 'subject' => 'Your InfoDot account still needs confirming',
                    'lines' => ['This is our last reminder. Your account stays closed until you confirm your email address.', 'Press the button, sign in and choose “Send the link again”. If the link does not work, write to support@infodot.co.za and we will help you.'],
                    'action' => 'Confirm my email'],
            ],
        ],
        'profile' => [
            'label' => 'Business profile',
            'transactional' => false,
            'steps' => [
                'profile_24h' => ['after_hours' => 24, 'needs_business' => true, 'subject' => 'What :business’s page still needs',
                    'lines' => [':Business is on InfoDot, and its page is not finished. Still to add: :missing.', 'Customers use the page to see what you do and how to reach you. InfoDot uses it to suggest work that fits your kind of business, so the suggestions get better once it is filled in.', 'You can change anything later.'],
                    'action' => 'Finish the page'],
                'profile_24h_new' => ['after_hours' => 24, 'needs_business' => false, 'records_as' => 'profile_24h', 'subject' => 'Add your business to InfoDot',
                    'lines' => ['Your account is open, and the next step is to add your business. A name and one sentence about what you do is enough to start.', 'Still only an idea? Add it anyway. InfoDot has steps for testing an idea before you spend money on it.'],
                    'action' => 'Add my business'],
                'profile_120h' => ['after_hours' => 120, 'needs_business' => true, 'subject' => 'Is something stopping you?',
                    'lines' => ['Your business page is still waiting to be finished. If you got stuck, or were not sure what to write, tell us at support@infodot.co.za. A person will answer.', 'If you are ready, it is where you left it.'],
                    'action' => 'Carry on'],
                'profile_120h_new' => ['after_hours' => 120, 'needs_business' => false, 'records_as' => 'profile_120h', 'subject' => 'Is something stopping you?',
                    'lines' => ['Your business is still waiting to be added. If you got stuck, or were not sure what to write, tell us at support@infodot.co.za. A person will answer.', 'If you are ready, it is where you left it.'],
                    'action' => 'Carry on'],
            ],
        ],
        'platforms' => [
            'label' => 'First platforms',
            'enabled' => false,
            'transactional' => false,
            'steps' => [
                'platforms_72h' => ['after_hours' => 72, 'subject' => 'Which tools could help your business first?', 'heading' => 'InfoDot is the start; the platforms are the tools',
                    'lines' => ['The Dot platforms each handle one part of running a business, such as tasks, documents, forms or finances. You do not need all of them.', 'We suggest the few that fit what you told us. You can switch one off again at any time.'],
                    'action' => 'See the suggestions'],
                'platforms_240h' => ['after_hours' => 240, 'subject' => 'Pick one tool and start small', 'heading' => 'One platform is enough to begin',
                    'lines' => ['Choose the single task that costs you the most time and switch on the platform for it. Add others later if you need them.'],
                    'action' => 'Choose a platform'],
            ],
        ],
        'team' => [
            'label' => 'Invite your colleagues',
            'enabled' => false,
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
            'steps' => [],  // one email per next step, built from the first line of the person's own list of work
            'copy' => ['subject' => 'The next step for :business',
                'lines' => ['This is first on your list for :business:'],
                'more' => ['You do not have to finish it in one go. InfoDot keeps your place.', 'Not the right step? Open your list and move it to later, or say it is not for you.'],
                'action' => 'Open my list'],
            'after_idle_days' => 7,
        ],
        'education' => [
            'label' => 'Business knowledge',
            'enabled' => false,
            'transactional' => false,
            'steps' => [],  // one email per knowledge category, chosen from what the person said they need
            'after_days' => 10,
        ],
        'inactive' => [
            'label' => 'Gone quiet',
            'enabled' => false,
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
