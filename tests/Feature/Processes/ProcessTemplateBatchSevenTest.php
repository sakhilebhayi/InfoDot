<?php

namespace Tests\Feature\Processes;

/**
 * Business journey, Phase B, batch B6: nine Manage templates (customers and sales), held to the batch B1 checks.
 */
class ProcessTemplateBatchSevenTest extends ProcessTemplateBatchTwoTest
{
    protected const BATCH = 'templates_batch7_';

    protected const STAGE = 'manage';

    /** Catalogue numbers 50 to 58 (49, handling a customer complaint, was in the first batch). */
    protected const SLUGS = [
        'taking-and-fulfilling-a-customer-order',
        'handling-returns-and-refunds',
        'delivering-a-service-job-from-booking-to-sign-off',
        'reviewing-the-sales-pipeline-each-week',
        'planning-and-running-a-marketing-campaign',
        'posting-on-social-media-every-week',
        'collecting-and-acting-on-customer-feedback',
        'keeping-customer-records-up-to-date',
        'running-a-customer-contract-and-its-renewal',
    ];
}
