<?php

namespace Tests\Feature\Processes;

/**
 * Business journey, Phase B, batch B4: the last six Start templates (first customers and first suppliers), held to the batch B1 checks.
 */
class ProcessTemplateBatchFiveTest extends ProcessTemplateBatchTwoTest
{
    protected const BATCH = 'templates_batch5_';

    /** Catalogue numbers 31 to 36. */
    protected const SLUGS = [
        'answering-a-customer-enquiry',
        'writing-and-sending-a-quote',
        'taking-on-a-new-customer',
        'finding-your-first-customers',
        'setting-up-a-website-and-online-presence',
        'opening-an-account-with-a-supplier',
    ];
}
