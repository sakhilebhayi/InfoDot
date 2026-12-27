<?php

namespace App\Services\Enquiries;

use App\Services\Platforms\InfoDotFeature;

/** Whether possible sales in a business's inbox have a stage, a value and a list of their own. */
class SalesPipelineFeature extends InfoDotFeature
{
    public const KEY = 'sales_pipeline';
}
