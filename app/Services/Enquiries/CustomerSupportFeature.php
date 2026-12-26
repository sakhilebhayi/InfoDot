<?php

namespace App\Services\Enquiries;

use App\Services\Platforms\InfoDotFeature;

/** Whether help requests in a business's inbox get a priority, an answer-by time and a question to the customer. InfoDot's own help desk is something else: App\Services\Support. */
class CustomerSupportFeature extends InfoDotFeature
{
    public const KEY = 'customer_support';
}
