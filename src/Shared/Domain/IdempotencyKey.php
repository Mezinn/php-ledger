<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Domain\Exception\InvalidValue;

/**
 * The client's name for one intended write. Sending the same key again must not write twice.
 */
final readonly class IdempotencyKey
{
    private function __construct(
        public string $value,
    ) {}

    public static function fromString(string $value): self
    {
        if (preg_match('/^[\x21-\x7E]{8,128}$/', $value) !== 1) {
            throw new InvalidValue('An idempotency key is 8 to 128 printable ASCII characters without spaces.');
        }

        return new self($value);
    }
}
