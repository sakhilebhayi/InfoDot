<?php

namespace Tests\Feature\Processes;

/**
 * Business journey, Phase B, batch B11: eleven Grow templates (growth, funding and the future), held to the batch B1 checks.
 * The files are templates_batch_12_*: a name starting templates_batch1 would also be read by the first batch's loaders.
 */
class ProcessTemplateBatchTwelveTest extends ProcessTemplateBatchTwoTest
{
    protected const BATCH = 'templates_batch_12_';

    protected const STAGE = 'grow';

    /** Catalogue numbers 102 to 112. */
    protected const SLUGS = [
        'launching-a-new-product-or-service',
        'entering-a-new-market-or-area',
        'bidding-for-a-government-tender',
        'opening-a-second-location',
        'getting-ready-for-investors-or-a-loan',
        'applying-for-a-government-grant-or-incentive',
        'exporting-for-the-first-time',
        'forming-a-partnership-or-joint-venture',
        'planning-succession-for-key-people',
        'selling-or-buying-a-business',
        'closing-a-business-properly',
    ];
}
