<?php

namespace App\Rules;

use App\Support\Capture\Capture;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A value of one kind the capture readers know (`registration:ZA`, `vat:ZA`, `money`, `postcode:ZA`...). Passes when
 * {@see Capture::resolve()} can read it, and refuses with the reader's own message otherwise, so the page and the save
 * say the same thing. Passing says the value has the right shape, never that it was checked with anyone.
 */
class Readable implements ValidationRule
{
    public function __construct(private readonly string $kind, private readonly ?string $onRecord = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // A value already on record, typed before this kind was checked, may be kept as it is.
        if (is_string($value) && $this->onRecord !== null && $value === $this->onRecord) {
            return;
        }
        $result = Capture::resolve($this->kind, $value);
        if (! $result->ok()) {
            $fail((string) $result->message);
        }
    }
}
