<?php

namespace App\Rules;

use App\Support\Capture\WebAddress;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A website address, typed with or without `https://`. Passes when {@see WebAddress} can read it. Passing says the
 * address is well formed, not that the site exists or who owns it.
 */
class WebAddressLink implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $result = WebAddress::resolve($value);
        if (! $result->ok()) {
            $fail((string) $result->message);
        }
    }
}
