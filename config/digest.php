<?php

// The Business Growth Digest (owner brief 2026-12-15, docs/programme/growth-digest/PHASE1_AUDIT.md). Four editions a week, each with its
// own theme. Send times are in the display timezone (app.display_timezone) and are only defaults for a new edition: the editor sets each
// edition's own time.
return [
    'themes' => [
        'week_ahead' => ['name' => 'The Business Week Ahead', 'day' => 'Monday', 'iso_day' => 1, 'time' => '07:00', 'about' => 'Prepare, plan and move forward.'],
        'knowledge' => ['name' => 'Business Knowledge and Solutions', 'day' => 'Wednesday', 'iso_day' => 3, 'time' => '07:00', 'about' => 'One business problem, and a practical way forward.'],
        'whats_new' => ['name' => "What's Happening at InfoDot", 'day' => 'Friday', 'iso_day' => 5, 'time' => '12:00', 'about' => 'What is new and working across InfoDot and the Dot platforms.'],
        'growth' => ['name' => 'Business Growth and Opportunity', 'day' => 'Sunday', 'iso_day' => 7, 'time' => '17:00', 'about' => 'Think ahead and find the next opportunity.'],
    ],

    // Owner decision 2026-12-15: the digest has its own sender, apart from account and security email.
    'from' => [
        'address' => env('DIGEST_FROM_ADDRESS', 'digest@infodot.co.za'),
        'name' => env('DIGEST_FROM_NAME', 'InfoDot Business Growth Digest'),
    ],
];
