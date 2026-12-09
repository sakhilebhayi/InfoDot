<?php

namespace Tests\Feature\Processes;

/**
 * Business journey, Phase B, batch B7: nine Manage templates (people), held to the batch B1 checks.
 */
class ProcessTemplateBatchEightTest extends ProcessTemplateBatchTwoTest
{
    protected const BATCH = 'templates_batch8_';

    protected const STAGE = 'manage';

    /** Catalogue numbers 62 to 70 (59 to 61, hiring, leave and discipline, were in the first batch). */
    protected const SLUGS = [
        'writing-a-job-description-and-advert',
        'interviewing-and-choosing-a-candidate',
        'running-performance-reviews',
        'handling-an-employee-grievance',
        'when-an-employee-resigns-or-leaves',
        'managing-poor-work-performance-fairly',
        'keeping-working-time-and-overtime-records',
        'training-employees-and-keeping-training-records',
        'reviewing-pay-once-a-year',
    ];
}
