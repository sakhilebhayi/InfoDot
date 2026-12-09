<?php

namespace Tests\Feature\Processes;

/**
 * Business journey, Phase B, batch B3: the last seven Start templates (rules, policies and money basics), held to the batch B1 checks.
 */
class ProcessTemplateBatchFourTest extends ProcessTemplateBatchTwoTest
{
    protected const BATCH = 'templates_batch4_';

    /** Catalogue numbers 23 to 27, 29 and 30 (21, 22 and 28 were in the first batch). */
    protected const SLUGS = [
        'tracking-expenses-and-receipts',
        'writing-customer-terms-and-conditions',
        'writing-a-privacy-notice-and-meeting-popia-basics',
        'writing-the-first-company-policies',
        'drawing-the-first-organisation-chart-and-roles',
        'getting-a-b-bbee-affidavit-or-certificate',
        'registering-on-the-central-supplier-database',
    ];
}
