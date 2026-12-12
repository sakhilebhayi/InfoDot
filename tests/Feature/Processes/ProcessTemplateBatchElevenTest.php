<?php

namespace Tests\Feature\Processes;

/**
 * Business journey, Phase B, batch B10: eleven Grow templates (planning and performance), held to the batch B1 checks.
 * The files are templates_batch_11_*: a name starting templates_batch1 would also be read by the first batch's loaders.
 */
class ProcessTemplateBatchElevenTest extends ProcessTemplateBatchTwoTest
{
    protected const BATCH = 'templates_batch_11_';

    protected const STAGE = 'grow';

    /** Catalogue numbers 91 to 101 (100 is "Appointing a manager or supervisor": the house rule never says "team"). */
    protected const SLUGS = [
        'setting-yearly-goals-and-reviewing-them-monthly',
        'running-the-yearly-strategy-review',
        'building-a-monthly-performance-dashboard',
        'writing-standard-operating-procedures',
        'keeping-customers-coming-back',
        'preventing-fraud-and-checking-payment-details',
        'keeping-a-risk-register',
        'holding-board-and-shareholder-meetings',
        'automating-a-repeated-task',
        'appointing-a-manager-or-supervisor',
        'setting-up-departments-as-the-business-grows',
    ];
}
