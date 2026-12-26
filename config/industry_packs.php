<?php

/*
|--------------------------------------------------------------------------
| Industry packs
|--------------------------------------------------------------------------
|
| Business Operating System, release R8: what a kind of business adds to the general departments. A pack renames and adds; it never brings a
| department of its own, so links, goals and measures stay the same for every business.
|
| The key is the industry on the business profile (config/industries.php). A business in no pack sees the general departments only.
|
|   names       department => what businesses of this kind usually call it. Shown as a suggestion; nothing is renamed for anyone
|   processes   library process => the department it belongs to. Offered only to businesses of this kind
|
| A process here is never also in config/departments.php.
|
*/

return [
    'retail' => [
        'names' => ['operations' => 'Shop floor', 'procurement' => 'Buying and stock'],
        'processes' => [
            'choosing-the-range-and-buying-for-the-season' => 'procurement',
            'planning-prices-promotions-and-markdowns' => 'sales',
            'preventing-stock-loss-in-a-shop' => 'operations',
            'cashing-up-the-till-at-the-end-of-a-shift' => 'finance',
        ],
    ],
    'hospitality' => [
        'names' => ['operations' => 'Kitchen and service', 'procurement' => 'Food buying and stock', 'legal' => 'Food safety and licences'],
        'processes' => [
            'doing-the-daily-food-safety-checks' => 'operations',
            'costing-recipes-and-pricing-the-menu' => 'finance',
            'training-food-handlers-and-keeping-the-records' => 'people',
            'closing-a-restaurant-shift-with-cash-cards-and-tips' => 'finance',
        ],
    ],
    'construction' => [
        'names' => ['operations' => 'Building sites', 'procurement' => 'Materials and subcontractors', 'legal' => 'Site safety and compliance'],
        'processes' => [
            'pricing-a-building-job-from-the-drawings' => 'sales',
            'opening-a-building-site-with-its-safety-file' => 'legal',
            'keeping-a-daily-site-diary' => 'operations',
            'handling-changes-and-claiming-progress-payments' => 'finance',
        ],
    ],
];
