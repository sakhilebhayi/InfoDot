<?php

namespace App\Services\Journey;

use App\Services\Platforms\InfoDotFeature;

/** Whether a business can compare what each way of finding customers brought in (customer acquisition C7). It needs "Find your customers" too. */
class CustomerResultsFeature extends InfoDotFeature
{
    public const KEY = 'customer_results';

    public function __construct(private FindCustomersFeature $ways) {}

    public function available(): bool
    {
        return $this->ways->available() && parent::available();
    }
}
