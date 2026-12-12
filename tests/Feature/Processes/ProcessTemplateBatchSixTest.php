<?php

namespace Tests\Feature\Processes;

/**
 * Business journey, Phase B, batch B5: the first eleven Manage templates (money every month and every year), held to the batch B1 checks.
 */
class ProcessTemplateBatchSixTest extends ProcessTemplateBatchTwoTest
{
    protected const BATCH = 'templates_batch6_';

    protected const STAGE = 'manage';

    /** Catalogue numbers 38 to 48 (37, monthly payroll, was in the first batch). */
    protected const SLUGS = [
        'paying-suppliers',
        'handling-petty-cash',
        'approving-and-paying-expense-claims',
        'forecasting-cash-flow-each-month',
        'reviewing-the-monthly-management-accounts',
        'setting-the-yearly-budget',
        'submitting-the-vat-return',
        'paying-provisional-tax',
        'filing-the-company-income-tax-return',
        'year-end-and-the-annual-financial-statements',
        'keeping-a-fixed-asset-register',
    ];
}
