<?php

namespace App\Rules;

use App\Support\Capture\Phone;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A phone number, typed the way it is dialled. Passes when {@see Phone} can read it as a valid number for the country
 * given (or its own country code). Passing says the number is well formed, not that it is in service.
 */
class PhoneNumber implements ValidationRule
{
    public function __construct(private readonly ?string $country = null, private readonly ?string $onRecord = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // A number already on record, typed before numbers were checked, may be kept as it is.
        if (is_string($value) && $this->onRecord !== null && $value === $this->onRecord) {
            return;
        }
        $result = Phone::resolve($value, $this->country);
        if (! $result->ok()) {
            $fail((string) $result->message);
        }
    }
}
