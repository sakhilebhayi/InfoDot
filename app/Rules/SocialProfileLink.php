<?php

namespace App\Rules;

use App\Support\Capture\SocialProfile;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A social profile on one named platform, typed as a username or a link. Passes when {@see SocialProfile} can read
 * it; otherwise the person is told what to type. Passing says the link is well formed, not who controls the profile.
 */
class SocialProfileLink implements ValidationRule
{
    public function __construct(private readonly string $platform) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $result = SocialProfile::resolve($this->platform, $value);
        if (! $result->ok()) {
            $fail((string) $result->message);
        }
    }
}
