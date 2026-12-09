<?php

namespace Tests\Feature\Processes;

/**
 * Business journey, Phase B, batch B8: eight Manage templates (operations, stock and suppliers), held to the batch B1 checks.
 */
class ProcessTemplateBatchNineTest extends ProcessTemplateBatchTwoTest
{
    protected const BATCH = 'templates_batch9_';

    protected const STAGE = 'manage';

    /** Catalogue numbers 73 to 80 (71 and 72, buying from a supplier and the monthly stock count, were in the first batch). */
    protected const SLUGS = [
        'receiving-stock-and-checking-deliveries',
        'reordering-stock-before-it-runs-out',
        'opening-and-closing-the-business-each-day',
        'checking-quality-before-work-goes-out',
        'maintaining-equipment-and-vehicles',
        'running-a-project-from-start-to-finish',
        'running-the-weekly-staff-meeting',
        'reviewing-suppliers-every-quarter',
    ];
}
