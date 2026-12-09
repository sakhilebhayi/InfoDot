<?php

namespace Tests\Feature\Processes;

/**
 * Business journey, Phase B, batch B9: nine Manage templates (records, safety, risk and compliance), held to the batch B1
 * checks. The files are templates_batch_10_*: a name starting templates_batch1 would also be read by the first batch's loaders.
 */
class ProcessTemplateBatchTenTest extends ProcessTemplateBatchTwoTest
{
    protected const BATCH = 'templates_batch_10_';

    protected const STAGE = 'manage';

    /** Catalogue numbers 81 to 90 (88, keeping the business running through a power cut, was in the first batch). */
    protected const SLUGS = [
        'keeping-and-destroying-records-on-time',
        'answering-a-request-for-personal-information',
        'responding-to-a-data-breach',
        'managing-passwords-and-system-access',
        'backing-up-business-data',
        'workplace-health-and-safety-basics',
        'reporting-an-injury-at-work',
        'making-an-insurance-claim',
        'running-the-yearly-compliance-calendar',
    ];
}
