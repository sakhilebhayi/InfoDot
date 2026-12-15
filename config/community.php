<?php

// Market brief, owner 2026-12-15: invite businesses to answer questions in their own field. A business's category (its industry) is
// matched to the question topics its people are most likely to know from experience. Every business also sees the general topics.
return [
    'field_topics' => [
        'finance-and-accounting' => ['money-and-cash-flow', 'financial-management', 'pricing', 'registering-and-complying'],
        'legal-services' => ['legal-and-compliance', 'registering-and-complying'],
        'technology-and-software' => ['technology-and-tools', 'operations-and-productivity'],
        'professional-services' => ['running-the-business', 'planning-and-strategy', 'customers-and-sales'],
        'consulting' => ['planning-and-strategy', 'running-the-business', 'starting-a-business'],
        'marketing-and-communications' => ['customers-and-sales', 'marketing-and-sales', 'revenue-generation', 'understanding-customers'],
        'retail-and-wholesale' => ['customers-and-sales', 'pricing', 'money-and-cash-flow'],
        'education-and-training' => ['people-and-teams', 'hiring-and-managing-people'],
        'hospitality-and-tourism' => ['customers-and-sales', 'people-and-teams'],
        'construction-and-engineering' => ['legal-and-compliance', 'people-and-teams', 'pricing'],
        'manufacturing' => ['operations-and-productivity', 'pricing', 'people-and-teams'],
        'transport-and-logistics' => ['operations-and-productivity', 'legal-and-compliance'],
        'agriculture-and-farming' => ['running-the-business', 'money-and-cash-flow'],
        'healthcare' => ['legal-and-compliance', 'people-and-teams'],
        'property-and-real-estate' => ['legal-and-compliance', 'money-and-cash-flow'],
        'security' => ['people-and-teams', 'legal-and-compliance'],
        'maintenance-and-technical-services' => ['customers-and-sales', 'pricing'],
        'mining-and-natural-resources' => ['legal-and-compliance', 'people-and-teams'],
    ],

    // Compliance topics: their library questions are mostly about one industry's rules, so they are offered only to a business whose
    // own industry lists them (legal services, for example), never through the general topics.
    'specialist_topics' => ['legal-and-compliance', 'registering-and-complying'],

    // Topics any business can speak to from its own experience.
    'every_business' => ['starting-a-business', 'running-the-business'],
];
