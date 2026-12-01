<?php

/*
| R-76 P4: Sell what you know and Become a Dot partner. Owner decisions of 2026-12-01: partners earn 20% of a referred business's paid InfoDot
| licence payments for 12 months from its first paid payment, after the 30-day referral hold. Commission is never paid on sign-ups or on other
| partners (no recruitment commission, rule 2 of the brief). Partners are 18 or over and never pay to take part.
*/
return [
    'sell' => [
        // The level at which a person may charge for a seminar, once paid seminars are open: work that someone else accepted or verified.
        'min_accepted_answers' => (int) env('EARN_SELL_MIN_ACCEPTED', 3),
        'min_verified_solutions' => (int) env('EARN_SELL_MIN_VERIFIED', 1),
    ],

    'partners' => [
        'commission_percent' => (int) env('PARTNER_COMMISSION_PERCENT', 20),
        'months' => (int) env('PARTNER_COMMISSION_MONTHS', 12),
        'hold_days' => (int) env('PARTNER_HOLD_DAYS', 30),
        'link_days' => 30,                   // a partner link counts for a business created within this many days of the visit
        'claim_days' => 30,                  // a business owner may name their partner within this many days of creating the business
        'min_payout_cents' => (int) env('PARTNER_MIN_PAYOUT_CENTS', 10000),
        'terms_version' => 'v1',
        'cookie' => 'dot_partner',
    ],
];
