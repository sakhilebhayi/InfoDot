<?php

namespace App\Rules;

use App\Support\Capture\Country;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A country from the one list every form uses. A value already on record that the list does not know (typed before
 * the list existed) may be kept as it is; it cannot be newly entered.
 */
class CountryName implements ValidationRule
{
    public function __construct(private readonly ?string $onRecord = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && $this->onRecord !== null && $value === $this->onRecord) {
            return;
        }
        $result = Country::resolve($value);
        if (! $result->ok()) {
            $fail((string) $result->message);
        }
    }
}
