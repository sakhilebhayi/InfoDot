<?php

namespace Tests\Feature\Processes;

/**
 * Business journey, Phase B, batch B2: nine Start templates for registering and setting up, held to the same checks as batch B1.
 */
class ProcessTemplateBatchThreeTest extends ProcessTemplateBatchTwoTest
{
    protected const BATCH = 'templates_batch3_';

    /** Catalogue numbers 12 to 20 (number 11, registering the business, was in the first batch). */
    protected const SLUGS = [
        'opening-the-business-bank-account',
        'registering-for-income-tax-and-provisional-tax',
        'deciding-whether-to-register-for-vat',
        'getting-a-trading-licence-and-zoning-approval',
        'setting-up-business-records-and-a-filing-system',
        'setting-up-bookkeeping-from-day-one',
        'choosing-business-software-and-accounts',
        'getting-business-insurance',
        'finding-and-leasing-premises',
    ];
}
