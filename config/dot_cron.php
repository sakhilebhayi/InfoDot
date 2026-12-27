<?php

// Owner order 2026-11-27: until the whole Dot ecosystem is built, the shared host runs only scheduled work that
// sends email and notifications (plus queue workers that deliver queued mail and the heartbeats the watchdogs
// read). Everything else, nightly backups included, is paused. Restart: DOT_CRON_ESSENTIAL_ONLY=false, then
// `php artisan config:cache`. See App\Support\EssentialCron and `php artisan dot:cron-status`.
return [
    'essential_only' => (bool) env('DOT_CRON_ESSENTIAL_ONLY', true),

    // Kept on every platform: queue workers deliver queued email and notifications; heartbeats keep the
    // scheduler watchdogs quiet.
    'always' => [
        'queue:work',
        'heartbeat',
    ],

    // This platform's scheduled jobs that send email or notifications (matched against the command or name).
    'essential' => [
        'notices:digest',
        'points:deliver-digests',
        'points:deliver-expiry-warnings',
        'booking:remind',
        'seminars:remind',
        'licence:remind',
        'ops:alert',
        'ops:check',
        'business:enquiry-follow-ups',
        // Knowledge to execution, Phase 1: a notice to a process owner when a review is due.
        'business:process-reviews',
        'business:verifications',
        'support:retry-mail',
        'journey:mail',
        // R-81, owner decision 2: delivery of people and company changes to the platforms. Access that was withdrawn must reach them.
        'connect:flush-events',
        // Changes to what a business may use, told to the platform concerned (R-50). Left out by omission on 2026-11-27, so they waited unsent.
        'platforms:flush-outbox',
        // Personal details of people a business added by hand are removed after the time the page promises, so this may not be paused.
        'enquiries:clear-old-leads',
        // Knowledge to execution Phase 3, owner order 2026-12-08: process steps reach their Dot platform, and a finished task closes its step.
        'processes:sync-work',
        // Market brief, owner 2026-12-15: the Monday email of last week's numbers.
        'growth:weekly-numbers',
    ],
];
