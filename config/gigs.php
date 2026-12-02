<?php

/*
| R-76 P1: the gig board. Verified businesses post small, paid, clearly scoped tasks; earners aged 18 or over apply, deliver and are paid.
| Money is held by Dot.Finance (the only Paystack owner) from the moment the business pays until the work is accepted, the auto-payout window
| passes, or a moderator decides a dispute. Owner decisions of 2026-12-01: a 10% fee paid by the business on top of the price (the earner gets
| the whole posted price and never pays anything), 18+ by declaration, payout 7 days after delivery when the business does not answer.
| The board itself is opened and closed by the `gigs` feature (R-61); payments additionally need GIGS_PAYMENTS_ENABLED and the Finance secret.
*/
return [
    'fee_percent' => (int) env('GIGS_FEE_PERCENT', 10),
    'currency' => 'ZAR',
    'min_price_cents' => (int) env('GIGS_MIN_PRICE_CENTS', 5000),        // R50
    'max_price_cents' => (int) env('GIGS_MAX_PRICE_CENTS', 2000000),     // R20 000
    'minimum_age' => 18,
    'auto_release_days' => (int) env('GIGS_AUTO_RELEASE_DAYS', 7),
    'max_change_requests' => 2,
    'payment_window_hours' => 48,          // a chosen earner waits this long for the business to pay, then either side may step away
    'max_open_per_business' => 20,
    'max_applications_per_day' => 20,      // per earner, across the board
    'terms_version' => 'v1',

    'categories' => [
        'design' => 'Design: logos, flyers, posters',
        'social' => 'Social media posts',
        'writing' => 'Writing and editing',
        'translation' => 'Translation and transcription',
        'data' => 'Data capture and admin',
        'research' => 'Research',
        'other' => 'Something else',
    ],

    'payments' => [
        'enabled' => (bool) env('GIGS_PAYMENTS_ENABLED', false),
        'url' => env('GIGS_FINANCE_URL', env('LICENCE_FINANCE_URL')),
        'secret' => env('GIG_ESCROW_SECRET'),
        'signature_window' => 300,
        'timeout' => 8,
    ],
];
