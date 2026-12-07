<?php

namespace App\Support\Capture;

/**
 * What became of one typed value: the text as the person typed it, the standard form the application stores,
 * or the question to put to the person when the value could not be read with confidence.
 */
final readonly class Captured
{
    public function __construct(
        public string $typed,
        public ?string $value = null,
        public ?string $message = null,
        public ?string $shown = null,
    ) {}

    /** Nothing was typed. */
    public function isEmpty(): bool
    {
        return $this->typed === '';
    }

    /** The value was read: either nothing was typed, or a standard form was found. */
    public function ok(): bool
    {
        return $this->message === null;
    }

    /** The stored form differs from what was typed, so the typed text is worth keeping. */
    public function changed(): bool
    {
        return $this->ok() && $this->value !== null && $this->value !== $this->typed;
    }
}
